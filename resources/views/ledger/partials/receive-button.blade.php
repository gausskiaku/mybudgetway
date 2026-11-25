{{-- "Received" on an expected income line: one tap confirms the planned amount,
     or open the sheet to record what really arrived (Scenario F). --}}
@can('createTransaction', $workspace)
    <span class="inline-flex items-center gap-1" x-data>
        <form method="POST" action="{{ route('workspace.income.receive', [$workspace, $entry]) }}">
            @csrf
            <button class="rounded-full bg-accent/15 px-2 py-0.5 font-semibold text-accent hover:bg-accent/25">{{ __('ledger.mark_received') }}</button>
        </form>
        <button type="button" class="rounded-full px-1.5 py-0.5 text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('ledger.received_other_amount') }}"
                x-on:click="$dispatch('open-sheet', 'receive-{{ $entry->public_id }}')"><x-icon name="edit" class="size-3.5" /></button>
    </span>
    @push('sheets')
        <x-bottom-sheet :name="'receive-'.$entry->public_id" :title="__('ledger.record_income')">
            <form method="POST" action="{{ route('workspace.income.receive', [$workspace, $entry]) }}" class="space-y-3">
                @csrf
                <p class="text-sm text-muted">{{ __('ledger.planned_was', ['amount' => \App\Modules\Shared\Support\Format::money($entry->amount, $workspace->currency)]) }}</p>
                <x-input name="amount" :id="'rcv_amount_'.$entry->public_id" inputmode="decimal" :label="__('ledger.amount_received')" :value="\App\Modules\Shared\Support\Format::input($entry->amount)" required />
                <x-input name="occurred_on" :id="'rcv_date_'.$entry->public_id" type="date" :label="__('ledger.date')" :value="now()->toDateString()" />
                <x-button class="w-full">{{ __('ledger.mark_received') }}</x-button>
            </form>
            @can('editPlan', $workspace)
                <form method="POST" action="{{ route('workspace.income.cancel', [$workspace, $entry]) }}" class="mt-3">
                    @csrf
                    <x-button variant="ghost" class="w-full">{{ __('ledger.not_coming') }}</x-button>
                </form>
            @endcan
        </x-bottom-sheet>
    @endpush
@endcan
