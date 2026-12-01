@php $uid = $tx->public_id; @endphp
<form method="POST" action="{{ route('workspace.transactions.update', [$workspace, $tx]) }}" class="space-y-3">
    @csrf @method('PUT')
    <input type="hidden" name="_tx" value="{{ $uid }}">
    <x-select name="type" :id="'tx_type_'.$uid" :label="__('ledger.type')" :value="$tx->type" :options="['expense' => __('ledger.expense'), 'income' => __('ledger.income')]" />
    <x-input name="amount" :id="'tx_amount_'.$uid" inputmode="decimal" :label="__('finance.amount')" :value="\App\Modules\Shared\Support\Format::input($tx->amount)" :hint="__('ledger.amount_hint')" required />
    <x-select name="category" :id="'tx_cat_'.$uid" :label="__('ledger.category')" :value="$tx->category?->public_id" :placeholder="__('planning.uncategorized')" :options="$categories->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" />
    <div class="grid grid-cols-2 gap-3">
        @if ($workspace->type !== 'personal')
            <x-select name="member" :id="'tx_member_'.$uid" :label="__('ledger.member')" :value="$tx->member?->public_id ?? 'shared'" :options="['shared' => __('finance.shared')] + $members" />
        @endif
        @if ($workspace->type !== 'personal' && \App\Modules\Shared\Support\Installed::split())
            <x-select name="paid_by" :id="'tx_paid_'.$uid" :label="__('ledger.paid_by')" :value="$tx->payer?->public_id ?? 'joint'" :options="['joint' => __('ledger.joint_account')] + $members" />
        @endif
        <x-input name="occurred_on" :id="'tx_date_'.$uid" type="date" :label="__('ledger.date')" :value="$tx->occurred_on->toDateString()" required />
    </div>
    <x-input name="description" :id="'tx_desc_'.$uid" :label="__('ledger.description')" :value="$tx->description" maxlength="140" />
    <x-input name="merchant" :id="'tx_merchant_'.$uid" :label="__('ledger.merchant')" :value="$tx->merchant" maxlength="80" />
    <x-select name="payment_method" :id="'tx_pm_'.$uid" :label="__('ledger.payment_method')" :value="$tx->payment_method" placeholder="—" :options="collect(\App\Modules\Ledger\Models\Transaction::PAYMENT_METHODS)->mapWithKeys(fn ($p) => [$p => __('ledger.payment_methods.'.$p)])->all()" />
    <div class="space-y-1.5">
        <label for="tx_notes_{{ $uid }}" class="block text-sm font-medium">{{ __('ledger.notes') }}</label>
        <textarea id="tx_notes_{{ $uid }}" name="notes" rows="2" maxlength="1000" class="block w-full rounded-[12px] border border-line bg-surface px-3 py-2">{{ $tx->notes }}</textarea>
    </div>
    <p class="text-xs text-muted">{{ __('ledger.added_by', ['name' => $tx->creator?->name ?? '—']) }}</p>
    @error('closed_month')
        <div class="space-y-2 rounded-[12px] border border-warning/40 bg-warning/10 p-3 text-sm" role="alert" data-testid="closed-month-warning">
            <p class="text-warning">{{ $message }}</p>
            <div class="grid grid-cols-2 gap-2">
                <x-button type="submit" name="closed_month" value="reopen" variant="secondary" size="sm">{{ __('ledger.closed_reopen') }}</x-button>
                <x-button type="submit" name="closed_month" value="review" variant="ghost" size="sm">{{ __('ledger.closed_save_anyway') }}</x-button>
            </div>
        </div>
    @enderror
    <x-button class="w-full">{{ __('common.save') }}</x-button>
</form>
