<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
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

    private function guard(string $token): void
    {
        $expected = (string) config('app.install_token');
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
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);

        $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'locale' => app()->getLocale()]);
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'platform_role' => User::ROLE_PLATFORM_ADMIN,
            'email_verified_at' => now(),
        ])->save();

        // Done: the installer disables itself for good.
        @mkdir(dirname(self::lockPath()), 0755, true);
        file_put_contents(self::lockPath(), now()->toIso8601String());

        return redirect()->route('login')->with('status', __('install.done'));
    }
}
