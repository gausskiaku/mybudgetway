<form wire:submit="save" class="space-y-4" novalidate>
    {{-- Type --}}
    <div class="grid grid-cols-2 gap-1 rounded-[12px] bg-elevated p-1 text-sm" role="group" aria-label="{{ __('ledger.type') }}">
        <button type="button" wire:click="setType('expense')" class="rounded-[10px] py-2 font-medium {{ $type === 'expense' ? 'bg-card text-fg' : 'text-muted' }}" @if ($type === 'expense') aria-pressed="true" @endif>
            {{ __('ledger.expense') }}
        </button>
        <button type="button" wire:click="setType('income')" class="rounded-[10px] py-2 font-medium {{ $type === 'income' ? 'bg-card text-accent' : 'text-muted' }}" @if ($type === 'income') aria-pressed="true" @endif>
            {{ __('ledger.income') }}
        </button>
    </div>

    {{-- Amount first --}}
    <div>
        <label for="qa_amount" class="sr-only">{{ __('finance.amount') }}</label>
        <div class="flex items-baseline gap-2 border-b-2 border-line focus-within:border-accent">
            <span class="text-2xl text-muted">{{ $workspace->currency === 'EUR' ? '€' : ($workspace->currency === 'GBP' ? '£' : '$') }}</span>
            <input id="qa_amount" wire:model.live.debounce.250ms="amount" inputmode="decimal" autocomplete="off" autofocus
                   placeholder="0,00" class="amount w-full bg-transparent py-2 text-4xl font-semibold focus:outline-none"
                   aria-describedby="qa_amount_help" @error('amount') aria-invalid="true" @enderror>
        </div>
        <p id="qa_amount_help" class="mt-1 text-xs text-muted">
            @if ($this->preview) = <span class="amount font-semibold text-fg">{{ \App\Modules\Shared\Support\Format::money($this->preview, $workspace->currency) }}</span> · @endif
            {{ __('ledger.amount_hint') }}
        </p>
        @error('amount')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </div>

    {{-- Category chips, recent first --}}
    <fieldset>
        <legend class="mb-2 text-sm font-medium">{{ __('ledger.category') }}</legend>
        @if ($categories->isEmpty())
            <p class="text-sm text-muted">{{ __('ledger.no_category_kind') }}</p>
        @else
            <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                @foreach ($categories as $c)
                    <label class="cursor-pointer" wire:key="cat-{{ $c->public_id }}">
                        <input type="radio" wire:model="category" value="{{ $c->public_id }}" class="peer sr-only">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-line px-3 py-1.5 text-sm peer-checked:border-accent peer-checked:bg-accent/15 peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                            <x-icon :name="$c->icon" class="size-4" /> {{ $c->name }}
                        </span>
                    </label>
                @endforeach
            </div>
        @endif
        @error('category')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </fieldset>

    <div class="grid grid-cols-2 gap-3">
        <div class="space-y-1.5">
            <label for="qa_member" class="block text-sm font-medium">{{ __('ledger.member') }}</label>
            <select id="qa_member" wire:model="member" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                <option value="shared">{{ __('finance.shared') }}</option>
                @foreach ($members as $m)
                    <option value="{{ $m->public_id }}">{{ $m->id === auth()->id() ? __('ledger.me', ['name' => $m->name]) : $m->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="space-y-1.5">
            <label for="qa_date" class="block text-sm font-medium">{{ __('ledger.date') }}</label>
            <input id="qa_date" type="date" wire:model="occurred_on" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
            @error('occurred_on')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>

    <details class="rounded-[12px] bg-surface p-3" @if ($errors->hasAny(['merchant', 'description', 'notes', 'payment_method'])) open @endif>
        <summary class="cursor-pointer text-sm font-medium">{{ __('common.more') }}</summary>
        <div class="mt-3 space-y-3">
            <div class="space-y-1.5">
                <label for="qa_merchant" class="block text-sm font-medium">{{ __('ledger.merchant') }}</label>
                <input id="qa_merchant" wire:model.live.debounce.400ms="merchant" maxlength="80" autocomplete="off" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
                @if ($suggestedName)<p class="text-xs text-mint">{{ __('ledger.suggested', ['category' => $suggestedName]) }}</p>@endif
            </div>
            <div class="space-y-1.5">
                <label for="qa_description" class="block text-sm font-medium">{{ __('ledger.description') }}</label>
                <input id="qa_description" wire:model="description" maxlength="140" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
            </div>
            <div class="space-y-1.5">
                <label for="qa_payment" class="block text-sm font-medium">{{ __('ledger.payment_method') }}</label>
                <select id="qa_payment" wire:model="payment_method" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
                    <option value="">—</option>
                    @foreach (\App\Modules\Ledger\Models\Transaction::PAYMENT_METHODS as $pm)
                        <option value="{{ $pm }}">{{ __('ledger.payment_methods.'.$pm) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1.5">
                <label for="qa_notes" class="block text-sm font-medium">{{ __('ledger.notes') }}</label>
                <textarea id="qa_notes" wire:model="notes" rows="2" maxlength="1000" class="block w-full rounded-[12px] border border-line bg-card px-3 py-2"></textarea>
            </div>
        </div>
    </details>

    <x-button class="w-full" size="lg" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="save">{{ __('ledger.save') }}</span>
        <span wire:loading wire:target="save">{{ __('ledger.saving') }}</span>
    </x-button>
</form>
