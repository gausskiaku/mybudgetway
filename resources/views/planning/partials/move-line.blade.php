{{-- Opened by a tap on a line's handle: sort and nest without dragging. --}}
<x-bottom-sheet name="move-line" :title="__('planning.move_title')">
    <div x-data="moveLine" class="space-y-4" data-testid="move-line">
        <p class="font-semibold" x-text="line.name"></p>
        <div class="grid grid-cols-2 gap-2">
            <x-button type="button" variant="secondary" icon="up" x-on:click="step(-1)">{{ __('planning.move_up') }}</x-button>
            <x-button type="button" variant="secondary" icon="down" x-on:click="step(1)">{{ __('planning.move_down') }}</x-button>
        </div>
        <form method="POST" x-bind:action="line.url" class="space-y-3">
            @csrf
            <label class="block space-y-1.5 text-sm">
                <span class="block font-medium">{{ __('planning.move_under') }}</span>
                <select name="parent" x-ref="parent" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                    <option value="">{{ __('planning.move_main') }}</option>
                    @foreach ($parents as $p)<option value="{{ $p->public_id }}">{{ $p->name }}</option>@endforeach
                </select>
            </label>
            <p class="text-xs text-muted">{{ __('planning.move_help') }}</p>
            <x-button class="w-full">{{ __('common.save') }}</x-button>
        </form>
    </div>
</x-bottom-sheet>
