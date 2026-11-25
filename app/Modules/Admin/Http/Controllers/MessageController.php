<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Messages from the public contact form (kept even when email fails).
 */
class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $open = $request->query('show') !== 'handled';

        return view('admin.messages', [
            'messages' => ContactMessage::query()->when($open, fn ($q) => $q->whereNull('handled_at'), fn ($q) => $q->whereNotNull('handled_at'))
                ->latest('id')->paginate(20)->withQueryString(),
            'open' => $open,
            'openCount' => ContactMessage::query()->whereNull('handled_at')->count(),
        ]);
    }

    public function handle(string $message): RedirectResponse
    {
        $m = ContactMessage::query()->where('public_id', $message)->firstOrFail();
        $m->forceFill(['handled_at' => $m->handled_at ? null : now()])->save();
        SecurityLogger::audit('admin.message.handled', $m, ['handled_at'], null);

        return back()->with('toast', __('common.saved'));
    }

    public function destroy(string $message): RedirectResponse
    {
        $m = ContactMessage::query()->where('public_id', $message)->firstOrFail();
        SecurityLogger::audit('admin.message.deleted', $m, [], null);
        $m->delete();

        return back()->with('toast', __('common.deleted'));
    }
}
