@extends('admin.layout')
@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.messages') }}</h1>
        <div class="flex gap-1 rounded-lg bg-elevated p-1 text-sm">
            <a href="{{ route('admin.messages') }}" class="rounded-md px-3 py-1.5 {{ $open ? 'bg-card' : 'text-muted' }}">{{ __('contact.admin_open', ['count' => $openCount]) }}</a>
            <a href="{{ route('admin.messages', ['show' => 'handled']) }}" class="rounded-md px-3 py-1.5 {{ $open ? 'text-muted' : 'bg-card' }}">{{ __('contact.admin_handled') }}</a>
        </div>
    </div>
    <ul class="space-y-3" data-testid="admin-messages">
        @forelse ($messages as $m)
            <li class="rounded-xl border border-line/60 bg-card p-4 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold">{{ $m->subject }}</p>
                    <span class="text-xs text-muted">{{ \App\Modules\Shared\Support\Format::date($m->created_at->toImmutable()) }} {{ $m->created_at->format('H:i') }} · {{ strtoupper($m->locale) }} @if ($m->origin === 'app') · {{ __('contact.from_app') }} @endif</span>
                </div>
                <p class="mt-1 text-xs text-muted">{{ $m->name }} · <a class="text-mint hover:underline" href="mailto:{{ $m->email }}">{{ $m->email }}</a></p>
                <p class="mt-2 whitespace-pre-line">{{ $m->message }}</p>
                @unless ($m->mailed)
                    {{-- Why it was not emailed, and how to fix it. --}}
                    @php($reason = $m->mail_error ?: ($mailConfigured ? 'failed' : 'not_configured'))
                    <div class="mt-3 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-xs" data-testid="mail-reason">
                        <p class="font-medium text-warning">{{ __('contact.not_mailed') }} — {{ __('contact.reasons.'.$reason) }}</p>
                        @if (in_array($reason, ['not_configured', 'failed'], true))
                            <a href="{{ route('admin.settings.edit', 'mail') }}" class="mt-1 inline-block text-mint hover:underline">{{ __('contact.open_mail_settings') }}</a>
                        @else
                            <a href="{{ route('admin.settings.edit', 'branding') }}" class="mt-1 inline-block text-mint hover:underline">{{ __('contact.open_branding_settings') }}</a>
                        @endif
                    </div>
                @endunless
                @if ($m->replied_at)
                    <div class="mt-3 rounded-lg bg-accent/10 px-3 py-2" data-testid="message-reply">
                        <p class="text-xs text-muted">{{ __('contact.replied_on', ['date' => \App\Modules\Shared\Support\Format::date($m->replied_at->toImmutable()).' '.$m->replied_at->format('H:i')]) }}</p>
                        <p class="mt-1 whitespace-pre-line">{{ $m->reply }}</p>
                    </div>
                @endif
                <details class="mt-3" data-testid="reply-form" @if ($errors->has('reply') && old('_message') === $m->public_id) open @endif>
                    <summary class="inline-flex min-h-11 cursor-pointer items-center font-medium text-mint">{{ $m->replied_at ? __('contact.reply_again') : __('contact.reply') }}</summary>
                    <form method="POST" action="{{ route('admin.messages.reply', $m->public_id) }}" class="mt-2 space-y-2">
                        @csrf
                        <input type="hidden" name="_message" value="{{ $m->public_id }}">
                        <textarea name="reply" rows="6" maxlength="5000" required aria-label="{{ __('contact.reply') }}" class="block w-full rounded-lg border border-line bg-surface px-3 py-2">{{ old('_message') === $m->public_id ? old('reply') : '' }}</textarea>
                        <x-button icon="check">{{ __('contact.reply_send') }}</x-button>
                    </form>
                </details>
                <div class="mt-3 flex flex-wrap gap-2">
                    @unless ($m->mailed)
                        <form method="POST" action="{{ route('admin.messages.retry', $m->public_id) }}">@csrf <x-button size="sm" variant="secondary" icon="repeat" data-testid="mail-retry">{{ __('contact.retry') }}</x-button></form>
                    @endunless
                    <form method="POST" action="{{ route('admin.messages.handle', $m->public_id) }}">@csrf <x-button size="sm" variant="secondary" icon="check">{{ $m->handled_at ? __('contact.reopen') : __('contact.mark_handled') }}</x-button></form>
                    <form method="POST" action="{{ route('admin.messages.destroy', $m->public_id) }}" data-confirm="{{ __('common.dialog.irreversible') }}">@csrf @method('DELETE') <x-button size="sm" variant="danger" icon="trash">{{ __('common.delete') }}</x-button></form>
                </div>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('contact.admin_empty') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $messages->links() }}</div>
@endsection
