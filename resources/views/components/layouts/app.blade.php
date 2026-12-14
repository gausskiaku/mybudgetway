@props(['title' => null, 'workspace' => null])
@php
    $user = auth()->user();
    $ws = $workspace ?? ($currentWorkspace ?? null) ?? $user?->lastWorkspace;
    $wsList = $user ? \App\Modules\Workspaces\Models\Workspace::query()->forUser($user)->orderByRaw("FIELD(type, 'personal') DESC")->orderBy('name')->get(['id', 'public_id', 'name', 'type', 'color']) : collect();
    if ($ws && ! $wsList->contains('id', $ws->id)) { $ws = $wsList->first(); }
    $route = request()->route()?->getName() ?? '';
    $nav = $ws ? array_values(array_filter([
        ['workspace.dashboard', 'home', __('nav.overview')],
        ['workspace.planning', 'calendar', __('nav.planning')],
        ['workspace.transactions', 'list', __('nav.transactions')],
        feature_enabled('goals') ? ['workspace.goals', 'target', __('nav.goals')] : null,
        feature_enabled('debts') ? ['workspace.debts', 'debt', __('nav.debts')] : null,
        feature_enabled('circles') && \App\Modules\Shared\Support\Installed::circles() ? ['workspace.circles', 'repeat', __('nav.circles')] : null,
        \App\Modules\Shared\Support\Installed::netWorth() ? ['workspace.wealth', 'piggy', __('nav.wealth')] : null,
        \App\Modules\Shared\Support\Installed::split() && $ws->type !== 'personal' ? ['workspace.household', 'users', __('nav.household')] : null,
        ['workspace.reports', 'chart', __('nav.reports')],
        feature_enabled('whatif') ? ['workspace.whatif', 'whatif', __('nav.whatif')] : null,
        ['workspace.settings', 'settings', __('nav.workspace_settings')],
    ])) : [];
    // Mobile bottom bar: Overview, Planning, +, Transactions, then Goals (or What-if, or Reports when switched off).
    $bottomLast = feature_enabled('goals') ? ['workspace.goals', 'target', __('nav.goals')]
        : (feature_enabled('whatif') ? ['workspace.whatif', 'whatif', __('nav.whatif')] : ['workspace.reports', 'chart', __('nav.reports')]);
    $isActive = fn (string $name) => $route === $name || str_starts_with($route, $name.'.');
    // Allowance proposals waiting for MY answer: flagged in every space.
    $pendingAllowances = $user && feature_enabled('allowance') ? \App\Modules\Planning\Models\AllowanceLink::query()->where('member_id', $user->id)->where('status', 'pending')->count() : 0;
@endphp
<!DOCTYPE html>
<html data-skin="app" lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $user?->theme === 'dark' ? 'dark' : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $user?->theme === 'dark' ? '#171512' : '#F6F7F6' }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ brand_name() }}</title>
    @include('components.layouts.partials.head-brand')
    @include('offline.partials.meta', ['offlineWs' => $ws, 'offlineSpaces' => $wsList])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-accent focus:px-3 focus:py-2 focus:text-accent-contrast">{{ __('nav.skip_to_content') }}</a>

