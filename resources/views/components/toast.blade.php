@props(['message' => null, 'undoUrl' => null, 'undoMethod' => 'POST', 'tone' => 'success'])
{{-- Toast with an optional undo action. --}}
@if ($message)
    <div x-data="toast(8000)" x-show="visible" x-transition.opacity.duration.200ms
         class="pointer-events-auto flex items-center gap-3 rounded-[12px] border border-line bg-elevated px-4 py-3 text-sm shadow-lg"
         role="status" aria-live="polite">
        <x-icon :name="$tone === 'error' ? 'alert' : 'check'" class="size-4 shrink-0 {{ $tone === 'error' ? 'text-danger' : 'text-accent' }}" />
        <span class="flex-1">{{ $message }}</span>
        @if ($undoUrl)
            <form method="POST" action="{{ $undoUrl }}">
                @csrf
                @if (strtoupper($undoMethod) !== 'POST') @method($undoMethod) @endif
                <button type="submit" class="inline-flex items-center gap-1 font-semibold text-mint hover:underline">
                    <x-icon name="undo" class="size-4" /> {{ __('common.undo') }}
                </button>
            </form>
        @endif
        <button type="button" x-on:click="visible = false" class="text-muted hover:text-fg" aria-label="{{ __('common.close') }}">
            <x-icon name="x" class="size-4" />
        </button>
    </div>
@endif
