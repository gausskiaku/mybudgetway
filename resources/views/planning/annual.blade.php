@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $monthKeys = [];
    for ($m = 1; $m <= 12; $m++) { $monthKeys[] = sprintf('%04d-%02d', $year, $m); }
    $rowsByMonth = collect($rows)->keyBy('month');
    // Months before the space starts are not shown; the grid opens on the current month.
    $hide = fn ($mk) => $mk < $startMonth ? 'hidden' : '';
    $currentYm = now()->format('Y-m');
@endphp
<x-layouts.app :title="__('nav.planning')" :workspace="$workspace">
    <x-slot:header>
        @include('planning.partials.header', ['view' => 'annual'])
    </x-slot:header>
    @include('planning.partials.readonly')
    @if ($canEdit)
        <div class="mb-4 flex flex-wrap gap-2">
            <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'add-line')" data-testid="add-line-button">{{ __('planning.add_line') }}</x-button>
            <x-button variant="secondary" icon="list" :href="route('workspace.planning.catalogue', $workspace)">{{ __('planning.add_lines_catalogue') }}</x-button>
        </div>
        @include('planning.partials.add-line', ['month' => now()->toImmutable()->max($workspace->startMonth())])
    @endif

    <p class="mb-4 text-sm text-muted">{{ __('planning.annual_hint') }}</p>

    <form method="POST" action="{{ route('workspace.planning.annual', $workspace) }}" x-data="{ dirty: 0 }" x-on:input="dirty++" x-bind:class="dirty > 0 ? 'pb-28 lg:pb-16' : ''">
        @csrf @method('PUT')
        <x-card padding="p-0">
            <div class="overflow-x-auto" x-data x-init="$nextTick(() => { const c = $el.querySelector('[data-current-month]'); if (c) { $el.scrollLeft = Math.max(0, c.offsetLeft - ($el.querySelector('thead th')?.offsetWidth ?? 0)); } })">
                <table class="w-full text-sm" style="min-width: {{ 300 + count(array_filter($monthKeys, fn ($mk) => $mk >= $startMonth)) * 96 }}px">
                    <thead class="sticky top-0 bg-card text-xs text-muted">
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 bg-card px-3 py-2 text-left">{{ __('planning.line') }}</th>
                            @foreach ($monthKeys as $mk)
                                <th scope="col" class="{{ $hide($mk) }} px-1 py-2 text-right capitalize {{ $mk === $currentYm ? 'text-accent' : '' }}" @if ($mk === $currentYm) data-current-month @endif>{{ \Carbon\CarbonImmutable::parse($mk.'-01')->locale(app()->getLocale())->translatedFormat('M') }}</th>
                            @endforeach
                            <th scope="col" class="px-3 py-2 text-right">{{ __('planning.year_total') }}</th>
                            <th scope="col" class="px-3 py-2 text-left">{{ __('planning.ytd_status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr><th colspan="15" scope="rowgroup" class="bg-surface px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">{{ __('planning.income') }}</th></tr>
                        @foreach ($sources as $source)
                            @php
                                $values = array_map(fn ($mk) => Format::number($income[$source->id][$mk] ?? '0.00'), $monthKeys);
                            @endphp
                            @include('planning.partials.annual-row', [
                                'type' => 'income_source', 'target' => $source->public_id, 'name' => $source->name,
                                'values' => $values, 'total' => null, 'status' => null,
                            ])
                        @endforeach

                        <tr><th colspan="15" scope="rowgroup" class="bg-surface px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">{{ __('planning.expenses') }}</th></tr>
                        @foreach ($categories as $category)
                            @php
                                $values = array_map(fn ($mk) => Format::number(($rowsByMonth[$mk] ?? null)?->categories[(string) $category->id]?->planned ?? '0.00'), $monthKeys);
                                $ct = $categoryTotals[(string) $category->id] ?? null;
                            @endphp
                            @include('planning.partials.annual-row', [
                                'type' => 'category', 'target' => $category->public_id, 'name' => $category->name,
                                'values' => $values, 'total' => $ct?->planned ?? '0.00', 'status' => $ct, 'category' => $category,
                            ])
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-line text-xs">
                        @foreach ([
                            ['plannedIncome', __('finance.planned_income'), 'plain'],
                            ['plannedExpenses', __('finance.planned_expenses'), 'plain'],
                            ['plannedSavings', __('finance.planned_savings'), 'plain'],
                            ['plannedResult', __('planning.planned_result'), 'signed'],
                            ['plannedClosing', __('finance.planned_balance'), 'signed'],
                            ['actualExpenses', __('finance.actual_expenses'), 'plain'],
                            ['projectedClosing', __('finance.projected_balance'), 'signed'],
                        ] as [$field, $label, $style])
                            <tr>
                                <th scope="row" class="sticky left-0 bg-card px-3 py-1.5 text-left font-medium">{{ $label }}</th>
                                @foreach ($monthKeys as $mk)
                                    @php($v = ($rowsByMonth[$mk] ?? null)?->{$field})
                                    <td class="{{ $hide($mk) }} amount px-1 py-1.5 text-right {{ $style === 'signed' && $v !== null && str_starts_with($v, '-') ? 'text-danger' : '' }}">
                                        {{ $v === null ? '—' : Format::number($v) }}
                                    </td>
                                @endforeach
                                <td class="amount px-3 py-1.5 text-right font-semibold">
                                    @if (in_array($field, ['plannedClosing', 'projectedClosing'], true))
                                        {{ Format::number($totals[$field]) }}
                                    @else
                                        {{ Format::number($totals[$field]) }}
                                    @endif
                                </td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tfoot>
                </table>
            </div>
        </x-card>

        @if ($canEdit)
            {{-- Appears only once something changed, and the form gets room so it hides no row. --}}
            <div class="sticky bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-20 mt-4 flex flex-wrap items-center justify-end gap-2 rounded-[12px] bg-surface/95 p-2 shadow-lg lg:bottom-4" x-show="dirty > 0" x-cloak data-testid="annual-save-bar">
                <span class="text-sm text-muted">{{ __('planning.unsaved') }}</span>
                <x-button icon="check">{{ __('planning.save_changes') }}</x-button>
            </div>
        @endif
    </form>

    @if ($canEdit && $year - 1 >= (int) substr($startMonth, 0, 4))
        <x-card class="mt-6" :title="__('planning.copy_year_title')" :subtitle="__('planning.copy_year_text', ['from' => $year - 1, 'to' => $year])">
            <form method="POST" action="{{ route('workspace.planning.copy-year', $workspace) }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <x-button variant="secondary" icon="copy">{{ __('planning.copy_year_action', ['from' => $year - 1]) }}</x-button>
            </form>
        </x-card>
    @endif
</x-layouts.app>
