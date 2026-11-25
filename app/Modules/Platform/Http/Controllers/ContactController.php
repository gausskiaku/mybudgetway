<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Shared\Audit\Hasher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Public contact form of the home page. Bot checks (hidden field + minimum
 * fill time), per-IP and per-address limits; the message is stored first,
 * then emailed to the contact address. Its content is never logged.
 */
class ContactController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        // A bot filled the hidden field or sent the form too fast: pretend all is fine.
        if (! RegistrationGuard::passes($request->all())) {
            return redirect()->to(route('home').'#contact')->with('contact_sent', true);
        }

        $emailKey = 'contact-email:'.sha1(mb_strtolower($data['email']));
        if (RateLimiter::tooManyAttempts($emailKey, 3)) {
            throw ValidationException::withMessages(['message' => __('contact.too_many', ['minutes' => (int) ceil(RateLimiter::availableIn($emailKey) / 60)])])->redirectTo(route('home').'#contact');
        }
        RateLimiter::hit($emailKey, 3600);

        $message = ContactMessage::create($data + ['locale' => app()->getLocale(), 'ip_hash' => Hasher::hash($request->ip())]);

        $to = (string) (settings('brand.contact_email') ?: settings('brand.support_email'));
        if ($to !== '') {
            try {
                Mail::raw(__('contact.mail_body', ['name' => $data['name'], 'email' => $data['email'], 'message' => $data['message']]), function ($m) use ($to, $data) {
                    $m->to($to)->replyTo($data['email'], $data['name'])->subject(__('contact.mail_subject', ['app' => brand_name(), 'subject' => $data['subject']]));
                });
                $message->forceFill(['mailed' => true])->save();
            } catch (\Throwable) {
                // Kept in the admin inbox; nothing about the content is logged.
            }
        }

        return redirect()->to(route('home').'#contact')->with('contact_sent', true);
    }
}
