{{-- Annual bills (sinking funds), from the engine: the monthly provision, the planned reserve and the actual reserve. --}}
@php
    use App\Modules\Shared\Support\Format;
    $monthNames = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Illuminate\Support\Str::ucfirst(\Carbon\CarbonImmutable::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F'))])->all();
@endphp
@if (! empty($sinkingFunds) || $canEdit)
    <x-card :title="__('planner.sinking_title')" :subtitle="__('planner.sinking_help')" class="mb-4" data-testid="sinking-funds">
        @if (empty($sinkingFunds))
            <p class="text-sm text-muted" data-testid="annual-bills-empty">{{ __('planner.sinking_empty') }}</p>
        @else
            <ul class="divide-y divide-line text-sm">
                @foreach ($sinkingFunds as $f)
                    <li class="py-2.5" data-testid="annual-bill">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <span class="font-medium {{ $f['alert'] ? 'text-warning' : '' }}">{{ $f['category']->name }}</span>
                            <span class="amount">{{ Format::money($f['annual'], $cur) }} · <span class="capitalize">{{ Format::month($f['due'].'-01') }}</span></span>
                        </div>
                        <div class="mt-1 grid grid-cols-3 gap-2 text-xs text-muted">
                            <span>{{ __('planner.sinking_monthly') }}<br><span class="amount text-fg">{{ Format::money($f['monthly'], $cur) }}</span></span>
                            <span>{{ __('planner.sinking_planned_reserve') }}<br><span class="amount text-fg">{{ Format::money($f['reserve'], $cur) }}</span></span>
                            <span data-testid="actual-reserve">{{ __('planner.sinking_actual_reserve') }}<br>@if ($f['actual_reserve'] === null)<span class="text-fg" title="{{ __('planner.sinking_actual_future') }}">—</span>@else<span class="amount {{ str_starts_with($f['actual_reserve'], '-') ? 'text-danger' : 'text-fg' }}">{{ Format::money($f['actual_reserve'], $cur) }}</span>@endif</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-muted">{{ __('planner.sinking_reserve_help') }}</p>
        @endif
        @if ($canEdit)
            <x-button type="button" variant="secondary" size="sm" icon="plus" class="mt-3" x-data x-on:click="$dispatch('open-sheet', 'annual-bill')" data-testid="add-annual-bill">{{ __('planner.add_annual_bill') }}</x-button>
        @endif
    </x-card>
    @if ($canEdit)
        <x-bottom-sheet name="annual-bill" :title="__('planner.add_annual_bill')">
            <form method="POST" action="{{ route('workspace.planning.lines.store', $workspace) }}" class="space-y-4" data-testid="annual-bill-form">
                @csrf
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="type" value="expense">
                <input type="hidden" name="scope" value="recurring">
                <input type="hidden" name="frequency" value="annual">
                <x-input name="name" id="ab_name" :label="__('planning.line_name')" :placeholder="__('planner.annual_bill_placeholder')" maxlength="60" required />
                <x-input name="amount" id="ab_amount" inputmode="decimal" :label="__('planner.annual_bill_amount', ['currency' => $cur])" required />
                <x-select name="due_month" id="ab_due" :label="__('catalogue.due_month')" :value="(int) $month->addMonths(11)->month" :options="$monthNames" />
                <p class="text-xs text-muted">{{ __('planning.sinking_explained') }}</p>
                <x-button class="w-full" icon="plus">{{ __('planner.add_annual_bill') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
@endif
