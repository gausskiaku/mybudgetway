@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $d = $summary['debt'];
    $open = in_array($summary['state'], ['open', 'overdue'], true);
@endphp
<x-layouts.app :title="$d->person_name" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.debts', $workspace)" icon="chevron-left" :aria-label="__('debts.title')" />
            <div>
                <h1 class="text-2xl font-semibold">{{ $d->person_name }}</h1>
                <p class="text-sm text-muted">{{ __('debts.directions.'.$d->direction) }} · <span data-testid="debt-state">{{ __('debts.states.'.$summary['state']) }}</span></p>
            </div>
        </div>
    </x-slot:header>

    <div class="space-y-4">
        <x-card>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div><p class="text-xs text-muted">{{ __('debts.amount') }}</p><p class="amount text-lg font-semibold">{{ Format::money($d->amount, $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ __('debts.paid') }}</p><p class="amount text-lg font-semibold text-accent">{{ Format::money($summary['paid'], $cur) }}</p></div>
                @if ($summary['state'] === 'cancelled')
                    <div><p class="text-xs text-muted">{{ __('debts.cancelled_amount') }}</p><p class="amount text-lg font-semibold text-muted" data-testid="debt-cancelled">{{ Format::money($summary['cancelled'], $cur) }}</p></div>
                @else
                    <div><p class="text-xs text-muted">{{ __('debts.remaining') }}</p><p class="amount text-lg font-semibold {{ $summary['overdue'] ? 'text-danger' : '' }}" data-testid="debt-remaining">{{ Format::money($summary['remaining'], $cur) }}</p></div>
                @endif
                <div>
                    <p class="text-xs text-muted">{{ __('debts.due') }}</p>
                    <p class="font-semibold {{ $summary['overdue'] ? 'text-danger' : '' }}">{{ $d->due_date ? Format::date($d->due_date) : __('debts.no_due') }}</p>
                    @if ($summary['overdue'])
                        <p class="text-xs text-danger">{{ trans_choice('debts.overdue_days', $summary['days_overdue'], ['count' => $summary['days_overdue']]) }}</p>
                    @elseif ($summary['days_left'] !== null)
                        <p class="text-xs text-muted">{{ trans_choice('debts.days_left', $summary['days_left'], ['count' => $summary['days_left']]) }}</p>
                    @endif
                </div>
            </div>
            <x-progress class="mt-4" :pct="$summary['progress_pct']" :status="$summary['overdue'] ? 'exceeded' : 'normal'" :label="__('debts.progress_label', ['pct' => Format::percent($summary['progress_pct'])])" />
            <p class="mt-1 text-xs text-muted">{{ __('debts.progress_label', ['pct' => Format::percent($summary['progress_pct'])]) }} · {{ $d->affects_balance ? __('debts.started_on_dir.'.$d->direction) : __('debts.started_existing') }} {{ Format::date($d->started_on) }}</p>
            <p class="mt-3 flex items-start gap-2 text-xs text-muted"><x-icon name="info" class="size-4 shrink-0" /> {{ __('debts.balance_explainer.'.$d->direction) }} @unless ($d->affects_balance) {{ __('debts.existing_before') }} @endunless</p>
            @if ($d->note)<p class="mt-3 whitespace-pre-line text-sm">{{ $d->note }}</p>@endif
        </x-card>

        @if ($canEdit && $open)
            <x-card :title="__('debts.add_payment.'.$d->direction)">
                <form method="POST" action="{{ route('workspace.debts.payments.store', [$workspace, $d]) }}" class="space-y-3" x-data>
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <x-input name="amount" id="p_amount" inputmode="decimal" :label="__('debts.payment_amount')" required />
                            <button type="button" class="text-xs text-accent underline" x-on:click="document.getElementById('p_amount').value = @js(Format::input($summary['remaining']))">{{ __('debts.pay_all') }} ({{ Format::money($summary['remaining'], $cur) }})</button>
                        </div>
                        <x-input name="paid_on" id="p_date" type="date" :label="__('debts.paid_on')" :value="now()->toDateString()" required />
                    </div>
                    <x-input name="note" id="p_note" :label="__('debts.note')" maxlength="300" />
                    <x-button class="w-full" icon="check">{{ __('debts.add_payment.'.$d->direction) }}</x-button>
                </form>
            </x-card>
        @endif

        <x-card :title="__('debts.payments')">
            @if ($payments->isEmpty())
                <p class="text-sm text-muted">{{ __('debts.no_payments') }}</p>
            @else
                <ul class="divide-y divide-line text-sm" data-testid="debt-payments">
                    @foreach ($payments as $p)
                        <li class="flex flex-wrap items-center gap-3 py-2">
                            <span class="w-24 shrink-0 text-muted">{{ Format::date($p->paid_on) }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ $p->note }} <span class="text-xs text-muted">{{ $p->author?->name }}</span></span>
                            <span class="amount font-semibold {{ $d->iOwe() ? 'text-danger' : 'text-accent' }}">{{ $d->iOwe() ? '−' : '+' }}{{ Format::money($p->amount, $cur) }}</span>
                            @if ($canEdit)
                                <form method="POST" action="{{ route('workspace.debts.payments.destroy', [$workspace, $d, $p]) }}" x-data x-on:submit="if (! confirm(@js(__('debts.payment_delete_confirm', ['amount' => Format::money($p->amount, $cur)])))) $event.preventDefault()">@csrf @method('DELETE')
                                    <button class="text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        @if ($canEdit)
            <x-card :title="__('debts.edit')">
                <form method="POST" action="{{ route('workspace.debts.update', [$workspace, $d]) }}" class="space-y-3">
                    @csrf @method('PUT')
                    @if ($payments->isEmpty())
                        <x-select name="direction" id="e_direction" :label="__('debts.direction')" :value="$d->direction" :options="['i_owe' => __('debts.direction_long.i_owe'), 'owed_to_me' => __('debts.direction_long.owed_to_me')]" />
                    @endif
                    <x-input name="person_name" id="e_person" :label="__('debts.person')" :value="$d->person_name" required maxlength="120" />
                    <x-input name="amount" id="e_amount" inputmode="decimal" :label="$d->affects_balance ? __('debts.amount') : __('debts.amount_existing')" :value="Format::input($d->amount)" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="started_on" id="e_started" type="date" :label="$d->affects_balance ? __('debts.started_on_dir.'.$d->direction) : __('debts.started_existing')" :value="$d->started_on->toDateString()" required />
                        <x-input name="due_date" id="e_due" type="date" :label="__('debts.due_date')" :value="$d->due_date?->toDateString()" />
                    </div>
                    <div class="space-y-1">
                        <input type="hidden" name="affects_balance" value="0">
                        <label class="inline-flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="affects_balance" value="1" @checked(old('affects_balance', $d->affects_balance ? '1' : '0') === '1') class="size-5 accent-[var(--c-accent)]"> {{ __('debts.affects_balance') }}</label>
                        <p class="text-xs text-muted">{{ __('debts.affects_balance_hint') }}</p>
                    </div>
                    <x-input name="note" id="e_note" :label="__('debts.note')" :value="$d->note" maxlength="1000" />
                    <x-button variant="secondary" class="w-full">{{ __('common.save') }}</x-button>
                </form>

                <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4">
                    @if ($open)
                        <form method="POST" action="{{ route('workspace.debts.status', [$workspace, $d]) }}" x-data x-on:submit="if (! confirm(@js(__('debts.cancel_confirm')))) $event.preventDefault()">@csrf
                            <input type="hidden" name="status" value="cancelled">
                            <x-button size="sm" variant="secondary">{{ __('debts.cancel') }}</x-button>
                        </form>
                    @elseif ($d->status === 'cancelled')
                        <form method="POST" action="{{ route('workspace.debts.status', [$workspace, $d]) }}">@csrf
                            <input type="hidden" name="status" value="open">
                            <x-button size="sm" variant="secondary">{{ __('debts.reopen') }}</x-button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('workspace.debts.destroy', [$workspace, $d]) }}" x-data x-on:submit="if (! confirm(@js(__('debts.delete_confirm')))) $event.preventDefault()">@csrf @method('DELETE')
                        <x-button size="sm" variant="danger" icon="trash">{{ __('debts.delete') }}</x-button>
                    </form>
                </div>
            </x-card>
        @endif
    </div>
</x-layouts.app>
