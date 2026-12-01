<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use Dotenv\Dotenv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * One-time web installer for shared hosting without SSH: creates the tables
 * and the first platform admin. Only reachable with the random INSTALL_TOKEN
 * from .env (32+ characters) and disabled for good once it has run (lock
 * file), so it answers 404 afterwards.
 */
class InstallController extends Controller
{
    public static function lockPath(): string
    {
        return storage_path('app/installed.lock');
    }

    /**
     * The token as written in .env right now: on the server the configuration
     * is cached, and the owner edits .env by hand without a terminal.
     */
    private static function token(): string
    {
        if (! app()->configurationIsCached()) {
            return (string) config('app.install_token');
        }
        try {
            $env = Dotenv::parse((string) @file_get_contents(app()->environmentFilePath()));
        } catch (\Throwable) {
            $env = [];
        }

        return (string) ($env['INSTALL_TOKEN'] ?? '');
    }

    private function guard(string $token): void
    {
        $expected = self::token();
        abort_unless(strlen($expected) >= 32 && hash_equals($expected, $token) && ! is_file(self::lockPath()), 404);
    }

    public function show(string $token): View
    {
        $this->guard($token);
        $migrated = Schema::hasTable('migrations') && Schema::hasTable('users');

        return view('install', [
            'token' => $token,
            'migrated' => $migrated,
            'hasAdmin' => $migrated && User::query()->where('platform_role', User::ROLE_PLATFORM_ADMIN)->exists(),
        ]);
    }

    public function migrate(string $token): RedirectResponse
    {
        $this->guard($token);
        Artisan::call('migrate', ['--force' => true]);

        return redirect()->route('install', $token)->with('toast', __('install.migrated'));
    }

    public function admin(Request $request, string $token): RedirectResponse
    {
        $this->guard($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        // Already registered: the same person, proven by their password, becomes admin.
        $existing = User::query()->where('email', mb_strtolower($data['email']))->first();
        if ($existing && ! Hash::check($data['password'], $existing->password)) {
            throw ValidationException::withMessages(['email' => __('install.existing_password')]);
        }
        if ($existing) {
            $existing->forceFill(['platform_role' => User::ROLE_PLATFORM_ADMIN, 'email_verified_at' => $existing->email_verified_at ?? now(), 'suspended_at' => null])->save();

            return $this->finish();
        }

        $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'locale' => app()->getLocale()]);
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'platform_role' => User::ROLE_PLATFORM_ADMIN,
            'email_verified_at' => now(),
        ])->save();

        return $this->finish();
    }

    private function finish(): RedirectResponse
    {
        // Done: the installer disables itself for good.
        @mkdir(dirname(self::lockPath()), 0755, true);
        file_put_contents(self::lockPath(), now()->toIso8601String());

        return redirect()->route('login')->with('status', __('install.done'));
    }
}
