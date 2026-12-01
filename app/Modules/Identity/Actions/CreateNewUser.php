<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Services\WorkspaceService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        // Bot protection: honeypot must stay empty, form must take a few seconds.
        if (! RegistrationGuard::passes($input)) {
            SecurityLogger::event(SecurityEvent::REGISTRATION_BLOCKED);

            throw ValidationException::withMessages(['email' => __('auth.registration_blocked')]);
        }

        Validator::make($input, [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
        ], $this->pendingDeletion($input) ? ['email.unique' => __('account.restore.register')] : [])->validate();

        $user = User::create([
            'name' => trim($input['name']),
            'email' => mb_strtolower(trim($input['email'])),
            'password' => Hash::make($input['password']),
            'locale' => App::getLocale(),
        ]);

        // Email verification switched off by the platform admin (not recommended).
        if (! settings('access.require_verification')) {
            $user->forceFill(['email_verified_at' => now()])->save();
            app(WorkspaceService::class)->ensurePersonalWorkspace($user);
        }

        return $user;
    }

    /**
     * The address belongs to an account deleted less than 30 days ago.
     *
     * @param  array<string, string>  $input
     */
    private function pendingDeletion(array $input): bool
    {
        return Installed::accountRestore() && is_string($input['email'] ?? null)
            && User::query()->where('email', mb_strtolower(trim($input['email'])))->whereNotNull('deletion_requested_at')->exists();
    }
}
