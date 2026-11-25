@php
    use App\Modules\Planning\Models\Category;
    $uid = $category?->public_id ?? 'new';
@endphp
<form method="POST" action="{{ $action }}" class="space-y-3">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <x-input name="name" :id="'cat_name_'.$uid" :label="__('workspaces.fields.name')" :value="$category?->name" required maxlength="60" />
    @if (! $category)
        <x-select name="kind" :id="'cat_kind_'.$uid" :label="__('planning.kind')" value="expense" :options="['expense' => __('finance.expense'), 'income' => __('finance.income')]" />
        @if (isset($parents) && $parents->isNotEmpty())
            <x-select name="parent" :id="'cat_parent_'.$uid" :label="__('planning.parent_category')" :placeholder="__('planning.no_parent')" :options="$parents->mapWithKeys(fn ($p) => [$p->public_id => $p->name])->all()" :hint="__('planning.parent_hint')" />
        @endif
    @endif
    <fieldset>
        <legend class="mb-1.5 text-sm font-medium">{{ __('planning.icon') }}</legend>
        <div class="flex flex-wrap gap-1.5">
            @foreach (Category::ICONS as $icon)
                <label class="cursor-pointer">
                    <input type="radio" name="icon" value="{{ $icon }}" class="peer sr-only" @checked(($category?->icon ?? 'wallet') === $icon)>
                    <span class="flex size-9 items-center justify-center rounded-[10px] border border-line text-muted peer-checked:border-accent peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                        <x-icon :name="$icon" class="size-4" /><span class="sr-only">{{ __('planning.icons.'.$icon) }}</span>
                    </span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <fieldset>
        <legend class="mb-1.5 text-sm font-medium">{{ __('workspaces.fields.color') }}</legend>
        <div class="flex flex-wrap gap-1.5">
            @foreach (Category::COLORS as $i => $color)
                <label class="cursor-pointer">
                    <input type="radio" name="color" value="{{ $color }}" class="peer sr-only" @checked(($category?->color ?? Category::COLORS[0]) === $color)>
                    <span class="block size-7 rounded-full border-2 border-transparent peer-checked:border-fg" style="background: {{ $color }}"><span class="sr-only">{{ __('workspaces.color_n', ['n' => $i + 1]) }}</span></span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_essential" value="1" class="accent-[var(--c-accent)]" @checked($category?->is_essential)> {{ __('planning.essential_label') }}
    </label>
    <x-input name="annual_target" :id="'cat_target_'.$uid" inputmode="decimal" :label="__('planning.annual_target')" :value="$category?->annual_target" :hint="__('planning.annual_target_hint')" />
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
