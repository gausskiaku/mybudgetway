<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccountService;
use App\Modules\Identity\Services\DataExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountController extends Controller
{
    public function __construct(private AccountService $accounts, private DataExportService $export) {}

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
            'confirm' => ['accepted'],
        ]);

        $user = $request->user();
        $blocking = $this->accounts->blockingWorkspaces($user);
        if ($blocking->isNotEmpty()) {
            return back()->withErrors(['account' => __('account.errors.transfer_first', ['names' => $blocking->pluck('name')->join(', ')])])
                // Direct links to each space's Members page, where ownership is transferred.
                ->with('transfer_links', $blocking->map(fn ($w) => ['name' => $w->name, 'url' => route('workspace.members', $w)])->values()->all());
        }

        // Log out first: logging out saves the user (remember token), which
        // would otherwise re-insert the deleted row.
        Auth::guard('web')->logout();
        $this->accounts->delete($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('account.deleted'));
    }

    /**
     * Everything the user can see, in one Excel workbook.
     */
    public function export(Request $request): StreamedResponse
    {
        return $this->export->download($request->user());
    }
}