<div x-data="{ collapsed: $persist(false).as('mbw-sidebar') }" class="lg:flex">
    {{-- Desktop sidebar --}}
    <aside class="hidden lg:flex lg:sticky lg:top-0 lg:h-dvh shrink-0 flex-col border-r border-line bg-surface transition-[width] duration-200"
           x-bind:class="collapsed ? 'w-[76px]' : 'w-64'" aria-label="{{ __('nav.main') }}">
        <div class="flex items-center justify-between gap-2 px-4 pt-5 pb-4">
            <a href="{{ route('app') }}" class="flex min-w-0 items-center" x-show="!collapsed" aria-label="{{ brand_name() }}">
                <x-brand />
            </a>
            <button type="button" x-on:click="collapsed = !collapsed" class="rounded-lg p-2 text-muted hover:bg-elevated hover:text-fg"
                    x-bind:aria-label="collapsed ? @js(__('nav.expand')) : @js(__('nav.collapse'))">
                <x-icon name="sidebar" />
            </button>
        </div>

        @if ($ws)
            {{-- Workspace selector --}}
            <div class="relative px-3 pb-3" x-data="{ open: false }" x-on:click.outside="open = false">
                <button type="button" x-on:click="open = !open" class="flex w-full items-center gap-2.5 rounded-lg border border-line bg-card px-3 py-2.5 text-left shadow-paper hover:border-line-strong"
                        aria-haspopup="listbox" x-bind:aria-expanded="open" data-testid="workspace-selector">
                    <span class="size-3 shrink-0 rounded-full" style="background: {{ $ws->color }}"></span>
                    <span class="min-w-0 flex-1" x-show="!collapsed">
                        <span class="block truncate text-sm font-semibold">{{ $ws->name }}</span>
                        <span class="block text-xs text-muted">{{ __('workspaces.types.'.$ws->type) }}</span>
                    </span>
                    <x-icon name="chevron-down" class="size-4 text-muted" x-show="!collapsed" />
                </button>
                <div x-show="open" x-cloak x-transition.origin.top.duration.150ms class="absolute z-40 mt-2 w-60 rounded-lg border border-line bg-card p-1 shadow-xl" role="listbox">
                    @foreach ($wsList as $item)
                        <a href="{{ route('workspace.dashboard', $item) }}" role="option" @if ($item->id === $ws->id) aria-selected="true" @endif
                           class="flex items-center gap-2 rounded-md px-3 py-2 text-sm hover:bg-surface {{ $item->id === $ws->id ? 'font-semibold' : '' }}">
                            <span class="size-2.5 rounded-full" style="background: {{ $item->color }}"></span>
                            <span class="flex-1 truncate">{{ $item->name }}</span>
                            @if ($item->id === $ws->id)<x-icon name="check" class="size-4 text-accent" />@endif
                        </a>
                    @endforeach
                    <a href="{{ route('workspaces.create') }}" class="mt-1 flex items-center gap-2 rounded-md border-t border-line px-3 py-2 text-sm text-mint hover:bg-surface">
                        <x-icon name="plus" class="size-4" /> {{ __('workspaces.create_new') }}
                    </a>
                </div>
            </div>
        @endif

        @if ($ws)
            <div class="px-3 pb-3">
                <button type="button" x-on:click="$dispatch('open-sheet', 'quick-add')" class="flex w-full items-center justify-center gap-2 rounded-lg bg-accent px-3 py-2.5 text-sm font-semibold text-accent-contrast shadow-[inset_0_-1px_0_rgb(0_0_0/0.18)] hover:-translate-y-px hover:brightness-[1.08]">
                    <x-icon name="plus" class="size-4" /> <span x-show="!collapsed">{{ __('nav.add') }}</span>
                </button>
            </div>
        @endif
        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3">
            @foreach ($nav as [$name, $icon, $label])
                <a href="{{ route($name, $ws) }}" @if ($isActive($name)) aria-current="page" @endif
                   class="relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ $isActive($name) ? 'bg-card font-semibold text-ink shadow-paper before:absolute before:inset-y-2 before:-left-3 before:w-[3px] before:rounded-r before:bg-accent' : 'font-medium text-muted hover:bg-elevated/70 hover:text-fg' }}"
                   x-bind:title="collapsed ? @js($label) : null">
                    <x-icon :name="$icon" class="{{ $isActive($name) ? 'text-accent' : '' }}" />
                    <span x-show="!collapsed">{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        <div class="border-t border-line p-3">
            @if ($pendingAllowances)
                <a href="{{ route('allowance-requests') }}" class="mb-1 flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-accent hover:bg-elevated" data-testid="allowance-badge-desktop">
                    <span class="relative"><x-icon name="wallet" /><span class="absolute -right-1.5 -top-1.5 flex size-4 items-center justify-center rounded-full bg-accent text-xs font-bold text-accent-contrast">{{ $pendingAllowances }}</span></span>
                    <span x-show="!collapsed">{{ trans_choice('allowance.pending_badge', $pendingAllowances, ['count' => $pendingAllowances]) }}</span>
                </a>
            @endif
            <a href="{{ route('guide') }}" class="mb-1 flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-muted hover:bg-elevated hover:text-fg" data-testid="nav-guide">
                <x-icon name="book" /> <span x-show="!collapsed">{{ __('guide.title') }}</span>
            </a>
            <a href="{{ route('help') }}" class="mb-1 flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-muted hover:bg-elevated hover:text-fg {{ $route === 'help' ? 'bg-elevated text-fg' : '' }}" data-testid="nav-help">
                <x-icon name="info" /> <span x-show="!collapsed">{{ __('nav.help') }}</span>
            </a>
            @if ($user?->isPlatformAdmin())
                <a href="{{ route('admin.dashboard') }}" class="mb-1 flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-muted hover:bg-elevated hover:text-fg">
                    <x-icon name="shield" /> <span x-show="!collapsed">{{ __('nav.admin') }}</span>
                </a>
            @endif
            <a href="{{ route('settings') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-elevated {{ $route === 'settings' ? 'bg-elevated' : '' }}">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-marker/35 font-display text-xs font-semibold text-ink">{{ $user?->initials() }}</span>
                <span class="min-w-0 flex-1" x-show="!collapsed">
                    <span class="block truncate text-sm font-medium">{{ $user?->name }}</span>
                    <span class="block text-xs text-muted">{{ __('nav.profile_settings') }}</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}" class="mt-1">
                @csrf
                <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-muted hover:bg-elevated hover:text-fg">
                    <x-icon name="logout" /> <span x-show="!collapsed">{{ __('auth.logout') }}</span>
                </button>
            </form>
        </div>
    </aside>

    {{-- overflow-x: clip keeps wide content (tables, charts) from widening the page on phones,
         which would make the fixed bottom bar look like it scrolls away. Sticky still works. --}}
    <div class="relative min-w-0 flex-1 overflow-x-clip">
        {{-- Mobile header (sticky): menu button, current workspace, profile --}}
        <header class="sticky top-0 z-30 flex items-center justify-between gap-2 border-b border-line bg-bg/90 px-3 py-2.5 backdrop-blur-md lg:hidden" data-testid="mobile-header">
            <button type="button" x-on:click="$dispatch('open-sheet', 'menu')" class="flex shrink-0 items-center gap-1.5 min-h-11 rounded-full border border-line bg-card px-3 text-sm font-semibold" aria-haspopup="dialog" data-testid="mobile-menu-button">
                <x-icon name="menu" class="size-5" /> <span>{{ __('nav.menu') }}</span>
            </button>
            @if ($ws)
                <button type="button" x-on:click="$dispatch('open-sheet', 'workspaces')" class="flex min-h-11 min-w-0 items-center gap-2 rounded-full border border-line bg-card px-3" data-testid="workspace-pill" aria-label="{{ __('workspaces.switch') }} — {{ $ws->name }}">
                    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $ws->color }}"></span>
                    <span class="truncate text-sm font-semibold">{{ $ws->name }}</span>
                    <x-icon name="chevron-down" class="size-4 shrink-0 text-muted" />
                </button>
            @else
                <span class="truncate font-semibold">{{ brand_name() }}</span>
            @endif
            @if ($pendingAllowances)
                <a href="{{ route('allowance-requests') }}" class="relative flex size-11 shrink-0 items-center justify-center rounded-full border border-line bg-card" aria-label="{{ trans_choice('allowance.pending_badge', $pendingAllowances, ['count' => $pendingAllowances]) }}" data-testid="allowance-badge">
                    <x-icon name="wallet" class="size-5" />
                    <span class="absolute -right-0.5 -top-0.5 flex size-4 items-center justify-center rounded-full bg-accent text-xs font-bold text-accent-contrast">{{ $pendingAllowances }}</span>
                </a>
            @endif
            <a href="{{ route('settings') }}" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-marker/35 font-display text-sm font-semibold text-ink" aria-label="{{ __('nav.profile_settings') }}">{{ $user?->initials() }}</a>
        </header>

        <main id="main" class="mx-auto w-full max-w-6xl px-4 pb-[calc(7rem+env(safe-area-inset-bottom))] pt-6 sm:px-6 lg:px-10 lg:pb-16 lg:pt-10">
            @include('components.layouts.partials.announcements')
            {{-- On every space's overview (household too): a dismissible card; dismissing hides it until a new proposal arrives. --}}
            @if ($pendingAllowances && ($ws?->type === 'personal' || request()->routeIs('workspace.dashboard')))
                <div x-data="{ key: 'allowanceCard:{{ $user->id }}:{{ $pendingAllowances }}', hidden: false }" x-init="hidden = localStorage.getItem(key) === '1'" x-show="! hidden"
                     class="mb-4 flex items-center gap-3 rounded-lg border border-accent/40 bg-accent/10 px-4 py-3 text-sm" data-testid="allowance-request-card">
                    <x-icon name="wallet" class="size-5 shrink-0 text-accent" />
                    <a href="{{ route('allowance-requests') }}" class="flex-1 hover:underline">{{ trans_choice('allowance.pending_card', $pendingAllowances, ['count' => $pendingAllowances]) }}</a>
                    <button type="button" x-on:click="localStorage.setItem(key, '1'); hidden = true" class="rounded-full p-1.5 text-muted hover:bg-elevated" aria-label="{{ __('common.close') }}"><x-icon name="x" class="size-4" /></button>
                </div>
            @endif
            @if (feature_enabled('pwa_prompt'))
                <div x-data="installPrompt" x-show="available" x-cloak class="mb-4 flex items-center gap-3 rounded-lg border border-line bg-card px-4 py-3 text-sm" data-testid="install-prompt">
                    <x-icon name="phone" class="size-5 shrink-0 text-mint" />
                    <span class="flex-1">{{ __('common.install_text', ['app' => brand_name()]) }}</span>
                    <x-button type="button" size="sm" x-on:click="install()">{{ __('common.install') }}</x-button>
                    <button type="button" x-on:click="dismiss()" class="rounded-full p-1.5 text-muted hover:bg-elevated" aria-label="{{ __('common.close') }}"><x-icon name="x" class="size-4" /></button>
                </div>
            @endif
            @if (isset($header))
                <div class="page-header mb-7 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">{{ $header }}</div>
                @php
                    $guideTopic = \App\Modules\Platform\Guide::forRoute($route);
                @endphp
                @if ($guideTopic)
                    <a href="{{ route('guide.show', $guideTopic) }}" class="-mt-4 mb-3 inline-flex min-h-11 items-center gap-1.5 text-xs text-muted hover:text-fg" data-testid="page-guide"><x-icon name="info" class="size-4" /> {{ __('guide.how') }}</a>
                @endif
            @endif
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Mobile bottom navigation --}}
@if ($ws)
    <nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-card/92 backdrop-blur-md lg:hidden safe-bottom" aria-label="{{ __('nav.main') }}">
        <div class="mx-auto grid max-w-md grid-cols-5 items-end px-2 pt-1.5 pb-1.5">
            @foreach ([['workspace.dashboard', 'home', __('nav.overview')], ['workspace.planning', 'calendar', __('nav.planning')]] as [$name, $icon, $label])
                <a href="{{ route($name, $ws) }}" @if ($isActive($name)) aria-current="page" @endif data-bottom-item="{{ $name }}" class="flex flex-col items-center gap-0.5 py-1 text-[11px] {{ $isActive($name) ? 'font-semibold text-accent' : 'text-muted' }}">
                    <x-icon :name="$icon" /> {{ $label }}
                </a>
            @endforeach
            <div class="flex justify-center">
                <button type="button" x-data x-on:click="$dispatch('open-sheet', 'quick-add')" class="-mt-6 flex size-14 items-center justify-center rounded-2xl bg-accent text-accent-contrast shadow-lg shadow-accent/25 ring-4 ring-bg transition active:scale-95" aria-label="{{ __('nav.add') }}" data-testid="quick-add-button">
                    <x-icon name="plus" class="size-7" />
                </button>
            </div>
            @foreach ([['workspace.transactions', 'list', __('nav.transactions')], $bottomLast] as [$name, $icon, $label])
                <a href="{{ route($name, $ws) }}" @if ($isActive($name)) aria-current="page" @endif data-bottom-item="{{ $name }}" class="flex flex-col items-center gap-0.5 py-1 text-[11px] {{ $isActive($name) ? 'font-semibold text-accent' : 'text-muted' }}">
                    <x-icon :name="$icon" /> {{ $label }}
                </a>
            @endforeach
        </div>
    </nav>

    <x-bottom-sheet name="quick-add" :title="__('nav.add')">
        @livewire('quick-add', ['workspace' => $ws], key('quick-add-'.$ws->public_id))
    </x-bottom-sheet>

    <x-bottom-sheet name="workspaces" :title="__('workspaces.switch')">
        <ul class="space-y-1" data-testid="workspace-sheet">
            @foreach ($wsList as $item)
                <li>
                    <a href="{{ route('workspace.dashboard', $item) }}" class="flex items-center gap-3 rounded-lg px-3 py-3 hover:bg-elevated {{ $item->id === $ws->id ? 'bg-elevated' : '' }}">
                        <span class="size-3 rounded-full" style="background: {{ $item->color }}"></span>
                        <span class="flex-1">
                            <span class="block font-medium">{{ $item->name }}</span>
                            <span class="block text-xs text-muted">{{ __('workspaces.types.'.$item->type) }}</span>
                        </span>
                        @if ($item->id === $ws->id)<x-icon name="check" class="ml-auto size-4 shrink-0 text-accent" data-testid="current-space-check" />@endif
                    </a>
                </li>
            @endforeach
        </ul>
        <x-button variant="secondary" :href="route('workspaces.create')" icon="plus" class="mt-4 w-full">{{ __('workspaces.create_new') }}</x-button>
    </x-bottom-sheet>
