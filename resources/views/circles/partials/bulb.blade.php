{{-- Light bulb: how the app handles a savings circle, in plain words with an example. --}}
<button type="button" x-data x-on:click="$dispatch('open-sheet', 'circle-help')" class="inline-flex min-h-11 items-center gap-2 rounded-[12px] border border-warning/40 bg-warning/10 px-3 text-sm font-medium" data-testid="circle-bulb">
    <x-icon name="bulb" class="size-5 text-warning" /> {{ __('circles.bulb.button') }}
</button>
@push('sheets')
    <x-bottom-sheet name="circle-help" :title="__('circles.bulb.title')">
        <div class="space-y-4 text-sm">
            <p>{{ __('circles.bulb.intro') }}</p>
            <ol class="space-y-3">
                @foreach (['before', 'turn', 'after', 'end'] as $i => $step)
                    <li class="flex gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-accent/15 text-xs font-semibold text-accent">{{ $i + 1 }}</span><span><strong class="block">{{ __('circles.bulb.'.$step.'_title') }}</strong><span class="text-muted">{{ __('circles.bulb.'.$step) }}</span></span></li>
                @endforeach
            </ol>
            <div class="rounded-[12px] bg-elevated p-3">
                <p class="font-semibold">{{ __('circles.bulb.where_title') }}</p>
                <ul class="mt-2 list-disc space-y-1.5 pl-5 text-muted">
                    @foreach (['where_income', 'where_balance', 'where_assign', 'where_wealth', 'where_rate', 'where_trouble'] as $k)<li>{{ __('circles.bulb.'.$k) }}</li>@endforeach
                </ul>
            </div>
            <p class="text-xs text-muted">{{ __('circles.bulb.note') }}</p>
        </div>
    </x-bottom-sheet>
@endpush
