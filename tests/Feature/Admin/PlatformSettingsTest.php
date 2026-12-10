<?php

use App\Modules\Admin\SettingsForm;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Settings;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Services\WorkspaceService;
use App\Providers\PlatformServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
| Admin settings: saved, applied, admin-only, secrets never rendered.
| Every value below is invented.
*/

/**
 * Form payload for a section built from the current values, with overrides
 * keyed by setting key ("brand.name" => "…").
 */
function settingsPayload(string $section, array $overrides = []): array
{
    $settings = app(Settings::class);
    $payload = [];
    foreach (SettingsForm::fields($section) as $f) {
        $key = $f['key'];
        $value = array_key_exists($key, $overrides) ? $overrides[$key] : ($f['input'] === 'secret' ? '' : $settings->get($key));
        $payload[SettingsForm::field($key)] = match ($f['input']) {
            'bool' => $value ? '1' : '0',
            'checkboxes' => ($f['assoc'] ?? false) && ! array_is_list((array) $value) ? array_keys(array_filter((array) $value)) : (array) $value,
            'faq' => is_array($value) ? SettingsForm::faqText($value) : $value,
            default => $value,
        };
    }

    return $payload;
}

/** The provider applies settings at boot; tests reuse one app across requests. */
function reapplySettings(): void
{
    app()->getProvider(PlatformServiceProvider::class)->apply(app(Settings::class));
}

function admin(): User
{
    return User::factory()->platformAdmin()->create();
}

it('keeps every settings screen for platform admins only', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('admin.settings'))->assertNotFound();
    foreach (SettingsForm::SECTIONS as $section) {
        $this->get(route('admin.settings.edit', $section))->assertNotFound();
        $this->put(route('admin.settings.update', $section), settingsPayload($section))->assertNotFound();
    }
    $this->post(route('admin.settings.mail.test'))->assertNotFound();
    $this->post(route('admin.settings.upload'), ['kind' => 'logo'])->assertNotFound();
    $this->get(route('admin.announcements'))->assertNotFound();
    $this->get(route('admin.system'))->assertNotFound();
    $this->post(route('admin.system.backup'))->assertNotFound();
    $this->get(route('admin.audit'))->assertNotFound();

    auth()->logout();
    $this->get(route('admin.settings'))->assertRedirect(route('login'));
});

it('renders every settings section for an admin', function () {
    $this->actingAs(admin());

    $this->get(route('admin.settings'))->assertOk();
    foreach (SettingsForm::SECTIONS as $section) {
        $this->get(route('admin.settings.edit', $section))->assertOk()->assertSee('data-testid="settings-form"', false);
    }
    $this->get(route('admin.settings.edit', 'unknown'))->assertNotFound();
});

it('saves a section, audits the key names only and applies branding everywhere', function () {
    $admin = admin();
    $this->actingAs($admin)
        ->put(route('admin.settings.update', 'branding'), settingsPayload('branding', [
            'brand.name' => 'Budgetto',
            'brand.tagline_en' => 'Plans that breathe.',
            'brand.accent' => '#3366CC',
            'brand.support_email' => 'help@budgetto.test',
        ]))
        ->assertRedirect(route('admin.settings.edit', 'branding'))
        ->assertSessionHasNoErrors();

    $settings = app(Settings::class);
    expect($settings->get('brand.name'))->toBe('Budgetto')
        ->and($settings->get('brand.accent'))->toBe('#3366CC');

    $log = AuditLog::where('action', 'admin.setting.updated')->get();
    expect($log->pluck('changed_fields')->flatten()->all())->toContain('brand.name', 'brand.accent');
    // The value is never written to the audit log.
    expect(AuditLog::where('changed_fields', 'like', '%Budgetto%')->exists())->toBeFalse();

    reapplySettings();
    auth()->logout();
    $html = $this->withHeader('Accept-Language', 'en')->get('/')->assertOk()->getContent();
    expect($html)->toContain('Budgetto')->toContain('Plans that breathe.')
        ->toContain('--c-accent: #3366CC')->toContain('mailto:help@budgetto.test')
        ->not->toContain('MyBudgetWay');

    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Budgetto');
    $this->get('/login')->assertSee('<title>', false)->assertSee('Budgetto');
    expect(config('app.name'))->toBe('Budgetto');
    $this->get('/privacy')->assertSee('help@budgetto.test');
});

it('validates settings and keeps the previous value on error', function () {
    $this->actingAs(admin())
        ->put(route('admin.settings.update', 'branding'), settingsPayload('branding', ['brand.name' => '', 'brand.accent' => 'red']))
        ->assertSessionHasErrors([SettingsForm::field('brand.name'), SettingsForm::field('brand.accent')]);

    expect(settings('brand.name'))->toBe('MyBudgetWay');
});