@endif

{{-- Full menu (mobile): every section in at most 2 taps --}}
<x-bottom-sheet name="menu" :title="__('nav.menu')">
    @include('components.layouts.partials.menu', ['ws' => $ws, 'wsList' => $wsList, 'user' => $user])
</x-bottom-sheet>

{{-- Edit forms fetched on demand ($dispatch('open-lazy', url)). --}}
<x-bottom-sheet name="lazy" :title="__('common.edit')">
    <div x-data="lazySheet">
        <p x-show="loading" class="py-8 text-center text-sm text-muted" role="status">{{ __('common.loading') }}</p>
        <p x-show="failed" x-cloak class="py-8 text-center text-sm text-danger" role="alert">{{ __('common.load_failed') }}</p>
        <div x-ref="body"></div>
    </div>
</x-bottom-sheet>

{{-- Offline mode: status (offline, entries waiting or to correct) and the waiting list. --}}
@if ($user && \App\Modules\Shared\Support\Installed::offlineSync())
    <div x-data x-show="$store.offline && $store.offline.visible" x-cloak
         class="pointer-events-none fixed inset-x-0 top-[calc(4.25rem+env(safe-area-inset-top))] z-40 flex justify-center px-4 lg:inset-x-auto lg:right-6 lg:top-4" data-testid="offline-status">
        <button type="button" x-on:click="$dispatch('open-sheet', 'offline-queue')"
                class="pointer-events-auto flex min-h-11 max-w-full items-center gap-2 rounded-full border px-4 text-sm font-medium shadow-lg"
                x-bind:class="$store.offline.attention ? 'border-danger/40 bg-elevated text-danger' : (! $store.offline.online ? 'border-warning/40 bg-elevated text-warning' : 'border-line bg-elevated text-fg')">
            <span class="size-2 shrink-0 rounded-full" x-bind:class="$store.offline.online ? 'bg-accent' : 'bg-warning'"></span>
            <span class="truncate" x-text="$store.offline.chip()"></span>
        </button>
    </div>
    <x-bottom-sheet name="offline-queue" :title="__('offline.queue_title')">
        <div x-data="offlineQueue" class="space-y-3">
            <p class="text-xs text-muted">{{ __('offline.queue_help') }}</p>
            @include('offline.partials.queue')
        </div>
    </x-bottom-sheet>
