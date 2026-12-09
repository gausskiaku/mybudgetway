<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\GoogleLogin;
use App\Modules\Platform\Settings;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * "Continue with Google": signs in an existing account or creates one.
 *
 * Google has already confirmed the address, so no activation email is sent.
 * An account with the same address is linked automatically, but only when
 * Google says the address is verified. Every rule of the password login
 * still applies: suspension, pending deletion, two-factor challenge,
 * registration closed or by invitation.
 */
class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        abort_unless(GoogleLogin::enabled(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(GoogleLogin::enabled(), 404);

        // The person pressed "Cancel" on Google's page.
        if ($request->filled('error')) {
            return $this->fail('auth.google.cancelled');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::warning('Google sign-in failed.', ['exception' => get_class($e), 'error' => $e->getMessage()]);

            return $this->fail('auth.google.failed');
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));
        $verified = filter_var($google->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($email === '' || ! $verified) {
            return $this->fail('auth.google.unverified');
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            if (! $this->registrationAllowed($request)) {
                return $this->fail('auth.google.registration_closed');
            }
            $user = $this->createUser($email, (string) $google->getName());
        }

        if ($user->isSuspended()) {
            SecurityLogger::event(SecurityEvent::SUSPENDED_LOGIN_BLOCKED, $user->id);

            return redirect()->route('login')->withErrors(['email' => suspended_message()]);
        }

        // Deleted less than 30 days ago: Google proves it is the owner, so the restore page opens.
        if ($user->isPendingDeletion()) {
            RestoreAccountController::allow($request, $user);

            return redirect()->route('account.restore');
        }

        // Google confirmed the address: an account still waiting for its activation link is activated.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        // Two-factor authentication stays required (same screen as the password login).
        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    private function registrationAllowed(Request $request): bool
    {
        $mode = app(Settings::class)->get('access.registration');

        return $mode === 'open' || ($mode === 'invite' && $request->session()->has('invitation_token'));
    }

    private function createUser(string $email, string $name): User
    {
        $name = trim($name) !== '' ? trim($name) : Str::before($email, '@');

        $user = User::create([
            'name' => mb_substr($name, 0, 80),
            'email' => $email,
            // No password yet: "Forgot password" lets the person choose one later.
            'password' => Hash::make(Str::random(64)),
            'locale' => App::getLocale(),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();
        event(new Verified($user));

        return $user;
    }

    private function fail(string $key): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => __($key)]);
    }
}
