<form x-data="quickAddForm" x-on:submit.prevent="submit()" class="space-y-4" novalidate data-testid="quick-add-form"
      data-type="{{ $type }}" data-ws="{{ $workspace->public_id }}" data-currency="{{ $workspace->currency }}">
    {{-- The typed values travel with Save (never lost to a pending live update). --}}
    {{-- Type --}}
    <div class="grid {{ $goals->isNotEmpty() ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 rounded-[12px] bg-elevated p-1 text-sm" role="group" aria-label="{{ __('ledger.type') }}">
        <button type="button" wire:click="setType('expense')" class="min-h-11 rounded-[10px] py-2 font-medium {{ $type === 'expense' ? 'bg-card text-fg' : 'text-muted' }}" @if ($type === 'expense') aria-pressed="true" @endif>
            {{ __('ledger.expense') }}
        </button>
        <button type="button" wire:click="setType('income')" class="min-h-11 rounded-[10px] py-2 font-medium {{ $type === 'income' ? 'bg-card text-accent' : 'text-muted' }}" @if ($type === 'income') aria-pressed="true" @endif>
            {{ __('ledger.income') }}
        </button>
        @if ($goals->isNotEmpty())
            <button type="button" wire:click="setType('savings')" class="min-h-11 rounded-[10px] py-2 font-medium {{ $type === 'savings' ? 'bg-card text-mint' : 'text-muted' }}" @if ($type === 'savings') aria-pressed="true" @endif data-testid="qa-savings">
                {{ __('ledger.put_aside') }}
            </button>
        @endif
    </div>
    @if ($type === 'savings')
        <p class="text-xs text-muted">{{ __('planning.savings_explained') }}</p>
        <div class="space-y-1.5">
            <label for="qa_goal" class="block text-sm font-medium">{{ __('ledger.save_part_goal') }}</label>
            <select id="qa_goal" wire:model="goal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                <option value="">—</option>
                @foreach ($goals as $g)<option value="{{ $g->public_id }}">{{ $g->name }}</option>@endforeach
            </select>
            @error('goal')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </div>
    @endif

    {{-- Amount first --}}
    <div x-data="amountField('')">
        <label for="qa_amount" class="sr-only">{{ __('finance.amount') }}</label>
        <div class="flex items-baseline gap-2 border-b-2 border-line focus-within:border-accent">
            <span class="text-2xl text-muted">{{ $workspace->currency }}</span>
            <input id="qa_amount" wire:model="amount" x-on:input="raw = $event.target.value" inputmode="decimal" autocomplete="off" autofocus
                   placeholder="0,00" class="amount w-full bg-transparent py-2 text-4xl font-semibold focus:outline-none"
                   aria-describedby="qa_amount_help" @error('amount') aria-invalid="true" @enderror>
        </div>
        <p id="qa_amount_help" class="mt-1 text-xs text-muted">
            {{-- Live preview, computed in the browser as you type; hidden (error state) when the input is invalid. --}}
            <span x-show="preview && ! invalid" x-cloak data-testid="qa-preview">= <span class="amount font-semibold text-fg" x-text="preview.replace('.', @js(app()->getLocale() === 'fr' ? ',' : '.'))"></span> · </span>
            <span x-show="invalid" x-cloak class="text-danger" data-testid="qa-invalid">{{ __('ledger.errors.amount_format') }} · </span>
            {{ __('ledger.amount_hint') }}
        </p>
        @error('amount')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </div>

    {{-- Category chips, recent first --}}
    @if ($type === 'income' && $goals->isNotEmpty())
        <details class="rounded-[12px] border border-line px-3 py-2 text-sm" data-testid="qa-save-part">
            <summary class="cursor-pointer text-mint">{{ __('ledger.save_part') }}</summary>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <input wire:model="savePart" inputmode="decimal" placeholder="0" aria-label="{{ __('ledger.save_part') }}" class="amount h-11 rounded-[12px] border border-line bg-surface px-3">
                <select wire:model="saveGoal" aria-label="{{ __('ledger.save_part_goal') }}" class="h-11 rounded-[12px] border border-line bg-surface px-2">
                    <option value="">—</option>
                    @foreach ($goals as $g)<option value="{{ $g->public_id }}">{{ $g->name }}</option>@endforeach
                </select>
            </div>
        </details>
    @endif
    <fieldset @if ($type === 'savings') hidden @endif>
        <legend class="mb-2 text-sm font-medium">{{ __('ledger.category') }}</legend>
        @if ($categories->isEmpty())
            <p class="text-sm text-muted">{{ __('ledger.no_category_kind') }}</p>
        @else
            {{-- Recent ones first, the rest one tap (or a few letters) away. No scroll area
                 inside the sheet: a finger anywhere scrolls the whole form. --}}
            <div x-data="categoryChips" class="space-y-2" data-testid="qa-categories">
            @if ($categories->count() > 8)
                <label class="relative block">
                    <span class="sr-only">{{ __('planning.search_lines') }}</span>
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                    <input type="search" x-model="q" x-on:keydown.enter.prevent placeholder="{{ __('planning.search_lines') }}" autocomplete="off" class="block h-11 w-full rounded-[12px] border border-line bg-surface pl-9 pr-3 text-base sm:text-sm">
                </label>
            @endif
            <div class="flex flex-wrap gap-2">
                @foreach ($categories as $c)
                    <label class="relative cursor-pointer" x-show="visible(@js($c->name), {{ $loop->index }}, @js($c->public_id))" wire:key="cat-{{ $c->public_id }}">
                        <input type="radio" wire:model="category" value="{{ $c->public_id }}" id="qa_cat_{{ $c->public_id }}" aria-label="{{ $c->name }}" class="peer sr-only">
                        <span class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-line px-3.5 text-sm peer-checked:border-accent peer-checked:bg-accent/15 peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                            <x-icon :name="$c->icon" class="size-4" /> {{ $c->name }}
                        </span>
                    </label>
                @endforeach
            </div>
            @if ($categories->count() > 8)
                <button type="button" x-show="q.trim() === ''" x-on:click="all = ! all" class="min-h-11 text-sm text-mint hover:underline" data-testid="qa-all-categories">
                    <span x-show="! all">{{ __('ledger.all_categories', ['count' => $categories->count()]) }}</span>
                    <span x-show="all" x-cloak>{{ __('ledger.fewer_categories') }}</span>
                </button>
            @endif
            </div>
        @endif
        @error('category')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </fieldset>

    <div class="grid grid-cols-2 gap-3">
        @if ($workspace->type !== 'personal')
        <div class="space-y-1.5">
            <label for="qa_member" class="block text-sm font-medium">{{ __('ledger.member') }}</label>
            <select id="qa_member" wire:model="member" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                <option value="shared">{{ __('finance.shared') }}</option>
                @foreach ($members as $m)
                    <option value="{{ $m->public_id }}">{{ $m->id === auth()->id() ? __('ledger.me', ['name' => $m->name]) : $m->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        @if ($workspace->type !== 'personal' && $type === 'expense' && \App\Modules\Shared\Support\Installed::split())
        <div class="space-y-1.5">
            <label for="qa_paid_by" class="block text-sm font-medium">{{ __('ledger.paid_by') }}</label>
            <select id="qa_paid_by" wire:model="paid_by" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                <option value="joint">{{ __('ledger.joint_account') }}</option>
                @foreach ($members as $m)
                    <option value="{{ $m->public_id }}">{{ $m->id === auth()->id() ? __('ledger.me', ['name' => $m->name]) : $m->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <div class="space-y-1.5">
            <label for="qa_date" class="block text-sm font-medium">{{ __('ledger.date') }}</label>
            <input id="qa_date" type="date" wire:model="occurred_on" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
            @error('occurred_on')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>

    <details class="rounded-[12px] bg-surface p-3" @if ($errors->hasAny(['merchant', 'description', 'notes', 'payment_method'])) open @endif>
        <summary class="cursor-pointer text-sm font-medium">{{ __('common.more') }}</summary>
        <div class="mt-3 space-y-3">
            {{-- Putting money aside has no merchant and no payment method. --}}
            @if ($type !== 'savings')
            <div class="space-y-1.5">
                <label for="qa_merchant" class="block text-sm font-medium">{{ __('ledger.merchant') }}</label>
                <input id="qa_merchant" wire:model.live.debounce.400ms="merchant" maxlength="80" autocomplete="off" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
                @if ($suggestedName)<p class="text-xs text-mint">{{ __('ledger.suggested', ['category' => $suggestedName]) }}</p>@endif
            </div>
            @endif
            <div class="space-y-1.5">
                <label for="qa_description" class="block text-sm font-medium">{{ __('ledger.description') }}</label>
                <input id="qa_description" wire:model="description" maxlength="140" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
            </div>
            @if ($type !== 'savings')
            <div class="space-y-1.5">
                <label for="qa_payment" class="block text-sm font-medium">{{ __('ledger.payment_method') }}</label>
                <select id="qa_payment" wire:model="payment_method" class="block h-11 w-full rounded-[12px] border border-line bg-card px-3">
                    <option value="">—</option>
                    @foreach (\App\Modules\Ledger\Models\Transaction::PAYMENT_METHODS as $pm)
                        <option value="{{ $pm }}">{{ __('ledger.payment_methods.'.$pm) }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="space-y-1.5">
                <label for="qa_notes" class="block text-sm font-medium">{{ __('ledger.notes') }}</label>
                <textarea id="qa_notes" wire:model="notes" rows="2" maxlength="1000" class="block w-full rounded-[12px] border border-line bg-card px-3 py-2"></textarea>
            </div>
        </div>
    </details>

    @error('closed_month')
        <div class="space-y-2 rounded-[12px] border border-warning/40 bg-warning/10 p-3 text-sm" role="alert" data-testid="closed-month-warning">
            <p class="text-warning">{{ $message }}</p>
            <div class="grid grid-cols-2 gap-2">
                <x-button type="button" variant="secondary" size="sm" x-on:click="$wire.closedMonth = 'reopen'; $wire.save({ amount: document.getElementById('qa_amount').value })">{{ __('ledger.closed_reopen') }}</x-button>
                <x-button type="button" variant="ghost" size="sm" x-on:click="$wire.closedMonth = 'review'; $wire.save({ amount: document.getElementById('qa_amount').value })">{{ __('ledger.closed_save_anyway') }}</x-button>
            </div>
        </div>
    @enderror
    {{-- Offline mode: Save keeps the entry on this device (resources/js/offline). --}}
    <p x-show="$store.offline && ! $store.offline.online" x-cloak class="flex items-start gap-2 rounded-[12px] bg-warning/10 border border-warning/40 p-3 text-sm" data-testid="qa-offline-hint">
        <x-icon name="globe" class="mt-0.5 size-4 shrink-0 text-warning" /> <span>{{ __('offline.form_help') }}</span>
    </p>
    <p x-show="offlineError" x-cloak x-text="offlineError" class="text-sm text-danger" role="alert" data-testid="qa-offline-error"></p>
    <x-button class="w-full" size="lg" wire:loading.attr="disabled" :aria-label="__('ledger.save')" data-testid="qa-save">
        <span wire:loading.remove wire:target="save">{{ __('ledger.save') }}</span>
        <span wire:loading wire:target="save">{{ __('ledger.saving') }}</span>
    </x-button>
</form>
