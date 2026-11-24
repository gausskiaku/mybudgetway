<x-layouts.app :title="$scenario->name" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.whatif', $workspace)" icon="chevron-left" :aria-label="__('nav.whatif')" />
            <div>
                <h1 class="text-2xl font-semibold">{{ $scenario->name }}</h1>
                <p class="text-sm text-muted">{{ __('scenarios.simulation_badge') }}</p>
            </div>
        </div>
        @can('editPlan', $workspace)
            <x-button :href="route('workspace.whatif.preview', [$workspace, $scenario])" icon="check">{{ __('scenarios.apply_to_plan') }}</x-button>
        @endcan
    </x-slot:header>

    @livewire('scenario-builder', ['workspace' => $workspace, 'scenario' => $scenario, 'template' => $template])
</x-layouts.app>
