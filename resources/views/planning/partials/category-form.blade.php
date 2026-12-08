@php
    use App\Modules\Planning\Models\Category;
    $uid = $category?->public_id ?? 'new';
@endphp
<form method="POST" action="{{ $action }}" class="space-y-3">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    @if ($category)<input type="hidden" name="_cat" value="{{ $uid }}">@endif
    <x-input name="name" :id="'cat_name_'.$uid" :label="__('workspaces.fields.name')" :value="$category?->name" required maxlength="60" />
    @if (! $category)
        <x-select name="kind" :id="'cat_kind_'.$uid" :label="__('planning.kind')" value="expense" :options="['expense' => __('finance.expense'), 'income' => __('finance.income')]" />
        @if (isset($parents) && $parents->isNotEmpty())
            <x-select name="parent" :id="'cat_parent_'.$uid" :label="__('planning.parent_category')" :placeholder="__('planning.no_parent')" :options="$parents->mapWithKeys(fn ($p) => [$p->public_id => $p->name])->all()" :hint="__('planning.parent_hint')" />
        @endif
    @endif
    @include('planning.partials.icon-color-picker', ['uid' => $uid, 'icon' => $category?->icon, 'color' => $category?->color])
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_essential" value="1" class="accent-[var(--c-accent)]" @checked($category?->is_essential)> {{ __('planning.essential_label') }}
    </label>
    @php $ws = request()->route('workspace'); @endphp
    @if ($ws instanceof \App\Modules\Workspaces\Models\Workspace && $ws->type !== 'personal' && \App\Modules\Shared\Support\Installed::settlement() && ($category?->kind ?? 'expense') === 'expense')
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="equal_parts" value="1" class="mt-1 accent-[var(--c-accent)]" @checked($category?->equal_parts) data-testid="equal-parts">
            <span>{{ __('household.settlement.equal_parts_label') }}<span class="block text-xs text-muted">{{ __('household.settlement.equal_parts_hint') }}</span></span>
        </label>
    @endif
    <x-input name="annual_target" :id="'cat_target_'.$uid" inputmode="decimal" :label="__('planning.annual_target')" :value="\App\Modules\Shared\Support\Format::input($category?->annual_target)" :hint="__('planning.annual_target_hint')" />
    <x-select name="due_month" :id="'cat_due_'.$uid" :label="__('planning.due_month')" :value="$category?->due_month" :placeholder="__('planning.no_due_month')"
        :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\CarbonImmutable::create(2026, $m, 1)->locale(app()->getLocale())->translatedFormat('F')])->all()" :hint="__('planning.sinking_explained')" />
    <details class="rounded-[12px] bg-surface p-3 text-sm">
        <summary class="cursor-pointer font-medium">{{ __('planning.thresholds_override') }}</summary>
        <div class="mt-3 grid grid-cols-2 gap-3">
            <x-input name="warn_pct" :id="'cat_warn_'.$uid" type="number" min="1" max="99" :label="__('workspaces.fields.warn_pct')" :value="$category?->warn_pct" />
            <x-input name="exceed_pct" :id="'cat_exceed_'.$uid" type="number" min="50" max="200" :label="__('workspaces.fields.exceed_pct')" :value="$category?->exceed_pct" />
        </div>
        <p class="mt-2 text-xs text-muted">{{ __('planning.thresholds_hint') }}</p>
    </details>
    <x-input name="description" :id="'cat_desc_'.$uid" :label="__('planning.description')" :value="$category?->description" maxlength="500" />
    <x-button class="w-full">{{ $category ? __('common.save') : __('planning.add_category') }}</x-button>
</form>
