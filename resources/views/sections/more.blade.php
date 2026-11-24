<x-layouts.app :title="__('nav.more')" :workspace="$workspace">
    <x-slot:header>
        <h1 class="text-2xl font-semibold">{{ __('nav.more') }}</h1>
    </x-slot:header>
    <ul class="divide-y divide-line overflow-hidden rounded-[16px] border border-line bg-card">
        @foreach ([
            ['workspace.transactions', 'list', __('nav.transactions')],
            ['workspace.reports', 'chart', __('nav.reports')],
            ['workspace.whatif', 'whatif', __('nav.whatif')],
            ['workspace.members', 'users', __('workspaces.members.title')],
            ['workspace.settings', 'settings', __('nav.workspace_settings')],
        ] as [$name, $icon, $label])
            <li>
                <a href="{{ route($name, $workspace) }}" class="flex items-center gap-3 px-4 py-4 hover:bg-elevated">
                    <x-icon :name="$icon" class="text-muted" /> <span class="flex-1 font-medium">{{ $label }}</span> <x-icon name="chevron-right" class="size-4 text-muted" />
                </a>
            </li>
        @endforeach
        <li>
            <a href="{{ route('settings') }}" class="flex items-center gap-3 px-4 py-4 hover:bg-elevated">
                <x-icon name="globe" class="text-muted" /> <span class="flex-1 font-medium">{{ __('nav.profile_settings') }}</span> <x-icon name="chevron-right" class="size-4 text-muted" />
            </a>
        </li>
        <li>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="flex w-full items-center gap-3 px-4 py-4 text-left hover:bg-elevated"><x-icon name="logout" class="text-muted" /> <span class="font-medium">{{ __('auth.logout') }}</span></button>
            </form>
        </li>
    </ul>
</x-layouts.app>
