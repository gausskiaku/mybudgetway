<?php

namespace App\Providers;

use App\Modules\Identity\Actions\CreateNewUser;
use App\Modules\Identity\Actions\ResetUserPassword;
use App\Modules\Identity\Actions\UpdateUserPassword;
use App\Modules\Identity\Actions\UpdateUserProfileInformation;
use App\Modules\Identity\Http\Controllers\RestoreAccountController;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Suspended accounts cannot log in.
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::query()->where('email', Str::lower((string) $request->input('email')))->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->isSuspended()) {
                SecurityLogger::event(SecurityEvent::SUSPENDED_LOGIN_BLOCKED, $user->id);

                throw ValidationException::withMessages(['email' => suspended_message()]);
            }

            // Deleted less than 30 days ago: the right password opens the restore page.
            if ($user->isPendingDeletion()) {
                RestoreAccountController::allow($request, $user);

                throw new HttpResponseException(redirect()->route('account.restore'));
            }

            return $user;
        });

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.register'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('invitations', function (Request $request) {
            return Limit::perHour(20)->by('invite:'.($request->user()?->id ?? $request->ip()));
        });
    }
}
