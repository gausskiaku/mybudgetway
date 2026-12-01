<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\ErrorReport;
use App\Modules\Platform\Services\ContactMailer;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ErrorController extends Controller
{
    public function index(Request $request): View
    {
        $open = $request->query('show') !== 'resolved';

        return view('admin.errors', [
            'errorsList' => ErrorReport::query()->when($open, fn ($q) => $q->whereNull('resolved_at'), fn ($q) => $q->whereNotNull('resolved_at'))
                ->orderByDesc('last_at')->paginate(30)->withQueryString(),
            'open' => $open,
            'mailConfigured' => ContactMailer::configured(),
        ]);
    }

    public function resolve(string $error): RedirectResponse
    {
        $e = ErrorReport::query()->where('public_id', $error)->firstOrFail();
        $e->forceFill(['resolved_at' => $e->resolved_at ? null : now()])->save();
        SecurityLogger::audit('admin.error.resolved', null, ['resolved_at'], null);

        return back()->with('toast', __('common.saved'));
    }
}