@endif

{{ $sheets ?? '' }}
@stack('sheets')

{{-- Toasts --}}
<div class="pointer-events-none fixed inset-x-0 bottom-[calc(6rem+env(safe-area-inset-bottom))] z-50 flex flex-col items-center gap-2 px-4 lg:bottom-6 lg:items-end lg:pr-6">
    <div x-data="notices" class="contents">
        <template x-for="item in items" :key="item.id">
            <div class="pointer-events-auto flex items-center gap-3 rounded-lg border border-line bg-card px-4 py-3 text-sm shadow-paper" role="status" aria-live="polite">
                <span class="size-2.5 shrink-0 rounded-full" x-bind:class="item.tone === 'error' ? 'bg-danger' : 'bg-accent'"></span>
                <span class="flex-1" x-text="item.message"></span>
            </div>
        </template>
    </div>
    @if (session('toast'))
        <x-toast :message="session('toast')" :undo-url="session('undo_url')" :undo-method="session('undo_method', 'POST')" />
    @endif
    @if (collect($errors->getBags())->contains(fn ($bag) => $bag->any()) && ! isset($suppressErrorToast))
        <x-toast :message="__('common.fix_errors')" tone="error" />
    @endif
</div>

@livewireScriptConfig
<x-confirm-dialog />
</body>
</html>
