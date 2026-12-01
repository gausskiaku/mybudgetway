<div {{ $attributes->merge(['class' => 'flex items-center gap-1 text-sm']) }} role="group" aria-label="{{ __('common.language') }}">
    <x-icon name="globe" class="size-4 text-muted" />
    @foreach (config('app.available_locales') as $loc)
        <form method="POST" action="{{ route('locale.switch', $loc) }}">
            @csrf
            <button type="submit" lang="{{ $loc }}" class="tap rounded-md px-2 py-1 font-medium uppercase {{ app()->getLocale() === $loc ? 'bg-elevated text-fg' : 'text-muted hover:text-fg' }}"
                    @if (app()->getLocale() === $loc) aria-current="true" @endif>
                {{ $loc }}<span class="sr-only"> — {{ __('common.languages.'.$loc) }}</span>
            </button>
        </form>
    @endforeach
</div>
