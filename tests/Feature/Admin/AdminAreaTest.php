<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Platform\Models\Announcement;
use App\Modules\Platform\Settings;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| Admin area: brand uploads, announcements, users, system, dashboard.
| Every value below is invented.
*/

function pngFile(int $w, int $h, string $name = 'icon.png'): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 57, 185, 130));
    ob_start();
    imagepng($img);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

function announcementData(array $overrides = []): array
{
    return array_merge([
        'title_fr' => 'Nouveauté', 'title_en' => 'New feature',
        'body_fr' => 'Un texte inventé.', 'body_en' => 'An invented text.',
        'type' => 'info', 'display' => 'banner', 'audience' => 'all',
        'starts_at' => null, 'ends_at' => null,
        'dismissible' => '1', 'once' => '0', 'active' => '1',
    ], $overrides);
}

beforeEach(function () {
    Storage::fake('local');
});

it('sanitizes an uploaded SVG logo and serves it with a locked-down policy', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10" onload="alert(1)"><script>alert(2)</script>'
        .'<a href="https://evil.test"><rect width="10" height="10" fill="#39B982"/></a><foreignObject><p>x</p></foreignObject></svg>';

    $this->actingAs(User::factory()->platformAdmin()->create())
        ->post(route('admin.settings.upload'), ['kind' => 'logo', 'file' => UploadedFile::fake()->createWithContent('logo.svg', $svg)])
        ->assertSessionHasNoErrors();

    $stored = Storage::disk('local')->get('brand/logo.svg');
    expect($stored)->toContain('<rect')
        ->not->toContain('script')->not->toContain('onload')->not->toContain('evil.test')->not->toContain('foreignObject');

    $response = $this->get(route('brand.asset', 'logo'))->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/svg+xml')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox');

    // The header shows the uploaded logo.
    auth()->logout();
    $this->get('/login')->assertSee(route('brand.asset', 'logo'));
});

it('rejects SVG files with entities', function () {
    $svg = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>';
    $this->actingAs(User::factory()->platformAdmin()->create())
        ->post(route('admin.settings.upload'), ['kind' => 'logo', 'file' => UploadedFile::fake()->createWithContent('logo.svg', $svg)])
        ->assertSessionHasErrors('file');
    expect(Storage::disk('local')->exists('brand/logo.svg'))->toBeFalse();
});

it('resizes the app icon and uses it in the manifest', function () {
    $this->actingAs(User::factory()->platformAdmin()->create())
        ->post(route('admin.settings.upload'), ['kind' => 'icon', 'file' => pngFile(600, 600)])
        ->assertSessionHasNoErrors();

    foreach (['icon-192' => 192, 'icon-512' => 512, 'maskable' => 512, 'apple' => 180] as $name => $size) {
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get("brand/{$name}.png"));
        expect([$w, $h])->toBe([$size, $size]);
    }
    $this->get('/manifest.webmanifest')->assertJsonPath('icons.0.src', route('brand.asset', 'icon-192', false));
    $this->get(route('brand.asset', 'icon-512'))->assertOk()->assertHeader('Content-Type', 'image/png');

    // Not square → refused. Removing restores the built-in icon.
    $this->post(route('admin.settings.upload'), ['kind' => 'icon', 'file' => pngFile(600, 300)])->assertSessionHasErrors('file');
    $this->delete(route('admin.settings.asset.remove', 'icon'))->assertRedirect();
    $this->get('/manifest.webmanifest')->assertJsonPath('icons.0.src', '/icons/icon-192.png');
    $this->get(route('brand.asset', 'icon-512'))->assertNotFound();
    $this->get(route('brand.asset', 'unknown'))->assertNotFound();
});