it('stores the SMTP password encrypted and never renders it', function () {
    $this->actingAs(admin());
    $secret = 'Smtp-Pass-'.str_repeat('x', 6);

    $this->put(route('admin.settings.update', 'mail'), settingsPayload('mail', [
        'mail.mailer' => 'smtp', 'mail.host' => 'smtp.invented.test', 'mail.port' => 2525,
        'mail.username' => 'mailer', 'mail.password' => $secret, 'mail.from_address' => 'noreply@invented.test',
    ]))->assertSessionHasNoErrors();

    $raw = DB::table('platform_settings')->where('key', 'mail.password')->value('value');
    expect($raw)->not->toBe($secret)->not->toContain($secret);
    expect(settings('mail.password'))->toBe($secret);

    $html = $this->get(route('admin.settings.edit', 'mail'))->assertOk()->getContent();
    expect($html)->not->toContain($secret)->toContain(__('admin_settings.secret_set'));

    // Empty field keeps the stored secret; "clear" removes it.
    $this->put(route('admin.settings.update', 'mail'), settingsPayload('mail', ['mail.host' => 'smtp2.invented.test']));
    expect(settings('mail.password'))->toBe($secret);

    reapplySettings();
    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp2.invented.test')
        ->and(config('mail.mailers.smtp.port'))->toBe(2525)
        ->and(config('mail.mailers.smtp.password'))->toBe($secret)
        ->and(config('mail.from.address'))->toBe('noreply@invented.test');

    $this->put(route('admin.settings.update', 'mail'), settingsPayload('mail', [SettingsForm::field('mail.password').'_clear' => '1']) + [SettingsForm::field('mail.password').'_clear' => '1']);
    expect(settings('mail.password'))->toBe('');
});

