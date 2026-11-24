<x-layouts.guest :title="__('common.offline_title')">
    <x-empty-state icon="globe" :title="__('common.offline_title')" :text="__('common.offline_text')">
        <x-button :href="route('home')" variant="secondary">{{ __('common.retry') }}</x-button>
    </x-empty-state>
</x-layouts.guest>
