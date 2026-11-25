{{-- Shown when this person may not change the plan (no silent taps). --}}
@unless ($canEdit)
    <p class="mb-4 flex items-start gap-2 rounded-[12px] border border-line bg-elevated px-3 py-2.5 text-sm" role="status" data-testid="plan-readonly">
        <x-icon name="lock" class="mt-0.5 size-4 shrink-0 text-muted" />
        <span>{{ __('planning.readonly_notice') }}</span>
    </p>
@endunless
