<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Platform\Services\ContactMailer;
use App\Modules\Shared\Audit\Hasher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Contact form of the home page and of "Help & contact" in the app. Bot
 * checks (hidden field + minimum fill time), per-IP and per-address limits;
 * the message is stored first, then emailed to the contact address. Its
 * content is never logged. Success and errors come back to the form itself.
 */
class ContactController extends Controller
{
    public function help(Request $request): View
    {
        // "every euro / dollar": the currency of the person's last space.
        $currency = currency_name($request->user()->lastWorkspace?->currency ?? 'EUR');
        $faq = array_map(fn ($i) => ['q' => __('help.faq.q'.$i), 'a' => __('help.faq.a'.$i, ['currency_name' => $currency])], range(1, 6));

        return view('help', ['faq' => $faq, 'user' => $request->user()]);
    }

    public function store(Request $request, ContactMailer $mailer): RedirectResponse
    {
        $fromApp = $request->input('origin') === 'app' && $request->user() !== null;
        $back = $fromApp ? route('help').'#contact' : route('home').'#contact';

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($back);
        }
        $data = $validator->validated();

        // A bot filled the hidden field or sent the form too fast: pretend all is fine.
        if (! $fromApp && ! RegistrationGuard::passes($request->all())) {
            return redirect()->to($back)->with('contact_sent', true);
        }

        $emailKey = 'contact-email:'.sha1(mb_strtolower($data['email']));
        if (RateLimiter::tooManyAttempts($emailKey, 3)) {
            throw ValidationException::withMessages(['message' => __('contact.too_many', ['minutes' => (int) ceil(RateLimiter::availableIn($emailKey) / 60)])])->redirectTo($back);
        }
        RateLimiter::hit($emailKey, 3600);

        $message = ContactMessage::create($data + [
            'locale' => app()->getLocale(),
            'origin' => $fromApp ? 'app' : 'site',
            'ip_hash' => Hasher::hash($request->ip()),
        ]);
        $mailer->send($message);

        return redirect()->to($back)->with('contact_sent', true);
    }
}