it('publishes an announcement that respects dates, audience and dismissal', function () {
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create(['locale' => 'en', 'created_at' => now()->subMonths(3)]);
    $ws = workspaceFor($user);

    $this->actingAs($admin)->post(route('admin.announcements.store'), announcementData())->assertSessionHasNoErrors();
    $this->post(route('admin.announcements.store'), announcementData(['title_en' => 'Future news', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i')]));
    $this->post(route('admin.announcements.store'), announcementData(['title_en' => 'Old news', 'starts_at' => now()->subDays(5)->format('Y-m-d\TH:i'), 'ends_at' => now()->subDay()->format('Y-m-d\TH:i')]));
    $this->post(route('admin.announcements.store'), announcementData(['title_en' => 'For admins', 'audience' => 'admins']));
    $this->post(route('admin.announcements.store'), announcementData(['title_en' => 'For newcomers', 'audience' => 'new']));
    $this->post(route('admin.announcements.store'), announcementData(['title_en' => 'Paused', 'active' => '0']));
    expect(Announcement::count())->toBe(6);
    expect(AuditLog::where('action', 'admin.announcement.created')->count())->toBe(6);

    $this->actingAs($user);
    $html = $this->get(route('workspace.dashboard', $ws))->assertOk()->getContent();
    expect($html)->toContain('New feature')->toContain('An invented text.')
        ->not->toContain('Future news')->not->toContain('Old news')->not->toContain('For admins')
        ->not->toContain('For newcomers')->not->toContain('Paused');

    // Dismissed → gone for this user only.
    $a = Announcement::firstWhere('title_en', 'New feature');
    $this->post(route('announcements.dismiss', $a))->assertRedirect();
    $this->get(route('workspace.dashboard', $ws))->assertDontSee('New feature');
    expect($a->dismissals()->count())->toBe(1);

    // Admin sees the admin-only one in the admin area.
    $this->actingAs($admin)->get('/admin')->assertSee('For admins');
});

it('shows a "once" popup a single time per user', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($user);
    $this->actingAs(User::factory()->platformAdmin()->create())
        ->post(route('admin.announcements.store'), announcementData(['title_en' => 'Welcome popup', 'display' => 'modal', 'once' => '1']));

    $this->actingAs($user);
    $this->get(route('workspace.dashboard', $ws))->assertSee('Welcome popup')->assertSee('role="dialog"', false);
    $this->get(route('workspace.dashboard', $ws))->assertDontSee('Welcome popup');
});

it('edits, toggles and deletes announcements (admins only)', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->post(route('admin.announcements.store'), announcementData());
    $a = Announcement::first();

    $this->get(route('admin.announcements'))->assertOk()->assertSee('New feature');
    $this->put(route('admin.announcements.update', $a), announcementData(['title_en' => 'Renamed', 'type' => 'warning']))->assertSessionHasNoErrors();
    expect($a->fresh()->title_en)->toBe('Renamed')->and($a->fresh()->type)->toBe('warning');
    $this->put(route('admin.announcements.update', $a), announcementData(['type' => 'nope']))->assertSessionHasErrors('type');
    $this->post(route('admin.announcements.toggle', $a));
    expect($a->fresh()->active)->toBeFalse();

    $user = User::factory()->create();
    $this->actingAs($user)->post(route('admin.announcements.store'), announcementData())->assertNotFound();
    $this->delete(route('admin.announcements.destroy', $a))->assertNotFound();
    // Not dismissible → cannot be dismissed.
    $a->update(['dismissible' => false, 'active' => true]);
    $this->post(route('announcements.dismiss', $a))->assertForbidden();

    $this->actingAs($admin)->delete(route('admin.announcements.destroy', $a))->assertRedirect();
    expect(Announcement::count())->toBe(0);
});

it('lists, searches and shows users with metadata only', function () {
    $admin = User::factory()->platformAdmin()->create();
    $target = User::factory()->create(['name' => 'Robin Invented', 'email' => 'robin@example.test']);
    workspaceFor($target, ['name' => 'Robin home', 'opening_balance' => '12345.67']);
    User::factory()->create(['name' => 'Someone Else']);

    $this->actingAs($admin)->get(route('admin.users', ['q' => 'robin']))->assertOk()
        ->assertSee('robin@example.test')->assertDontSee('Someone Else');

    $this->get(route('admin.users.show', $target))->assertOk()
        ->assertSee('robin@example.test')->assertDontSee('12345')->assertDontSee('12 345')->assertDontSee('Robin home');
});

it('resends verification and forces a password reset', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $target = User::factory()->unverified()->create();

    $this->actingAs($admin)->post(route('admin.users.verification', $target))->assertRedirect();
    Notification::assertSentTo($target, VerifyEmailNotification::class);

    $old = $target->password;
    $this->post(route('admin.users.reset', $target))->assertRedirect();
    expect($target->fresh()->password)->not->toBe($old);
    expect(Hash::check('password-123', $target->fresh()->password))->toBeFalse();
    Notification::assertSentTo($target, ResetPasswordNotification::class);
    expect(AuditLog::where('action', 'admin.user.password_reset_forced')->exists())->toBeTrue();

    $this->post(route('admin.users.reset', $admin))->assertStatus(422);
});

