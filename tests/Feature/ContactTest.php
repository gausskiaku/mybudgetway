<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Platform\Settings;
use Illuminate\Support\Facades\DB;

/*
| Round 4: contact form on the public landing page. Invented data only.
*/

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Robin Example', 'email' => 'robin@example.test', 'subject' => 'A question',
        'message' => 'Hello, how do I share a budget with my partner?',
        RegistrationGuard::HONEYPOT => '', RegistrationGuard::TIMESTAMP => RegistrationGuard::token(time() - 10),
    ], $overrides);
}

it('shows the contact section with nav and footer links in both languages', function () {
    $this->withHeader('Accept-Language', 'fr')->get('/')->assertSee('id="contact"', false)->assertSee('Nous écrire')
        ->assertSee('data-testid="footer-contact"', false)->assertSee(route('home').'#contact', false);
    $this->post(route('locale.switch', 'en'));
    $this->get('/')->assertSee('Write to us');
});

it('stores the message, emails the contact address and thanks the visitor', function () {
    app(Settings::class)->set('brand.contact_email', 'hello@mybudget.test');

    $this->post(route('contact.store'), contactPayload())->assertRedirect(route('home').'#contact');
    $m = ContactMessage::query()->sole();
    expect($m->mailed)->toBeTrue()->and($m->message)->toContain('share a budget');
    // Encrypted at rest.
    expect(DB::table('contact_messages')->value('message'))->not->toContain('share a budget');

    $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($mail->getTo()[0]->getAddress())->toBe('hello@mybudget.test')
        ->and($mail->getReplyTo()[0]->getAddress())->toBe('robin@example.test');

    $this->get('/')->assertSee('data-testid="contact-sent"', false);
});

it('falls back to the support address, and keeps the message when mail fails', function () {
    app(Settings::class)->set('brand.support_email', 'support@mybudget.test');
    $this->post(route('contact.store'), contactPayload());
    expect(app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getTo()[0]->getAddress())->toBe('support@mybudget.test');

    app(Settings::class)->set('brand.support_email', '');
    $this->post(route('contact.store'), contactPayload(['email' => 'other@example.test']));
    expect(ContactMessage::query()->where('email', 'other@example.test')->sole()->mailed)->toBeFalse();
});

it('ignores bots and limits repeated messages', function () {
    $this->post(route('contact.store'), contactPayload([RegistrationGuard::HONEYPOT => 'http://spam.test']));
    $this->post(route('contact.store'), contactPayload([RegistrationGuard::TIMESTAMP => RegistrationGuard::token(time())]));
    expect(ContactMessage::count())->toBe(0);

    $this->post(route('contact.store'), contactPayload(['message' => 'short']))->assertSessionHasErrors('message');

    foreach (range(1, 3) as $i) {
        $this->post(route('contact.store'), contactPayload(['subject' => "Q{$i}"]));
    }
    $this->post(route('contact.store'), contactPayload(['subject' => 'Q4']))->assertSessionHasErrors('message');
    expect(ContactMessage::count())->toBe(3);

    // Per IP too (named limiter: 10 per hour; 7 requests so far).
    foreach (range(1, 3) as $i) {
        $this->post(route('contact.store'), contactPayload(['email' => "x{$i}@example.test"]));
    }
    $this->post(route('contact.store'), contactPayload(['email' => 'x9@example.test']))->assertStatus(429);
});

it('never writes the message content to the log', function () {
    $log = storage_path('logs/laravel.log');
    $before = is_file($log) ? filesize($log) : 0;
    $this->post(route('contact.store'), contactPayload(['message' => 'Secret invented content 12345']));
    $added = is_file($log) ? (string) file_get_contents($log, false, null, $before) : '';
    expect($added)->not->toContain('Secret invented content');
});

it('lists messages in the admin, marks them handled and deletes them (admins only)', function () {
    $this->post(route('contact.store'), contactPayload());
    $m = ContactMessage::query()->sole();
    $admin = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->get(route('admin.messages'))->assertOk()->assertSee('A question')->assertSee('share a budget');
    $this->post(route('admin.messages.handle', $m->public_id))->assertRedirect();
    expect($m->fresh()->handled_at)->not->toBeNull();
    $this->get(route('admin.messages'))->assertDontSee('A question');
    $this->get(route('admin.messages', ['show' => 'handled']))->assertSee('A question');
    $this->delete(route('admin.messages.destroy', $m->public_id))->assertRedirect();
    expect(ContactMessage::count())->toBe(0);

    $this->actingAs(User::factory()->create())->get(route('admin.messages'))->assertNotFound();
});
