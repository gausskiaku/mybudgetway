@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $monthKeys = [];
    for ($m = 1; $m <= 12; $m++) { $monthKeys[] = sprintf('%04d-%02d', $year, $m); }
    $rowsByMonth = collect($rows)->keyBy('month');
@endphp
<x-layouts.app :title="__('nav.planning')" :workspace="$workspace">
    <x-slot:header>
        @include('planning.partials.header', ['view' => 'annual'])
    </x-slot:header>

    <p class="mb-4 text-sm text-muted">{{ __('planning.annual_hint') }}</p>

    <form method="POST" action="{{ route('workspace.planning.annual', $workspace) }}" x-data="{ dirty: 0 }" x-on:input="dirty++">
        @csrf @method('PUT')
        <x-card padding="p-0">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1100px] text-sm">
                    <thead class="sticky top-0 bg-card text-xs text-muted">
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 bg-card px-3 py-2 text-left">{{ __('planning.line') }}</th>
                            @foreach ($monthKeys as $mk)
                                <th scope="col" class="px-1 py-2 text-right capitalize">{{ \Carbon\CarbonImmutable::parse($mk.'-01')->locale(app()->getLocale())->translatedFormat('M') }}</th>
                            @endforeach
                            <th scope="col" class="px-3 py-2 text-right">{{ __('planning.year_total') }}</th>
                            <th scope="col" class="px-3 py-2 text-left">{{ __('planning.ytd_status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr><th colspan="15" scope="rowgroup" class="bg-surface px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">{{ __('planning.income') }}</th></tr>
                        @foreach ($sources as $source)
                            @php
                                $values = array_map(fn ($mk) => $income[$source->id][$mk] ?? '0.00', $monthKeys);
                            @endphp
                            @include('planning.partials.annual-row', [
                                'type' => 'income_source', 'target' => $source->public_id, 'name' => $source->name,
                                'values' => $values, 'total' => null, 'status' => null,
                            ])
                        @endforeach

                        <tr><th colspan="15" scope="rowgroup" class="bg-surface px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">{{ __('planning.expenses') }}</th></tr>
                        @foreach ($categories as $category)
                            @php
                                $values = array_map(fn ($mk) => ($rowsByMonth[$mk] ?? null)?->categories[(string) $category->id]?->planned ?? '0.00', $monthKeys);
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
                                    <td class="amount px-1 py-1.5 text-right {{ $style === 'signed' && $v !== null && str_starts_with($v, '-') ? 'text-danger' : '' }}">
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
            <div class="sticky bottom-24 z-20 mt-4 flex flex-wrap items-center justify-end gap-2 lg:bottom-4">
                <span class="text-sm text-muted" x-show="dirty > 0" x-cloak>{{ __('planning.unsaved') }}</span>
                <x-button icon="check">{{ __('planning.save_changes') }}</x-button>
            </div>
        @endif
    </form>

    @if ($canEdit)
        <x-card class="mt-6" :title="__('planning.copy_year_title')" :subtitle="__('planning.copy_year_text', ['from' => $year - 1, 'to' => $year])">
            <form method="POST" action="{{ route('workspace.planning.copy-year', $workspace) }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <x-button variant="secondary" icon="copy">{{ __('planning.copy_year_action', ['from' => $year - 1]) }}</x-button>
            </form>
        </x-card>
    @endif
</x-layouts.app>
