@php
    use App\Modules\Shared\Support\Format;
    $d = $s['debt'];
    $cur = $workspace->currency;
    $badge = [
        'open' => 'bg-elevated text-muted',
        'overdue' => 'bg-danger/15 text-danger',
        'settled' => 'bg-accent/15 text-accent',
        'cancelled' => 'bg-elevated text-muted',
    ][$s['state']] ?? 'bg-elevated text-muted';
@endphp
<li>
    <a href="{{ route('workspace.debts.show', [$workspace, $d]) }}" class="block rounded-[16px] border border-line/60 bg-card p-4 hover:border-accent/50" data-testid="debt-card">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="truncate font-semibold">{{ $d->person_name }}</p>
                <p class="text-xs text-muted">{{ __('debts.directions.'.$d->direction) }}@if ($d->kindName() !== 'personal') · {{ __('debts.kinds.'.$d->kindName()) }}@endif @if ($d->interest_rate !== null) · {{ Format::rate((string) $d->interest_rate) }}@endif</p>
            </div>
            <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ __('debts.states.'.$s['state']) }}</span>
        </div>
        @if ($s['state'] === 'cancelled')
            <p class="mt-3 amount text-lg font-semibold">{{ Format::money($s['paid'], $cur) }} <span class="text-sm font-normal text-muted">/ {{ Format::money($d->amount, $cur) }}</span></p>
            <p class="text-xs text-muted">{{ __('debts.cancelled_amount') }} {{ Format::money($s['cancelled'], $cur) }}</p>
        @else
            <p class="mt-3 amount text-lg font-semibold">{{ Format::money($s['remaining'], $cur) }} <span class="text-sm font-normal text-muted">/ {{ Format::money($d->amount, $cur) }}</span></p>
        @endif
        <x-progress class="mt-2" :pct="$s['progress_pct']" :status="$s['overdue'] ? 'exceeded' : 'normal'" :label="__('debts.progress_label', ['pct' => Format::percent($s['progress_pct'])])" />
        <p class="mt-2 text-xs {{ $s['overdue'] ? 'text-danger' : 'text-muted' }}">
            @if ($s['overdue'])
                {{ trans_choice('debts.overdue_days', $s['days_overdue'], ['count' => $s['days_overdue']]) }} · {{ Format::date($d->due_date) }}
            @elseif ($s['days_left'] !== null)
                {{ __('debts.due') }} {{ Format::date($d->due_date) }} · {{ trans_choice('debts.days_left', $s['days_left'], ['count' => $s['days_left']]) }}
            @elseif (in_array($s['state'], ['settled', 'cancelled'], true))
                {{ $d->settled_at ? Format::date($d->settled_at) : '' }}
            @else
                {{ __('debts.no_due') }}
            @endif
        </p>
    </a>
</li>
