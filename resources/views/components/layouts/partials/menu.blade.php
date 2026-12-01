{{-- Full menu: sections, spaces, account. Used by the mobile menu sheet and the "Menu" page. --}}
<div class="space-y-5" data-testid="mobile-menu">
    @if ($ws)
        <section>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('nav.sections') }}</h3>
            <ul class="grid grid-cols-2 gap-2">
                @foreach ([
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
                    ['workspace.income', 'income', __('planning.manage_income')],
                    ['workspace.recurring', 'repeat', __('recurring.title')],
                    feature_enabled('allowance') && $ws->type !== 'personal' ? ['workspace.allowances', 'wallet', __('allowance.title')] : null,
                    feature_enabled('import') ? ['workspace.import', 'upload', __('import.title')] : null,
                    ['workspace.members', 'users', __('workspaces.members.title')],
                    ['workspace.settings', 'settings', __('nav.workspace_settings')],
                ] as $item)
                    @continue($item === null)
                    @php([$name, $icon, $label] = $item)
                    <li>
                        <a href="{{ route($name, $ws) }}" data-menu-item="{{ $name }}" class="flex items-center gap-2.5 rounded-[12px] bg-card px-3 py-3 text-sm font-medium hover:bg-elevated">
                            <x-icon :name="$icon" class="size-5 shrink-0 text-accent" /> <span class="min-w-0 break-words leading-tight">{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        <section>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('workspaces.switch') }}</h3>
            <ul class="space-y-1">
                @foreach ($wsList as $item)
                    <li>
                        <a href="{{ route('workspace.dashboard', $item) }}" data-menu-item="workspace" class="flex items-center gap-3 rounded-[12px] px-3 py-2.5 hover:bg-elevated {{ $item->id === $ws->id ? 'bg-card' : '' }}">
                            <span class="size-3 shrink-0 rounded-full" style="background: {{ $item->color }}"></span>
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $item->name }}</span>
                            @if ($item->id === $ws->id)<x-icon name="check" class="size-4 text-accent" />@endif
                        </a>
                    </li>
                @endforeach
                <li>
                    <a href="{{ route('workspaces.create') }}" data-menu-item="workspaces.create" class="flex items-center gap-3 rounded-[12px] px-3 py-2.5 text-sm text-mint hover:bg-elevated">
                        <x-icon name="plus" class="size-4" /> {{ __('workspaces.create_new') }}
                    </a>
                </li>
            </ul>
        </section>
    @endif

    <section>
        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('nav.account') }}</h3>
        <div class="space-y-2">
            <a href="{{ route('settings') }}" data-menu-item="settings" class="flex items-center gap-3 rounded-[12px] bg-card px-3 py-3 hover:bg-elevated">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-accent/20 text-xs font-bold text-accent">{{ $user?->initials() }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{ $user?->name }}</span>
                    <span class="block text-xs text-muted">{{ __('nav.profile_settings') }}</span>
                </span>
                <x-icon name="chevron-right" class="size-4 text-muted" />
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1 rounded-[12px] bg-card px-2 py-1.5" data-menu-item="language">
                    <x-locale-switch />
                </div>
                <form method="POST" action="{{ route('settings.theme') }}" data-menu-item="theme">
                    @csrf
                    <button class="flex items-center gap-2 rounded-[12px] bg-card px-3 py-2 text-sm hover:bg-elevated">
                        <x-icon :name="$user?->theme === 'light' ? 'moon' : 'sun'" class="size-4" />
                        {{ $user?->theme === 'light' ? __('settings.themes.dark') : __('settings.themes.light') }}
                    </button>
                </form>
            </div>

            <a href="{{ route('guide') }}" data-menu-item="guide" class="flex min-h-11 items-center gap-3 rounded-[12px] px-3 py-2.5 text-sm hover:bg-elevated"><x-icon name="book" class="size-4 text-mint" /> {{ __('guide.title') }}</a>
            <a href="{{ route('help') }}" data-menu-item="help" class="flex items-center gap-3 rounded-[12px] px-3 py-2.5 text-sm hover:bg-elevated"><x-icon name="info" class="size-4 text-mint" /> {{ __('nav.help') }}</a>

            @if ($user?->isPlatformAdmin())
                <a href="{{ route('admin.dashboard') }}" data-menu-item="admin" class="flex items-center gap-3 rounded-[12px] px-3 py-2.5 text-sm hover:bg-elevated"><x-icon name="shield" class="size-4 text-warning" /> {{ __('nav.admin') }}</a>
            @endif

            <form method="POST" action="{{ route('logout') }}" data-menu-item="logout">
                @csrf
                <button class="flex w-full items-center gap-3 rounded-[12px] px-3 py-2.5 text-sm text-danger hover:bg-elevated"><x-icon name="logout" class="size-4" /> {{ __('auth.logout') }}</button>
            </form>
        </div>
    </section>
</div>
