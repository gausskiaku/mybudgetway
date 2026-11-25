<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Platform\Services\ContactMailer;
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
            'mailConfigured' => ContactMailer::configured(),
        ]);
    }

    public function handle(string $message): RedirectResponse
    {
        $m = ContactMessage::query()->where('public_id', $message)->firstOrFail();
        $m->forceFill(['handled_at' => $m->handled_at ? null : now()])->save();
        SecurityLogger::audit('admin.message.handled', $m, ['handled_at'], null);

        return back()->with('toast', __('common.saved'));
    }

    /**
     * Try to email a stored message again (after fixing the mail settings).
     */
    public function retry(string $message, ContactMailer $mailer): RedirectResponse
    {
        $m = ContactMessage::query()->where('public_id', $message)->firstOrFail();
        $sent = $mailer->send($m);
        SecurityLogger::audit('admin.message.retry', $m, ['mailed'], null);

        return back()->with('toast', $sent ? __('contact.retry_sent') : __('contact.reasons.'.$m->mail_error));
    }

    public function destroy(string $message): RedirectResponse
    {
        $m = ContactMessage::query()->where('public_id', $message)->firstOrFail();
        SecurityLogger::audit('admin.message.deleted', $m, [], null);
        $m->delete();

        return back()->with('toast', __('common.deleted'));
    }
}