it('sends a test email with the saved mail settings', function () {
    $admin = admin();
    $this->actingAs($admin)->post(route('admin.settings.mail.test'))
        ->assertRedirect()->assertSessionHas('toast', __('admin_settings.test_mail_sent', ['email' => $admin->email]));

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    expect($messages->first()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($admin->email);
});

it('turns maintenance on with a one-time bypass link, keeps admins working, ends on time', function () {
    $admin = admin();
    $user = User::factory()->create();
    workspaceFor($user);
    $secret = str_repeat('a1B2', 5);

    $response = $this->actingAs($admin)->put(route('admin.settings.update', 'maintenance'), settingsPayload('maintenance', [
        'maintenance.enabled' => true,
        'maintenance.message_en' => 'Back after the upgrade.',
        'maintenance.secret' => $secret,
    ]));
    $response->assertSessionHas('bypass_url', route('maintenance.bypass', $secret));
    // Shown once: the next visit does not display it again.
    $this->get(route('admin.settings.edit', 'maintenance'))->assertSee(route('maintenance.bypass', $secret));
    $this->get(route('admin.settings.edit', 'maintenance'))->assertDontSee($secret);

    // Admin keeps access to the app and the admin area.
    $this->get('/admin')->assertOk();

    // A regular user gets the maintenance page.
    $this->actingAs($user)->withHeader('Accept-Language', 'en');
    $this->get('/app')->assertStatus(503)->assertSee('Back after the upgrade.');
    $this->get('/login')->assertRedirect(); // authenticated → home

    // Guests still see the landing page with the message, and can log in.
    auth()->logout();
    $this->get('/')->assertOk()->assertSee('Back after the upgrade.')->assertSee('data-testid="maintenance-banner"', false);
    $this->get('/login')->assertOk();

    // Wrong secret: 404. Right secret: the browser bypasses maintenance.
    $this->get(route('maintenance.bypass', str_repeat('z', 20)))->assertNotFound();
    $this->get(route('maintenance.bypass', $secret))->assertRedirect(route('home'));
    $this->actingAs($user)->get('/app')->assertRedirect();

    // An end time in the past switches maintenance off by itself.
    app(Settings::class)->set('maintenance.ends_at', now()->subMinute()->format('Y-m-d\TH:i'));
    $this->flushSession();
    $this->actingAs($user)->get('/app')->assertRedirect();
});

it('closes registration or limits it to invitations', function () {
    $this->actingAs(admin())->put(route('admin.settings.update', 'access'), settingsPayload('access', ['access.registration' => 'closed']))->assertSessionHasNoErrors();
    auth()->logout();

    $this->get('/register')->assertForbidden()->assertSee('data-testid="registration-closed"', false);
    $this->post('/register', registrationPayload())->assertForbidden();
    expect(User::where('email', 'new.person@example.test')->exists())->toBeFalse();
    $this->get('/')->assertDontSee('data-testid="cta-register"', false);
    $this->get('/login')->assertDontSee(route('register'));

    app(Settings::class)->set('access.registration', 'invite');
    $this->get('/register')->assertForbidden();
    $this->withSession(['invitation_token' => str_repeat('a', 64)])->get('/register')->assertOk();
});

it('lets new accounts in without email verification when it is turned off', function () {
    Notification::fake();
    app(Settings::class)->set('access.require_verification', false);

    $this->actingAs(admin())->get(route('admin.settings.edit', 'access'))->assertSee(__('admin_settings.verification_off_warning'));
    auth()->logout();

    $this->post('/register', registrationPayload())->assertRedirect('/app');
    $user = User::firstWhere('email', 'new.person@example.test');
    expect($user->email_verified_at)->not->toBeNull();
    $this->get('/app')->assertRedirect(); // into the personal space, not the verification notice
    expect($this->get('/app')->headers->get('Location'))->not->toContain('verify');
});

it('applies the minimum password length', function () {
    app(Settings::class)->set('access.password_min', 16);

    $this->get('/register')->assertSee(__('auth.password_hint', ['min' => 16]));
    $this->post('/register', registrationPayload(['password' => 'short-pass-123', 'password_confirmation' => 'short-pass-123']))
        ->assertSessionHasErrors('password');
    $this->post('/register', registrationPayload(['password' => 'a-much-longer-pass-123', 'password_confirmation' => 'a-much-longer-pass-123']))
        ->assertSessionHasNoErrors();
});

it('applies the session lifetime and login attempt limit', function () {
    $this->actingAs(admin())->put(route('admin.settings.update', 'access'), settingsPayload('access', [
        'access.session_lifetime' => 45, 'access.login_attempts' => 3,
    ]))->assertSessionHasNoErrors();
    reapplySettings();
    expect(config('session.lifetime'))->toBe(45);
    auth()->logout();

    User::factory()->create(['email' => 'limit@example.test']);
    foreach (range(1, 3) as $i) {
        $this->post('/login', ['email' => 'limit@example.test', 'password' => 'wrong-password-'.$i])->assertSessionHasErrors('email');
    }
    $this->post('/login', ['email' => 'limit@example.test', 'password' => 'wrong-password-4'])
        ->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toStartWith(explode(':minutes', __('auth.throttle'))[0]);
});

it('requires two-step verification for admins once enabled', function () {
    $admin = admin();
    $this->actingAs($admin)
        ->put(route('admin.settings.update', 'access'), settingsPayload('access', ['access.admin_2fa' => true]))
        ->assertSessionHasErrors(SettingsForm::field('access.admin_2fa'));
    expect(settings('access.admin_2fa'))->toBeFalse();

    $admin->forceFill(['two_factor_secret' => encrypt('invented'), 'two_factor_confirmed_at' => now()])->save();
    $this->put(route('admin.settings.update', 'access'), settingsPayload('access', ['access.admin_2fa' => true]))->assertSessionHasNoErrors();
    expect(settings('access.admin_2fa'))->toBeTrue();
    $this->get('/admin')->assertOk();

    $other = admin();
    $this->actingAs($other)->get('/admin')->assertRedirect(route('settings'));
});

it('applies localization defaults', function () {
    $this->actingAs(admin())->put(route('admin.settings.update', 'localization'), settingsPayload('localization', [
        'locale.default' => 'en', 'locale.available' => ['fr'],
    ]))->assertSessionHasErrors(SettingsForm::field('locale.default'));

    $this->put(route('admin.settings.update', 'localization'), settingsPayload('localization', [
        'locale.default' => 'en', 'locale.available' => ['en'], 'locale.currency' => 'EUR', 'locale.date_format' => 'ymd',
    ]))->assertSessionHasNoErrors();
    reapplySettings();

    expect(config('app.locale'))->toBe('en')->and(config('app.available_locales'))->toBe(['en']);
    auth()->logout();
    $this->post(route('locale.switch', 'fr'))->assertNotFound();
    $this->withHeader('Accept-Language', 'fr')->get('/')->assertSee('<html lang="en"', false);

    expect(Format::date(CarbonImmutable::parse('2026-03-09')))->toBe('2026-03-09');

    // New spaces use the default currency.
    $user = User::factory()->create();
    expect(app(WorkspaceService::class)->ensurePersonalWorkspace($user)->currency)->toBe('EUR');
});

it('turns optional features off in navigation and routes', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);
    $this->actingAs(admin())->put(route('admin.settings.update', 'features'), settingsPayload('features', [
        'features.exports' => false, 'features.import' => false, 'features.allowance' => false, 'features.goals' => false, 'features.whatif' => false,
    ]))->assertSessionHasNoErrors();

    $this->actingAs($user);
    $this->get(route('workspace.import', $ws))->assertNotFound();
    $this->get(route('workspace.goals', $ws))->assertNotFound();
    $this->get(route('workspace.whatif', $ws))->assertNotFound();
    $this->get(route('workspace.reports.export', [$ws, 'xlsx']))->assertNotFound();
    $this->get(route('workspace.dashboard', $ws))->assertOk()
        ->assertDontSee(route('workspace.import', $ws))
        ->assertDontSee(route('workspace.goals', $ws));
});

