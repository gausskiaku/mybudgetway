@extends('admin.layout')
@php($fmt = fn ($d) => $d ? \App\Modules\Shared\Support\Format::date(\Carbon\CarbonImmutable::parse($d)).' '.\Carbon\CarbonImmutable::parse($d)->format('H:i') : '—')
@php($self = $user->id === auth()->id())
@section('content')
    <a href="{{ route('admin.users') }}" class="mb-3 inline-flex items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('admin.nav.users') }}</a>
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ $user->name }}</h1>
        @if ($user->isPlatformAdmin())<span class="rounded-full bg-warning/15 px-2 py-0.5 text-xs text-warning">{{ __('admin.platform_admin') }}</span>@endif
        @if ($user->isSuspended())<span class="rounded-full bg-danger/15 px-2 py-0.5 text-xs text-danger">{{ __('admin.suspended') }}</span>@endif
    </div>

    @if ($user->isPendingDeletion())
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-danger/40 bg-danger/10 p-4 text-sm" data-testid="pending-deletion">
            <p class="flex-1">{{ __('admin.pending_deletion_text', ['date' => $fmt($user->deletion_requested_at->toImmutable()->addDays(\App\Modules\Identity\Services\AccountService::GRACE_DAYS))]) }}</p>
            <form method="POST" action="{{ route('admin.users.restore', $user) }}">@csrf <x-button variant="secondary" icon="undo">{{ __('account.restore.action') }}</x-button></form>
        </div>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('admin.account_metadata')">
            <dl class="divide-y divide-line text-sm" data-testid="user-metadata">
                @foreach ([
                    __('auth.email') => $user->email,
                    __('admin.verified') => $user->email_verified_at ? $fmt($user->email_verified_at) : __('common.no'),
                    __('admin.two_factor') => $user->two_factor_confirmed_at ? __('common.yes') : __('common.no'),
                    __('admin.language') => strtoupper((string) $user->locale),
                    __('admin.workspaces_count') => $user->workspaces_count,
                    __('admin.created') => $fmt($user->created_at),
                    __('admin.last_login') => $fmt($lastLogin),
                    __('admin.status') => $user->isSuspended() ? __('admin.suspended') : __('admin.active'),
                ] as $label => $value)
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ $label }}</dt><dd class="break-all text-right font-medium">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-card>

        <x-card :title="__('admin.actions')">
            @if ($self)
                <p class="text-sm text-muted">{{ __('admin.self_actions') }}</p>
            @else
                <div class="grid gap-2 sm:grid-cols-2">
                    @if ($user->isSuspended())
                        <form method="POST" action="{{ route('admin.users.activate', $user) }}">@csrf <x-button variant="secondary" icon="check" class="w-full">{{ __('admin.activate') }}</x-button></form>
                    @else
                        <form method="POST" action="{{ route('admin.users.suspend', $user) }}" data-confirm="{{ __('admin.confirm_suspend') }}" data-confirm-title="{{ __('admin.suspend') }}" data-confirm-action="{{ __('admin.suspend') }}">@csrf <x-button variant="danger" icon="lock" class="w-full">{{ __('admin.suspend') }}</x-button></form>
                    @endif
                    @if (! $user->email_verified_at)
                        <form method="POST" action="{{ route('admin.users.verification', $user) }}">@csrf <x-button variant="secondary" icon="repeat" class="w-full">{{ __('admin.resend_verification') }}</x-button></form>
                    @endif
                    <form method="POST" action="{{ route('admin.users.reset', $user) }}" data-confirm="{{ __('admin.confirm_reset') }}" data-confirm-tone="neutral" data-confirm-title="{{ __('admin.force_reset') }}">@csrf <x-button variant="secondary" icon="lock" class="w-full">{{ __('admin.force_reset') }}</x-button></form>
                    @if ($user->isPlatformAdmin())
                        @if ($adminCount > 1)
                            <form method="POST" action="{{ route('admin.users.demote', $user) }}" data-confirm="{{ __('admin.confirm_demote') }}" data-confirm-title="{{ __('admin.demote') }}" data-confirm-action="{{ __('admin.demote') }}">@csrf <x-button variant="secondary" icon="down" class="w-full">{{ __('admin.demote') }}</x-button></form>
                        @else
                            <p class="text-xs text-muted sm:col-span-2">{{ __('admin.errors.last_admin') }}</p>
                        @endif
                    @else
                        <form method="POST" action="{{ route('admin.users.promote', $user) }}" data-confirm="{{ __('admin.confirm_promote') }}" data-confirm-tone="neutral" data-confirm-title="{{ __('admin.promote') }}">@csrf <x-button variant="secondary" icon="shield" class="w-full">{{ __('admin.promote') }}</x-button></form>
                    @endif
                </div>

                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <form method="POST" action="{{ route('admin.users.sessions', $user) }}">@csrf <x-button variant="secondary" icon="logout" class="w-full">{{ __('admin.close_sessions') }}</x-button></form>
                    @if ($user->two_factor_confirmed_at)
                        <form method="POST" action="{{ route('admin.users.two-factor', $user) }}" data-confirm="{{ __('admin.confirm_two_factor') }}" data-confirm-title="{{ __('admin.remove_two_factor') }}" data-confirm-action="{{ __('admin.remove_two_factor') }}">@csrf <x-button variant="secondary" icon="lock" class="w-full">{{ __('admin.remove_two_factor') }}</x-button></form>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-5 space-y-3 border-t border-line pt-4" data-testid="edit-user">
                    @csrf @method('PUT')
                    <x-input name="name" :label="__('auth.name')" :value="$user->name" required maxlength="80" />
                    <x-input name="email" type="email" :label="__('auth.email')" :value="$user->email" required :hint="__('admin.email_change_hint')" />
                    <x-button variant="secondary" class="w-full">{{ __('common.save') }}</x-button>
                </form>
                <div class="mt-5 border-t border-line pt-4">
                    <x-button type="button" variant="danger" icon="trash" class="w-full" x-data x-on:click="$dispatch('open-sheet', 'delete-user')">{{ __('admin.delete_account') }}</x-button>
                </div>
            @endif
        </x-card>
    </div>

    <x-card :title="__('admin.recent_events')" class="mt-4" padding="p-0">
        <ul class="divide-y divide-line text-sm">
            @forelse ($events as $e)
                <li class="flex justify-between gap-3 px-4 py-2.5 sm:px-5"><span>{{ __('admin.events.'.$e->type) }}</span><span class="tabular text-muted">{{ $fmt($e->created_at) }}</span></li>
            @empty
                <li class="px-4 py-4 text-muted sm:px-5">{{ __('admin.no_events') }}</li>
            @endforelse
        </ul>
    </x-card>

    @unless ($self)
        <x-bottom-sheet name="delete-user" :title="__('admin.delete_account')">
            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="space-y-4">
                @csrf @method('DELETE')
                <p class="text-sm text-muted">{{ __('admin.delete_warning') }}</p>
                <x-input name="confirm_email" :label="__('admin.type_email_to_confirm', ['email' => $user->email])" autocomplete="off" required />
                <x-button variant="danger" icon="trash" class="w-full">{{ __('admin.delete_account') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endunless
@endsection
