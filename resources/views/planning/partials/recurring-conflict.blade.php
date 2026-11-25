{{-- Shown when the same line is already planned by hand in the months the rule covers. --}}
@php($conflict = session('recurring_conflict'))
@if ($conflict && $conflict['form'] === $form)
    <fieldset class="space-y-2 rounded-[12px] border border-warning/40 bg-warning/10 p-3" data-testid="recurring-conflict">
        <legend class="sr-only">{{ __('recurring.conflict_title') }}</legend>
        <p class="flex items-start gap-2 text-sm font-medium text-warning" role="alert"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" /> {{ trans_choice('recurring.conflict_text', $conflict['count'], ['count' => $conflict['count']]) }}</p>
        <ul class="text-xs text-muted">
            @foreach ($conflict['lines'] as $line)
                <li>{{ $line['month'] }} : <span class="amount">{{ $line['amount'] }}</span></li>
            @endforeach
        </ul>
        <label class="flex min-h-11 items-start gap-2 text-sm"><input type="radio" name="existing" value="replace" checked class="mt-1 size-4 accent-[var(--c-accent)]"> <span><strong>{{ __('recurring.replace') }}</strong><span class="block text-xs text-muted">{{ __('recurring.replace_help') }}</span></span></label>
        <label class="flex min-h-11 items-start gap-2 text-sm"><input type="radio" name="existing" value="add" class="mt-1 size-4 accent-[var(--c-accent)]"> <span><strong>{{ __('recurring.add_on_top') }}</strong><span class="block text-xs text-muted">{{ __('recurring.add_on_top_help') }}</span></span></label>
    </fieldset>
@endif