it('renders admin Markdown on the legal pages without raw HTML', function () {
    app(Settings::class)->set('legal.privacy_en', "## Our promise\n\nWe keep **nothing** we do not need.\n\n<script>alert('x')</script>\n\n[bad](javascript:alert(1))");

    $html = $this->withHeader('Accept-Language', 'en')->get('/privacy')->assertOk()->getContent();
    expect($html)->toContain('<h2>Our promise</h2>')->toContain('<strong>nothing</strong>')
        ->not->toContain("<script>alert('x')</script>")->not->toContain('javascript:alert');

    // French falls back to the built-in text.
    $this->post(route('locale.switch', 'fr'));
    $this->get('/privacy')->assertSee(__('legal.privacy.intro', [], 'fr'));
});

it('applies landing page content and section toggles', function () {
    $this->actingAs(admin())->put(route('admin.settings.update', 'landing'), settingsPayload('landing', [
        'landing.hero_title_en' => 'Budgets for real life',
        'landing.cta_primary_en' => 'Start now',
        'landing.sections' => ['how', 'features', 'privacy', 'faq'],
        'landing.faq_en' => "Q: Is it invented?\nA: Yes, every number here is invented.\n\nQ: Second question?\nA: Second answer.",
    ]))->assertSessionHasNoErrors();
    expect(settings('landing.faq_en'))->toHaveCount(2)
        ->and(settings('landing.sections'))->toMatchArray(['couples' => false, 'how' => true]);
    auth()->logout();

    $html = $this->withHeader('Accept-Language', 'en')->get('/')->assertOk()->getContent();
    expect($html)->toContain('Budgets for real life')->toContain('Start now')
        ->toContain('Is it invented?')->toContain('every number here is invented')
        ->not->toContain(__('landing.couples.title', [], 'en'))
        ->not->toContain(__('landing.faq.q1', [], 'en'));
});

it('takes the Google keys from the admin, secret encrypted, with .env as fallback', function () {
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);
    $this->actingAs(admin());

    $this->get(route('admin.settings.edit', 'google'))->assertOk()
        ->assertSee(__('admin_settings.google_check.off'))
        ->assertSee(url('/auth/google/callback'));

    $secret = 'GOCSPX-'.str_repeat('y', 20);
    $this->put(route('admin.settings.update', 'google'), settingsPayload('google', [
        'google.client_id' => '123-invented.apps.googleusercontent.com', 'google.client_secret' => $secret,
    ]))->assertSessionHasNoErrors();

    $raw = DB::table('platform_settings')->where('key', 'google.client_secret')->value('value');
    expect($raw)->not->toContain($secret);

    reapplySettings();
    expect(config('services.google.client_id'))->toBe('123-invented.apps.googleusercontent.com')
        ->and(config('services.google.client_secret'))->toBe($secret);

    $html = $this->get(route('admin.settings.edit', 'google'))->assertOk()->getContent();
    expect($html)->not->toContain($secret)->toContain(e(__('admin_settings.google_check.on')));

    auth()->logout();
    $this->get('/login')->assertSee(__('auth.google.continue'));

    // Emptied in the admin: the .env values are used again.
    $this->actingAs(admin())->put(route('admin.settings.update', 'google'), settingsPayload('google', [
        'google.client_id' => '', SettingsForm::field('google.client_secret').'_clear' => '1',
    ]) + [SettingsForm::field('google.client_secret').'_clear' => '1'])->assertSessionHasNoErrors();
    config(['services.google.client_id' => 'from-env', 'services.google.client_secret' => 'env-secret']);
    reapplySettings();
    expect(config('services.google.client_id'))->toBe('from-env')
        ->and(config('services.google.client_secret'))->toBe('env-secret');
});

it('lets the admin pick the month recap email template, "rounded" by default', function () {
    expect(app(Settings::class)->get('mail.recap_style'))->toBe('rounded');

    $this->actingAs(admin())
        ->put(route('admin.settings.update', 'mail'), settingsPayload('mail', ['mail.recap_style' => 'gauges']))
        ->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('mail.recap_style'))->toBe('gauges');

    $this->put(route('admin.settings.update', 'mail'), settingsPayload('mail', ['mail.recap_style' => 'pie']))
        ->assertSessionHasErrors();
});
