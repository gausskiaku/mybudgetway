<fieldset class="space-y-1.5">
    <legend class="text-sm font-medium">{{ __('workspaces.fields.color') }}</legend>
    <div class="flex flex-wrap gap-2">
        @foreach (\App\Modules\Workspaces\Models\Workspace::COLORS as $i => $color)
            <label class="cursor-pointer">
                <input type="radio" name="color" value="{{ $color }}" class="peer sr-only" @checked($value === $color) @disabled($disabled ?? false)>
                <span class="flex size-9 items-center justify-center rounded-full border-2 border-transparent peer-checked:border-fg peer-focus-visible:ring-2 peer-focus-visible:ring-accent" style="background: {{ $color }}">
                    <span class="sr-only">{{ __('workspaces.color_n', ['n' => $i + 1]) }}</span>
                </span>
            </label>
        @endforeach
    </div>
    @error('color')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
</fieldset>
