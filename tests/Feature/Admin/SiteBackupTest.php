<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\DatabaseBackup;
use App\Modules\Platform\SiteBackup;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/mbw-site-'.bin2hex(random_bytes(4));
    foreach (['.env' => 'APP_KEY=secret-key', 'artisan' => 'code', 'app/A.php' => 'a', 'storage/app/private/goals/x/photo.jpg' => 'été',
        'storage/app/public/logo.png' => 'logo', 'vendor/autoload.php' => 'no', 'node_modules/x/i.js' => 'no', '.git/config' => 'no',
        'storage/logs/laravel.log' => 'no', 'storage/framework/sessions/s' => 'no', 'bootstrap/cache/config.php' => 'no',
        'storage/app/private/backups/mybudgetway-backup-1.zip' => 'no', 'deploy/vendor.zip' => 'no', 'public/storage/logo.png' => 'no'] as $path => $content) {
        @mkdir(dirname("$this->root/$path"), 0777, true);
        file_put_contents("$this->root/$path", $content);
    }
    $this->app->bind(SiteBackup::class, fn () => new SiteBackup(new DatabaseBackup, $this->root));
    $this->admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    $this->payload = ['contents' => 'site', 'password' => 'password-123', 'archive_password' => 'archive-pass-123', 'archive_password_confirmation' => 'archive-pass-123'];
    $this->with2fa = fn () => $this->admin->forceFill(['two_factor_secret' => encrypt('invented'), 'two_factor_confirmed_at' => now()])->save();
});

afterEach(fn () => File::deleteDirectory($this->root));

it('refuses without two-step verification, with a wrong password, or for someone else', function () {
    $this->post(route('admin.system.backup'), $this->payload)->assertRedirect();
    $this->actingAs(User::factory()->create())->post(route('admin.system.backup'), $this->payload)->assertNotFound();
    $this->actingAs($this->admin)->post(route('admin.system.backup'), $this->payload)->assertSessionHasErrors('backup');
    ($this->with2fa)();
    $this->post(route('admin.system.backup'), ['password' => 'wrong'] + $this->payload)->assertSessionHasErrors('password');
    $this->post(route('admin.system.backup'), ['archive_password' => 'short', 'archive_password_confirmation' => 'short'] + $this->payload)->assertSessionHasErrors('archive_password');
    $this->post(route('admin.system.backup'), ['contents' => '../etc'] + $this->payload)->assertSessionHasErrors('contents');
    expect(AuditLog::where('action', 'like', 'admin.system.%backup%')->exists())->toBeFalse();
});

it('puts the database, the .env, the uploads and the code in one archive, every file encrypted', function () {
    ($this->with2fa)();
    $response = $this->actingAs($this->admin)->post(route('admin.system.backup'), $this->payload)->assertOk();
    $path = $response->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $names[] = $stat['name'];
        expect($stat['encryption_method'])->toBe(ZipArchive::EM_AES_256, $stat['name']);
    }
    sort($names);
    expect($names)->toBe(['RESTAURER.txt', 'base-de-donnees.sql', 'site/.env', 'site/app/A.php', 'site/artisan', 'site/storage/app/private/goals/x/photo.jpg', 'site/storage/app/public/logo.png']);
    expect($zip->getFromName('site/.env'))->toBeFalse();
    $zip->setPassword('archive-pass-123');
    expect($zip->getFromName('site/.env'))->toBe('APP_KEY=secret-key')
        ->and($zip->getFromName('site/storage/app/private/goals/x/photo.jpg'))->toBe('été')
        ->and($zip->getFromName('base-de-donnees.sql'))->toContain('CREATE TABLE')
        ->and($zip->getFromName('RESTAURER.txt'))->toContain('APP_KEY')->not->toContain('secret-key');
    $zip->close();
    @unlink($path);
    expect(glob(storage_path('app/private/backups/dump-*.sql')))->toBe([])
        ->and(AuditLog::where('action', 'admin.system.site_backup_downloaded')->count())->toBe(1);
    $this->get(route('admin.system'))->assertSee('data-testid="last-backup"', false)->assertSee('Tout le site')->assertDontSee('Jamais</p>', false);
});

it('says so when the archive cannot be made, and leaves nothing behind', function () {
    ($this->with2fa)();
    $this->app->bind(SiteBackup::class, fn () => new SiteBackup(new class extends DatabaseBackup
    {
        public function dump(string $path): void
        {
            file_put_contents($path, 'partial');
            throw new RuntimeException('disk full');
        }
    }, $this->root));
    $this->actingAs($this->admin)->post(route('admin.system.backup'), $this->payload)->assertSessionHasErrors('backup');
    expect(glob(storage_path('app/private/backups/dump-*.sql')))->toBe([])
        ->and(AuditLog::where('action', 'admin.system.site_backup_downloaded')->exists())->toBeFalse();
});

it('removes the archives of interrupted downloads', function () {
    $dir = storage_path('app/private/backups');
    @mkdir($dir, 0700, true);
    file_put_contents($old = $dir.'/mybudgetway-site-old.zip', 'x');
    touch($old, time() - 7200);
    @unlink(app(SiteBackup::class)->create('archive-pass-123'));
    expect(is_file($old))->toBeFalse();
});