it('promotes and demotes admins but never removes the last one', function () {
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)->post(route('admin.users.demote', $admin))->assertSessionHasErrors('user');
    expect($admin->fresh()->isPlatformAdmin())->toBeTrue();

    $this->post(route('admin.users.promote', $user))->assertRedirect();
    expect($user->fresh()->isPlatformAdmin())->toBeTrue();
    $this->get(route('admin.users.show', $user))->assertSee(__('admin.demote'));

    $this->post(route('admin.users.demote', $user))->assertRedirect();
    expect($user->fresh()->isPlatformAdmin())->toBeFalse();
});

it('deletes an account after typing its email', function () {
    $admin = User::factory()->platformAdmin()->create();
    $target = User::factory()->create(['email' => 'gone@example.test']);
    workspaceFor($target);

    $this->actingAs($admin)->delete(route('admin.users.destroy', $target), ['confirm_email' => 'wrong@example.test'])->assertSessionHasErrors('confirm_email');
    expect(User::whereKey($target->id)->exists())->toBeTrue();

    $this->delete(route('admin.users.destroy', $target), ['confirm_email' => 'gone@example.test'])->assertRedirect(route('admin.users'));
    expect($target->fresh()->isPendingDeletion())->toBeTrue();

    $this->delete(route('admin.users.destroy', $admin), ['confirm_email' => $admin->email])->assertStatus(422);
});

it('shows aggregate counts only on the dashboard', function () {
    $admin = User::factory()->platformAdmin()->create();
    $owner = User::factory()->create();
    workspaceFor($owner, ['opening_balance' => '55555.55']);

    $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();
    expect($html)->toContain('data-testid="admin-stats"')->toContain(__('admin.stats.active_30d'))
        ->toContain(__('admin.stats.signups'))->not->toContain('55555')->not->toContain('55 555');
});

it('shows system health, clears caches and lists admin changes', function () {
    $admin = User::factory()->platformAdmin()->create();
    app(Settings::class)->set('brand.support_email', 'audit-check@example.test', $admin);

    $this->actingAs($admin)->get(route('admin.system'))->assertOk()
        ->assertSee(PHP_VERSION)->assertSee('data-testid="system-health"', false)
        ->assertSee(__('admin_settings.errors.backup_2fa'));
    $this->post(route('admin.system.caches'))->assertRedirect()->assertSessionHas('toast');

    $this->get(route('admin.audit'))->assertOk()->assertSee('brand.support_email')->assertDontSee('audit-check@example.test');
});

it('downloads an encrypted database backup only with two-step verification', function () {
    $admin = User::factory()->platformAdmin()->create();
    $payload = ['password' => 'password-123', 'archive_password' => 'archive-pass-123', 'archive_password_confirmation' => 'archive-pass-123'];

    $this->actingAs($admin)->post(route('admin.system.backup'), $payload)->assertSessionHasErrors('backup');

    $admin->forceFill(['two_factor_secret' => encrypt('invented'), 'two_factor_confirmed_at' => now()])->save();
    $this->post(route('admin.system.backup'), ['password' => 'not-my-password'] + $payload)->assertSessionHasErrors('password');
    $this->post(route('admin.system.backup'), array_merge($payload, ['archive_password_confirmation' => 'different-1234']))->assertSessionHasErrors('archive_password');

    $response = $this->post(route('admin.system.backup'), $payload);
    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('.zip');

    $zip = new ZipArchive;
    expect($zip->open($response->getFile()->getPathname()))->toBeTrue();
    expect($zip->statIndex(0)['encryption_method'])->toBe(ZipArchive::EM_AES_256);
    expect($zip->getFromName('database.sql'))->toBeFalse(); // no password → unreadable
    $zip->setPassword('archive-pass-123');
    expect($zip->getFromName('database.sql'))->toContain('CREATE TABLE');
    $zip->close();
    expect(AuditLog::where('action', 'admin.system.backup_downloaded')->exists())->toBeTrue();
});

it('gives the admin area a fixed mobile bottom bar and a menu with every section', function () {
    $html = $this->actingAs(User::factory()->platformAdmin()->create())->get('/admin')->getContent();

    expect($html)->toContain('data-testid="admin-bottom-nav"')->toContain('fixed inset-x-0 bottom-0')
        ->toContain('data-testid="admin-menu-button"')->toContain('data-testid="admin-sidebar"');
    expect(substr_count($html, 'data-admin-side='))->toBe(13)->and(substr_count($html, 'data-admin-menu='))->toBe(13)->and(substr_count($html, 'data-admin-bottom='))->toBe(4);
    foreach (['admin.dashboard', 'admin.users', 'admin.settings', 'admin.system', 'admin.announcements', 'admin.workspaces', 'admin.security', 'admin.audit'] as $route) {
        expect($html)->toContain('data-admin-menu="'.$route.'"')->toContain('data-admin-side="'.$route.'"');
    }
});
