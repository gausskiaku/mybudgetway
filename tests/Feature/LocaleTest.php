<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;

function flattenKeys(array $array, string $prefix = ''): array
{
    $keys = [];
    foreach ($array as $key => $value) {
        $full = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        if (is_array($value)) {
            $keys = array_merge($keys, flattenKeys($value, $full));
        } else {
            $keys[] = $full;
        }
    }

    return $keys;
}

it('has identical translation keys in French and English', function () {
    $fr = collect(File::files(lang_path('fr')))->map->getFilename()->sort()->values();
    $en = collect(File::files(lang_path('en')))->map->getFilename()->sort()->values();
    expect($fr->all())->toBe($en->all());

    foreach ($en as $file) {
        $enKeys = flattenKeys(require lang_path('en/'.$file));
        $frKeys = flattenKeys(require lang_path('fr/'.$file));
        sort($enKeys);
        sort($frKeys);
        expect(array_values(array_diff($enKeys, $frKeys)))->toBe([], "missing in fr/{$file}");
        expect(array_values(array_diff($frKeys, $enKeys)))->toBe([], "missing in en/{$file}");
    }

    $enJson = array_keys(json_decode(File::get(lang_path('en.json')), true));
    $frJson = array_keys(json_decode(File::get(lang_path('fr.json')), true));
    sort($enJson);
    sort($frJson);
    expect($frJson)->toBe($enJson);
});

it('has no empty translations', function () {
    foreach (['fr', 'en'] as $locale) {
        foreach (File::files(lang_path($locale)) as $file) {
            $values = collect(flattenKeys(require $file->getPathname()))
                ->map(fn ($k) => data_get(require $file->getPathname(), $k));
            expect($values->filter(fn ($v) => trim((string) $v) === '')->count())->toBe(0, $file->getFilename());
        }
    }
});

it('every translation key used in views exists in both languages', function () {
    $missing = [];
    foreach (File::allFiles(resource_path('views')) as $file) {
        // Static keys only: a key followed by "." or "'.$x" is built at runtime.
        preg_match_all("/__\\('([a-z_]+\\.[a-z0-9_.]+)'\\s*[,)]/", $file->getContents(), $m);
        foreach ($m[1] as $key) {
            if (str_ends_with($key, '.') || str_ends_with($key, '_')) {
                continue; // dynamic key built at runtime (e.g. 'workspaces.types.'.$type)
            }
            foreach (['fr', 'en'] as $locale) {
                if (! Lang::has($key, $locale, false)) {
                    $missing[] = "{$locale}: {$key} ({$file->getFilename()})";
                }
            }
        }
    }
    expect($missing)->toBe([]);
});

it('detects the browser language for guests', function () {
    $this->withHeader('Accept-Language', 'fr-CA,fr;q=0.9,en;q=0.5')->get('/login')
        ->assertSee(__('auth.login_title', [], 'fr'));

    $this->flushSession();
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/login')
        ->assertSee(__('auth.login_title', [], 'en'));
});

it('lets a guest switch language and keeps it in the session', function () {
    $this->withHeader('Accept-Language', 'en')->get('/login');
    $this->post(route('locale.switch', 'fr'))->assertRedirect();
    $this->get('/login')->assertSee(__('auth.login_title', [], 'fr'));
});

it('persists the language of a logged in user across sessions', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($user);

    $this->actingAs($user)->put(route('settings.preferences'), ['locale' => 'fr', 'theme' => 'light', 'planning_view' => 'annual'])
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->locale)->toBe('fr')->and($user->theme)->toBe('light')->and($user->planning_view)->toBe('annual');

    // A brand new session (browser in English) still shows French.
    $this->flushSession();
    $this->actingAs($user)->withHeader('Accept-Language', 'en')
        ->get(route('workspace.dashboard', $ws))
        ->assertSee(__('nav.overview', [], 'fr'))
        ->assertSee('data-theme="light"', false);
});

it('rejects an unsupported language', function () {
    $this->post('/locale/de')->assertNotFound();
});

it('keeps data and settings when switching language', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($user, ['name' => 'Stable name', 'opening_balance' => '42.00']);

    $this->actingAs($user)->post(route('locale.switch', 'fr'));
    $this->actingAs($user)->post(route('locale.switch', 'en'));

    expect($ws->fresh()->name)->toBe('Stable name')->and($ws->fresh()->opening_balance)->toBe('42.00');
});

it('sends emails in the user language', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create(['locale' => 'fr']);
    $user->sendEmailVerificationNotification();

    Notification::assertSentTo(
        $user,
        VerifyEmailNotification::class,
        function ($notification, $channels, $notifiable, $locale) {
            return $locale === 'fr';
        }
    );

    app()->setLocale('fr');
    $mail = (new VerifyEmailNotification)->toMail($user);
    expect($mail->subject)->toBe('Confirmez votre adresse courriel');
});
