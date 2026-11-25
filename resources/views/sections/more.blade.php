<x-layouts.app :title="__('nav.menu')" :workspace="$workspace">
    <x-slot:header>
        <h1 class="text-2xl font-semibold">{{ __('nav.menu') }}</h1>
    </x-slot:header>
    <div class="max-w-xl">
        @include('components.layouts.partials.menu', [
            'ws' => $workspace,
            'wsList' => \App\Modules\Workspaces\Models\Workspace::query()->forUser(auth()->user())->orderBy('name')->get(['id', 'public_id', 'name', 'type', 'color']),
            'user' => auth()->user(),
        ])
    </div>
</x-layouts.app>
