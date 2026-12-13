{{-- Visual pickers: the real icons and colour swatches (no technical codes),
     translated accessible names, 44 px touch targets, small check when selected.
     Params: $uid (unique per form), $icon, $color (current values). --}}
@php use App\Modules\Planning\Models\Category; @endphp
<fieldset data-testid="icon-picker">
    <legend class="mb-1.5 text-sm font-medium">{{ __('planning.icon') }}</legend>
    <div class="grid grid-cols-5 gap-2 sm:grid-cols-10">
        @foreach (Category::ICONS as $name)
            <label class="relative cursor-pointer" title="{{ __('planning.icons.'.$name) }}">
                <input type="radio" name="icon" value="{{ $name }}" class="peer sr-only" @checked(($icon ?? 'wallet') === $name) aria-label="{{ __('planning.icons.'.$name) }}">
                <span class="flex size-11 items-center justify-center rounded-[12px] border border-line bg-surface text-muted transition peer-checked:border-accent peer-checked:bg-accent/10 peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent" aria-hidden="true">
                    <x-icon :name="$name" class="size-5" />
                </span>
                <span class="pointer-events-none absolute -right-1 -top-1 hidden size-4 items-center justify-center rounded-full bg-accent text-accent-contrast peer-checked:flex" aria-hidden="true"><x-icon name="check" class="size-3" /></span>
            </label>
        @endforeach
    </div>
</fieldset>
<fieldset data-testid="color-picker">
    <legend class="mb-1.5 text-sm font-medium">{{ __('planning.color') }}</legend>
    <div class="grid grid-cols-5 gap-2 sm:grid-cols-10">
        @foreach (Category::COLORS as $hex)
            <label class="relative cursor-pointer" title="{{ __('planning.colors.'.ltrim($hex, '#')) }}">
                <input type="radio" name="color" value="{{ $hex }}" class="peer sr-only" @checked(($color ?? Category::COLORS[0]) === $hex) aria-label="{{ __('planning.colors.'.ltrim($hex, '#')) }}">
                <span class="block size-11 rounded-full border-2 border-transparent ring-offset-2 ring-offset-surface transition peer-checked:border-fg peer-focus-visible:ring-2 peer-focus-visible:ring-accent" style="background: {{ $hex }}" aria-hidden="true"></span>
                <span class="pointer-events-none absolute inset-0 hidden items-center justify-center text-[#0B0D0F] peer-checked:flex" aria-hidden="true"><x-icon name="check" class="size-4" /></span>
            </label>
        @endforeach
    </div>
</fieldset>
