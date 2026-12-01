{{-- "+ Add a line": the line and its amount in one step. Name, type, amount and repeat first; icon and colour are optional (collapsed). --}}
@php
    use App\Modules\Planning\Models\Category;
    $parents = Category::query()->active()->topLevel()->expense()->orderBy('name')->get();
@endphp
<x-bottom-sheet name="add-line" :title="__('planning.add_line')">
    <form method="POST" action="{{ route('workspace.planning.lines.store', $workspace) }}" class="space-y-4" x-data="{ type: 'expense' }" data-testid="add-line-form">
        @csrf
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        <x-input name="name" id="al_name" :label="__('planning.line_name')" maxlength="60" required />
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
        <div x-data="amountField('')" class="space-y-1.5">
            <label for="al_amount" class="block text-sm font-medium">{{ __('planning.planned_amount') }} ({{ $workspace->currency }})</label>
            <input id="al_amount" name="amount" x-on:input="raw = $event.target.value" inputmode="decimal" autocomplete="off" placeholder="0,00"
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
        <div x-show="type === 'expense'" class="grid grid-cols-3 gap-2" data-testid="add-line-fixed">
            <x-select name="mode" id="al_mode" class="col-span-2" :label="__('planning.fixed.label')" value="manual" :options="['manual' => __('planning.fixed.modes.manual'), 'ask' => __('planning.fixed.modes.ask'), 'auto' => __('planning.fixed.modes.auto')]" />
            <x-input name="day" id="al_day" type="number" min="1" max="31" :label="__('planning.fixed.day')" value="1" />
        </div>
        <div x-show="type === 'expense'" class="space-y-4">
            <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="essential" value="1" class="size-5 accent-[var(--c-accent)]"> {{ __('planning.essential_question') }}</label>
            {{-- Optional: main line, icon and colour (sensible defaults otherwise). --}}
            <details class="rounded-[12px] border border-line px-3 py-2" data-testid="add-line-customize">
                <summary class="flex min-h-11 cursor-pointer items-center text-sm font-medium">{{ __('planning.customize') }}</summary>
                <div class="mt-2 space-y-4 pb-2">
                    <x-select name="parent" id="al_parent" :label="__('planning.parent_category')" :placeholder="__('planning.no_parent')" :options="$parents->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" />
                    @include('planning.partials.icon-color-picker', ['uid' => 'add', 'icon' => 'wallet', 'color' => Category::COLORS[0]])
                </div>
            </details>
        </div>
        <x-button class="w-full" size="lg" icon="plus">{{ __('planning.add_line_action') }}</x-button>
        <a href="{{ route('workspace.planning.catalogue', [$workspace, 'month' => $month->format('Y-m')]) }}" class="block text-center text-sm text-mint hover:underline">{{ __('planning.add_lines_catalogue') }}</a>
    </form>
</x-bottom-sheet>
