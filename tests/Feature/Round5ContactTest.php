<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Platform\Settings;

/*
| Round 5 #7: contact form comes back to itself with the success at the top,
| "Help & contact" in the app, admin inbox explains why a message was not
| emailed and can retry. Invented data only.
*/

function r5Contact(array $overrides = []): array
{
    return array_merge([
        'name' => 'Inès Exemple', 'email' => 'ines@example.test', 'subject' => 'Une question',
        'message' => 'Bonjour, comment partager un budget ?',
        RegistrationGuard::HONEYPOT => '', RegistrationGuard::TIMESTAMP => RegistrationGuard::token(time() - 10),
    ], $overrides);
}

it('(a) comes back to #contact with the success at the top of an empty form, errors too', function () {
    app(Settings::class)->set('brand.contact_email', 'hello@mybudget.test');
    $this->post(route('contact.store'), r5Contact())->assertRedirect(route('home').'#contact');
    $html = $this->get('/')->getContent();
    $sent = strpos($html, 'data-testid="contact-sent"');
    $form = strpos($html, 'data-testid="contact-form"');
    expect($sent)->toBeInt()->and($form)->toBeInt()->and($sent)->toBeLessThan($form);   // success above the form
    expect($html)->toContain('scrollIntoView')->not->toContain('Bonjour, comment partager');   // form cleared

    $this->post(route('contact.store'), r5Contact(['message' => 'court']))->assertRedirect(route('home').'#contact')->assertSessionHasErrors('message');
});

it('(b) "Help & contact" is in the app menu, with a short FAQ and a prefilled form', function () {
    $user = User::factory()->create(['name' => 'Tom Test', 'email' => 'tom@example.test', 'locale' => 'fr']);
    workspaceFor($user);
    $this->actingAs($user)->get(route('settings'))->assertSee(route('help'), false)->assertSee('Aide et contact');
    $this->get(route('help'))->assertOk()->assertSee('data-testid="help-faq"', false)
        ->assertSee('value="Tom Test"', false)->assertSee('value="tom@example.test"', false)
        ->assertSee('name="origin" value="app"', false);

    $this->post(route('contact.store'), r5Contact(['origin' => 'app', 'name' => 'Tom Test', 'email' => 'tom@example.test']))
        ->assertRedirect(route('help').'#contact');
    expect(ContactMessage::query()->sole()->origin)->toBe('app');
    $this->get(route('help'))->assertSee('data-testid="contact-sent"', false);
});

it('(c) the admin inbox says why a message was not emailed and can retry', function () {
    $admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    app(Settings::class)->set('brand.contact_email', '');
    app(Settings::class)->set('brand.support_email', '');
    $this->post(route('contact.store'), r5Contact());
    $m = ContactMessage::query()->sole();
    expect($m->mailed)->toBeFalse()->and($m->mail_error)->toBe('no_address');

    $this->actingAs($admin)->get(route('admin.messages'))->assertOk()
        ->assertSee('data-testid="mail-reason"', false)->assertSee('aucune adresse de contact', false)
        ->assertSee(route('admin.settings.edit', 'branding'), false)->assertSee('data-testid="mail-retry"', false);

    // Mail not configured (log mailer): explained, with the link to Settings > Email.
    config(['mail.default' => 'log']);
    app(Settings::class)->set('brand.contact_email', 'hello@mybudget.test');
    $this->post(route('admin.messages.retry', $m->public_id))->assertSessionHas('toast');
    expect($m->fresh()->mail_error)->toBe('not_configured');
    $this->get(route('admin.messages'))->assertSee('Paramètres > Courriel')->assertSee(route('admin.settings.edit', 'mail'), false);

    // Fixed: retry sends it.
    config(['mail.default' => 'array']);
    $this->post(route('admin.messages.retry', $m->public_id))->assertSessionHas('toast', __('contact.retry_sent'));
    expect($m->fresh()->mailed)->toBeTrue()->and($m->fresh()->mail_error)->toBeNull();
});
