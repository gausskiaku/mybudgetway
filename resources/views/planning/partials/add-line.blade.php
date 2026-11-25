{{-- "+ Add a line": the line and its amount in one step. --}}
@php
    use App\Modules\Planning\Models\Category;
    $parents = Category::query()->active()->topLevel()->expense()->orderBy('name')->get();
@endphp
<x-bottom-sheet name="add-line" :title="__('planning.add_line')">
    <form method="POST" action="{{ route('workspace.planning.lines.store', $workspace) }}" class="space-y-4" x-data="{ type: 'expense' }" data-testid="add-line-form">
        @csrf
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        <fieldset>
            <legend class="mb-1 text-sm font-medium">{{ __('planning.line_type') }}</legend>
            <div class="grid grid-cols-3 gap-2">
                @foreach (['expense' => __('ledger.expense'), 'income' => __('ledger.income'), 'savings' => __('planning.savings_goal')] as $value => $label)
                    <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-[12px] border border-line px-2 text-center text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                        <input type="radio" name="type" value="{{ $value }}" x-model="type" class="sr-only" @checked($value === 'expense')> {{ $label }}
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-muted" x-show="type === 'savings'" x-cloak>{{ __('planning.savings_explained') }}</p>
        </fieldset>
        <x-input name="name" id="al_name" :label="__('planning.line_name')" maxlength="60" required />
        <div x-show="type === 'expense'" class="space-y-4">
            <x-select name="parent" id="al_parent" :label="__('planning.parent_category')" :placeholder="__('planning.no_parent')" :options="$parents->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" />
            <div class="grid grid-cols-2 gap-2">
                <x-select name="icon" id="al_icon" :label="__('planning.icon')" value="wallet" :options="collect(Category::ICONS)->mapWithKeys(fn ($i) => [$i => $i])->all()" />
                <x-select name="color" id="al_color" :label="__('planning.color')" :value="Category::COLORS[0]" :options="collect(Category::COLORS)->mapWithKeys(fn ($c) => [$c => $c])->all()" />
            </div>
            <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="essential" value="1" class="size-5 accent-[var(--c-accent)]"> {{ __('planning.essential_question') }}</label>
        </div>
        <div x-data="amountField('')" class="space-y-1.5">
            <label for="al_amount" class="block text-sm font-medium">{{ __('planning.planned_amount') }} ({{ $workspace->currency }})</label>
            <input id="al_amount" name="amount" x-on:input="raw = $event.target.value" inputmode="decimal" autocomplete="off"
                   class="amount block h-12 w-full rounded-[12px] border border-line bg-surface px-3 text-lg">
        </div>
        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-medium">{{ __('planning.apply_to') }}</legend>
            {{-- Fixed bills repeat: that is the default. --}}
            @foreach (['recurring' => __('planning.scope_recurring'), 'month' => __('planning.scope_month'), 'year' => __('planning.scope_year')] as $value => $label)
                <label class="flex min-h-11 items-center gap-3 rounded-[12px] border border-line px-3 py-2 text-sm has-[:checked]:border-accent">
                    <input type="radio" name="scope" value="{{ $value }}" @checked($value === 'recurring') class="accent-[var(--c-accent)]"> {{ $label }}
                </label>
            @endforeach
        </fieldset>
        <x-button class="w-full" size="lg" icon="plus">{{ __('planning.add_line_action') }}</x-button>
        <a href="{{ route('workspace.planning.catalogue', [$workspace, 'month' => $month->format('Y-m')]) }}" class="block text-center text-sm text-mint hover:underline">{{ __('planning.add_lines_catalogue') }}</a>
    </form>
</x-bottom-sheet>
