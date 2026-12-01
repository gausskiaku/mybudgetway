{{-- "To confirm": fixed expenses and savings circle turns whose date has come. One tap each. --}}
@php
    use App\Modules\Shared\Support\Format;
    $dueEntries = app(\App\Modules\Ledger\Services\DueService::class)->list($workspace);
    $dueTurns = feature_enabled('circles') ? app(\App\Modules\Circles\Services\CircleService::class)->due($workspace) : collect();
@endphp
@can('createTransaction', $workspace)
    @if ($dueEntries->isNotEmpty() || $dueTurns->isNotEmpty())
        <x-card :title="__('recurring.due.title')" :subtitle="__('recurring.due.subtitle')" class="mb-6 border-accent/40" data-testid="due-card">
            <ul class="divide-y divide-line">
                @foreach ($dueEntries as $entry)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 text-sm" data-testid="due-entry">
                        <x-category-dot :category="$entry->category" size="size-8" />
                        <span class="min-w-0 flex-1">
                            <span class="block break-words font-medium">{{ $entry->recurringRule?->targetName() }}</span>
                            <span class="amount block text-xs text-muted">{{ Format::date($entry->expected_date) }} · {{ Format::money($entry->amount, $workspace->currency) }}</span>
                        </span>
                        <span class="flex items-center gap-1">
                            <form method="POST" action="{{ route('workspace.due.skip', [$workspace, $entry]) }}">@csrf
                                <button class="min-h-11 rounded-[12px] px-3 text-muted hover:bg-elevated">{{ __('recurring.due.skip') }}</button>
                            </form>
                            <button type="button" x-data x-on:click="$dispatch('open-sheet', 'due-{{ $entry->public_id }}')" class="flex size-11 items-center justify-center rounded-[12px] text-muted hover:bg-elevated" aria-label="{{ __('recurring.due.other_amount') }} — {{ $entry->recurringRule?->targetName() }}"><x-icon name="edit" class="size-4" /></button>
                            <form method="POST" action="{{ route('workspace.due.confirm', [$workspace, $entry]) }}">@csrf
                                <button class="min-h-11 rounded-[12px] bg-accent px-4 font-semibold text-accent-contrast">{{ __('recurring.due.paid') }}</button>
                            </form>
                        </span>
                    </li>
                    @push('sheets')
                        <x-bottom-sheet :name="'due-'.$entry->public_id" :title="__('recurring.due.other_amount')">
                            <form method="POST" action="{{ route('workspace.due.confirm', [$workspace, $entry]) }}" class="space-y-3">
                                @csrf
                                <p class="text-sm text-muted">{{ $entry->recurringRule?->targetName() }}</p>
                                <x-input name="amount" :id="'due_amount_'.$entry->public_id" inputmode="decimal" :label="__('finance.amount')" :value="Format::input($entry->amount)" required />
                                <x-button class="w-full">{{ __('recurring.due.paid') }}</x-button>
                            </form>
                        </x-bottom-sheet>
                    @endpush
                @endforeach
                @foreach ($dueTurns as $t)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 text-sm" data-testid="due-turn">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-[12px] bg-mint/15 text-mint"><x-icon name="users" class="size-4" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block break-words font-medium">{{ $t['circle']->name }} · {{ __('circles.types.'.$t['type']) }}</span>
                            <span class="amount block text-xs text-muted">{{ Format::date($t['date']) }} · {{ Format::money($t['amount'], $workspace->currency) }}</span>
                        </span>
                        <form method="POST" action="{{ route('workspace.circles.confirm', [$workspace, $t['circle'], $t['round'], $t['type']]) }}">@csrf
                            <button class="min-h-11 rounded-[12px] bg-accent px-4 font-semibold text-accent-contrast">{{ __('circles.actions.'.$t['type']) }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            @if ($dueEntries->count() > 1)
                <form method="POST" action="{{ route('workspace.due.confirm-all', $workspace) }}" class="mt-3" data-confirm="{{ trans_choice('recurring.due.all_confirm', $dueEntries->count(), ['count' => $dueEntries->count()]) }}" data-confirm-tone="neutral">@csrf
                    <x-button variant="secondary" class="w-full">{{ __('recurring.due.all') }}</x-button>
                </form>
            @endif
        </x-card>
    @endif
@endcan
