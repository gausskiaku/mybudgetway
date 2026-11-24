<x-layouts.app :title="__('nav.'.$section)" :workspace="$workspace">
    <x-slot:header>
        <h1 class="text-2xl font-semibold">{{ __('nav.'.$section) }}</h1>
    </x-slot:header>
    <x-empty-state icon="clock" :title="__('common.coming_soon')" :text="__('common.coming_soon_text')" />
</x-layouts.app>
