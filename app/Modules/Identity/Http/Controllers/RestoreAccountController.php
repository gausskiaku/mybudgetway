<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Restoring a deleted account within 30 days. The right to restore comes
 * from the signed link of the email, or from a login with the right password
 * (kept 15 minutes in the session). Restoring never logs in: the normal
 * login, with its second step, follows.
 */
class RestoreAccountController extends Controller
{
    public const SESSION = 'restore_account';

    public function __construct(private AccountService $accounts) {}

    public static function allow(Request $request, User $user): void
    {
        $request->session()->put(self::SESSION, ['id' => $user->id, 'until' => now()->addMinutes(15)->timestamp]);
    }

    public function link(Request $request, string $user): RedirectResponse
    {
        $account = User::query()->where('public_id', $user)->whereNotNull('deletion_requested_at')->first();
        if (! $account) {
            return redirect()->route('login')->with('status', __('account.restore.nothing'));
        }
        self::allow($request, $account);

        return redirect()->route('account.restore');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);

        return $user
            ? view('auth.restore-account', ['user' => $user, 'until' => $this->accounts->erasedOn($user)])
            : redirect()->route('login');
    }

    public function restore(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->session()->forget(self::SESSION);
        if (! $user || ! $this->accounts->restore($user)) {
            return redirect()->route('login')->with('status', __('account.restore.nothing'));
        }

        return redirect()->route('login')->with('status', __('account.restore.done'));
    }

    private function user(Request $request): ?User
    {
        $grant = $request->session()->get(self::SESSION);
        if (! is_array($grant) || $grant['until'] < now()->timestamp) {
            return null;
        }
        $user = User::query()->find($grant['id']);

        return $user?->isPendingDeletion() && $this->accounts->erasedOn($user)->isFuture() ? $user : null;
    }
}
