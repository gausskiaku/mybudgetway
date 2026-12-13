@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $g = $summary['goal']; $m = $summary['math']; $p = $summary['project'];
@endphp
<x-layouts.app :title="$g->name" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.goals', $workspace)" icon="chevron-left" :aria-label="__('nav.goals')" />
            <div>
                <h1 class="text-2xl font-semibold">{{ $g->name }}</h1>
                <div class="goal-tone mt-1" data-state="{{ $g->state($m) }}" data-priority="{{ $g->priority }}">@include('goals.partials.badge')</div>
            </div>
        </div>
    </x-slot:header>

    {{-- One section at a time: Overview, Items, Funding, Movements, Settings. --}}
    @php
        $errorTab = match (true) {
            $errors->hasAny(['type', 'amount', 'occurred_on', 'note']) => 'movements',
            $errors->hasAny(['planned_amount', 'paid_amount', 'paid_by']) => 'items',
            $errors->hasAny(['status']) => 'funding',
            $errors->hasAny(['name', 'target_amount', 'monthly_amount', 'target_date', 'priority', 'description', 'image']) => 'settings',
            default => null,
        };
    @endphp
    <div x-data="{ tab: @js($errorTab) || sessionStorage.getItem('goal-tab-{{ $g->public_id }}') || 'overview' }"
         x-effect="sessionStorage.setItem('goal-tab-{{ $g->public_id }}', tab)" class="space-y-4">
        {{-- One row that always fits (375 px included): equal columns, icon over a short label; no hidden tab. --}}
        @php
            $goalTabs = ['overview' => 'home', 'items' => 'list', 'funding' => 'wallet', 'movements' => 'repeat'] + ($canEdit ? ['settings' => 'settings'] : []);
        @endphp
        <div class="grid gap-1 rounded-[14px] bg-elevated p-1" style="grid-template-columns: repeat({{ count($goalTabs) }}, minmax(0, 1fr))" role="tablist" aria-label="{{ $g->name }}" data-testid="goal-tabs">
            @foreach ($goalTabs as $key => $icon)
                <button type="button" role="tab" id="goal-tab-{{ $key }}" aria-controls="goal-panel-{{ $key }}" x-on:click="tab = '{{ $key }}'" x-bind:aria-selected="tab === '{{ $key }}'" data-testid="goal-tab-{{ $key }}"
                        title="{{ __('goals.tabs.'.$key) }}"
                        class="flex min-h-12 min-w-0 flex-col items-center justify-center gap-0.5 rounded-[10px] px-1 text-xs leading-tight text-muted aria-selected:bg-card aria-selected:font-semibold aria-selected:text-fg sm:flex-row sm:gap-1.5 sm:text-sm">
                    <x-icon :name="$icon" class="size-4 shrink-0" />
                    <span class="max-w-full truncate">{{ __('goals.tabs_short.'.$key) }}</span>
                </button>
            @endforeach
        </div>

        <section id="goal-panel-overview" role="tabpanel" aria-labelledby="goal-tab-overview" x-show="tab === 'overview'" class="space-y-4">
            <x-card class="goal-tone goal-card" data-state="{{ $g->state($m) }}" data-priority="{{ $g->priority }}">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    @if ($g->image_path)
                        <img src="{{ route('workspace.goals.image', [$workspace, $g]) }}" alt="" class="size-28 rounded-[16px] object-cover">
                    @endif
                    <x-progress-ring :pct="$m['progress_pct']" :size="120" :label="__('goals.progress_label', ['pct' => Format::percent($m['progress_pct'])])" />
                    <div class="grid flex-1 grid-cols-2 gap-4">
                        <div><p class="text-xs text-muted">{{ __('goals.saved') }}</p><p class="amount text-xl font-semibold text-accent">{{ Format::money($m['saved'], $cur) }}</p>@if ($canEdit)<button type="button" x-data x-on:click="$dispatch('open-sheet', 'fix-saved')" class="min-h-8 text-xs text-mint hover:underline" data-testid="fix-saved">{{ __('goals.fix_saved') }}</button>@endif</div>
                        <div><p class="text-xs text-muted">{{ __('goals.target_amount') }}</p><p class="amount text-xl font-semibold">{{ Format::money($m['target'], $cur) }}</p></div>
                        <div><p class="text-xs text-muted">{{ __('finance.remaining') }}</p><p class="amount font-semibold">{{ Format::money($m['remaining'], $cur) }}</p></div>
                        <div>
                            <p class="text-xs text-muted">{{ __('goals.estimate') }}</p>
                            <p class="font-semibold">
                                @if ($m['no_target'] ?? false) {{ __('goals.no_target') }}
                                @elseif ($m['reached']) {{ __('goals.reached') }}
                                @elseif ($m['eta_month']) <span class="capitalize">{{ Format::month($m['eta_month'].'-01') }}</span> <span class="text-xs font-normal text-muted">({{ trans_choice('goals.months', $m['months_needed'], ['count' => $m['months_needed']]) }})</span>
                                @else <span class="text-sm font-normal text-muted">{{ __('goals.no_monthly') }}</span> @endif
                            </p>
                        </div>
                        @if ($g->target_date && ! $m['reached'] && $m['required_monthly'])
                            <div class="col-span-2 rounded-[12px] bg-surface px-3 py-2 text-sm">
                                {{ __('goals.required_monthly', ['amount' => Format::money($m['required_monthly'], $cur), 'date' => Format::date($g->target_date)]) }}
                            </div>
                        @endif
                    </div>
                </div>
                <p class="mt-4 flex items-start gap-2 text-xs text-muted"><x-icon name="info" class="size-4 shrink-0" /> {{ __('goals.balance_explainer') }}</p>
            </x-card>

        </section>

        <section id="goal-panel-items" role="tabpanel" aria-labelledby="goal-tab-items" x-show="tab === 'items'" x-cloak class="space-y-4">
            <x-card :title="__('goals.project_title')" :subtitle="__('goals.project_subtitle')">
                @if ($items->isNotEmpty())
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($items as $item)
                            <li class="flex flex-wrap items-center gap-3 py-2">
                                <span class="min-w-0 flex-1 truncate">{{ $item->name }}</span>
                                <span class="amount text-muted">{{ __('finance.planned') }} {{ Format::money($item->planned_amount, $cur) }}</span>
                                <span class="amount">{{ __('goals.paid') }} {{ Format::money($item->paid_amount, $cur) }}</span>
                                <span class="text-xs text-muted">{{ $item->paidBy?->name }}</span>
                                @if ($canEdit)
                                    <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('workspace.goals.items.destroy', [$workspace, $g, $item]) }}">@csrf @method('DELETE')
                                        <button class="inline-flex size-11 items-center justify-center text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($items->isEmpty())
                    <p class="text-sm text-muted">{{ __('goals.no_items') }}</p>
                @endif
                @if ($canEdit)
                    <div class="mt-4">
                        <form method="POST" action="{{ route('workspace.goals.items.store', [$workspace, $g]) }}" class="space-y-2 rounded-[12px] border border-line p-3">
                            @csrf
                            <p class="text-sm font-medium">{{ __('goals.add_item') }}</p>
                            <x-input name="name" id="item_name" :label="__('workspaces.fields.name')" maxlength="80" required />
                            <div class="grid grid-cols-2 gap-2">
                                <x-input name="planned_amount" id="item_planned" inputmode="decimal" :label="__('finance.planned')" required />
                                <x-input name="paid_amount" id="item_paid" inputmode="decimal" :label="__('goals.paid')" />
                            </div>
                            <x-select name="paid_by" id="item_by" :label="__('goals.paid_by')" :placeholder="__('common.none')" :options="$members" />
                            <x-button size="sm" variant="secondary" class="w-full">{{ __('common.add') }}</x-button>
                        </form>
                    </div>
                @endif
            </x-card>
        </section>

        <section id="goal-panel-funding" role="tabpanel" aria-labelledby="goal-tab-funding" x-show="tab === 'funding'" x-cloak class="space-y-4">
            <x-card :title="__('goals.funding')">
                @if ($funding->isNotEmpty())
                    <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('goals.funding') }}</h3>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($funding as $f)
                            <li class="flex items-center gap-3">
                                <span class="flex-1 truncate">{{ $f->name }}</span>
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $f->status === 'confirmed' ? 'bg-accent/15 text-accent' : 'bg-warning/15 text-warning' }}">{{ __('goals.funding_statuses.'.$f->status) }}</span>
                                <span class="amount">{{ Format::money($f->amount, $cur) }}</span>
                                @if ($canEdit)
                                    <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('workspace.goals.funding.destroy', [$workspace, $g, $f]) }}">@csrf @method('DELETE')
                                        <button class="inline-flex size-11 items-center justify-center text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <dl class="mt-4 grid grid-cols-2 gap-3 rounded-[12px] bg-surface p-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-muted">{{ __('goals.cost') }}</dt><dd class="amount font-semibold">{{ Format::money($p['cost'], $cur) }}</dd></div>
                    <div><dt class="text-xs text-muted">{{ __('goals.funding_statuses.confirmed') }}</dt><dd class="amount font-semibold">{{ Format::money($p['funding_confirmed'], $cur) }}</dd></div>
                    <div><dt class="text-xs text-muted">{{ __('goals.not_financed') }}</dt><dd class="amount font-semibold {{ $p['not_financed'] !== '0.00' ? 'text-danger' : 'text-accent' }}">{{ Format::money($p['not_financed'], $cur) }}</dd></div>
                    <div><dt class="text-xs text-muted">{{ __('goals.over_budget') }}</dt><dd class="amount font-semibold {{ $p['over_budget'] !== '0.00' ? 'text-danger' : '' }}">{{ Format::money($p['over_budget'], $cur) }}</dd></div>
                </dl>
                @if ($p['funding_possible'] !== '0.00')
                    <p class="mt-2 text-xs text-muted">{{ __('goals.not_financed_if_possible', ['amount' => Format::money($p['not_financed_if_possible'], $cur)]) }}</p>
                @endif
                @if ($funding->isEmpty())
                    <p class="text-sm text-muted">{{ __('goals.no_funding') }}</p>
                @endif
                @if ($canEdit)
                    <div class="mt-4">
                        <form method="POST" action="{{ route('workspace.goals.funding.store', [$workspace, $g]) }}" class="space-y-2 rounded-[12px] border border-line p-3">
                            @csrf
                            <p class="text-sm font-medium">{{ __('goals.add_funding') }}</p>
                            <x-input name="name" id="fund_name" :label="__('workspaces.fields.name')" :placeholder="__('goals.funding_placeholder')" maxlength="80" required />
                            <x-input name="amount" id="fund_amount" inputmode="decimal" :label="__('finance.amount')" required />
                            <x-select name="status" id="fund_status" :label="\Illuminate\Support\Str::ucfirst(__('attributes.status'))" value="possible" :options="['confirmed' => __('goals.funding_statuses.confirmed'), 'possible' => __('goals.funding_statuses.possible')]" />
                            <x-button size="sm" variant="secondary" class="w-full">{{ __('common.add') }}</x-button>
                        </form>
                    </div>
                @endif
            </x-card>
        </section>

        <section id="goal-panel-movements" role="tabpanel" aria-labelledby="goal-tab-movements" x-show="tab === 'movements'" x-cloak class="grid gap-4 lg:grid-cols-2">
            @can('createTransaction', $workspace)
                <x-card :title="__('goals.move_money')">
                    <form method="POST" action="{{ route('workspace.goals.movements.store', [$workspace, $g]) }}" class="space-y-3">
                        @csrf
                        <x-select name="type" id="mv_type" :label="__('ledger.type')" value="contribution" :options="['contribution' => __('goals.movement_types.contribution'), 'withdrawal' => __('goals.movement_types.withdrawal')]" />
                        <x-input name="amount" id="mv_amount" inputmode="decimal" :label="__('finance.amount')" :value="Format::input($g->monthly_amount)" required />
                        <x-input name="occurred_on" id="mv_date" type="date" :label="__('ledger.date')" :value="now()->toDateString()" required />
                        @if ($workspace->type !== 'personal')
                            <x-select name="member" id="mv_member" :label="__('ledger.member')" :options="['shared' => __('finance.shared')] + $members" value="shared" />
                        @endif
                        <x-input name="note" id="mv_note" :label="__('ledger.notes')" maxlength="300" />
                        <x-button class="w-full">{{ __('common.save') }}</x-button>
                    </form>
                </x-card>
            @endcan

            @if ($workspace->type !== 'personal' && $byMember !== [])
                <x-card :title="__('goals.by_member')" data-testid="goal-by-member">
                    <ul class="space-y-2 text-sm">
                        @foreach ($byMember as $row)<li class="flex justify-between gap-3"><span>{{ $row['name'] ?? __('finance.shared') }}</span><span class="amount font-semibold">{{ Format::money($row['amount'], $cur) }}</span></li>@endforeach
                    </ul>
                </x-card>
            @endif
            {{-- History --}}
            <x-card :title="__('goals.history')" padding="p-0">
                @forelse ($movements as $mv)
                    <div class="flex items-center gap-3 border-t border-line px-4 py-3 text-sm first:border-t-0 sm:px-5">
                        <span class="w-24 shrink-0 text-muted">{{ Format::date($mv->occurred_on) }}</span>
                        <span class="flex-1">{{ __('goals.movement_types.'.$mv->type) }} @if ($mv->member) · {{ $mv->member->name }} @endif @if ($mv->note) · <span class="text-muted">{{ $mv->note }}</span> @endif</span>
                        <span class="amount font-semibold {{ $mv->type === 'withdrawal' ? 'text-danger' : 'text-accent' }}">{{ $mv->type === 'withdrawal' ? '−' : '+' }}{{ Format::money($mv->amount, $cur) }}</span>
                        @if ($canEdit && $mv->type !== 'initial')
                            <form method="POST" action="{{ route('workspace.goals.movements.destroy', [$workspace, $g, $mv]) }}" data-confirm="{{ __('goals.delete_movement') }}">@csrf @method('DELETE')
                                <button class="flex size-11 items-center justify-center text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-muted">{{ __('goals.no_history') }}</p>
                @endforelse
            </x-card>
        </section>

        <section id="goal-panel-settings" role="tabpanel" aria-labelledby="goal-tab-settings" x-show="tab === 'settings'" x-cloak class="space-y-4">
        @if ($canEdit)
            <x-card :title="\Illuminate\Support\Str::ucfirst(__('attributes.status'))" :subtitle="__('goals.states.'.$g->status)">
            <div class="flex flex-wrap gap-2" data-testid="goal-status-actions">
                @foreach (['active' => 'resume', 'paused' => 'pause', 'completed' => 'complete', 'archived' => 'archive'] as $status => $verb)
                    @continue($g->status === $status)
                    <form method="POST" action="{{ route('workspace.goals.status', [$workspace, $g]) }}">@csrf
                        <input type="hidden" name="status" value="{{ $status }}">
                        <x-button variant="secondary" size="sm">{{ __('goals.actions.'.$verb) }}</x-button>
                    </form>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-muted">{{ __('goals.archive_help') }}</p>
            <div class="mt-4 border-t border-line pt-4">
                @if ($deletable)
                    <form method="POST" action="{{ route('workspace.goals.destroy', [$workspace, $g]) }}" data-confirm="{{ __('goals.delete_confirm') }}" data-confirm-title="{{ __('goals.delete_title', ['name' => $g->name]) }}">
                        @csrf @method('DELETE')
                        <x-button variant="danger" size="sm" icon="trash" data-testid="goal-delete">{{ __('goals.delete') }}</x-button>
                    </form>
                @else
                    <p class="text-xs text-muted" data-testid="goal-not-deletable">{{ __('goals.errors.has_movements') }}</p>
                @endif
            </div>
            </x-card>
        @endif
            @if ($canEdit)
                <x-card :title="__('goals.edit')">
                    <form method="POST" action="{{ route('workspace.goals.update', [$workspace, $g]) }}" class="space-y-3">
                        @csrf @method('PUT')
                        <x-input name="name" id="ge_name" :label="__('workspaces.fields.name')" :value="$g->name" required maxlength="80" />
                        <x-input name="target_amount" id="ge_target" inputmode="decimal" :label="__('goals.target_amount')" :value="Format::input($g->target_amount)" required />
                        <x-input name="monthly_amount" id="ge_monthly" inputmode="decimal" :label="__('goals.monthly_amount')" :value="Format::input($g->monthly_amount)" :hint="__('goals.monthly_hint')" />
                        <x-input name="target_date" id="ge_date" type="date" :label="__('goals.target_date')" :value="$g->target_date?->toDateString()" />
                        <x-select name="priority" id="ge_priority" :label="__('goals.priority')" :value="$g->priority" :options="[1 => __('goals.priorities.1'), 2 => __('goals.priorities.2'), 3 => __('goals.priorities.3')]" />
                        <x-input name="description" id="ge_desc" :label="__('planning.description')" :value="$g->description" maxlength="1000" />
                        <x-button class="w-full" variant="secondary">{{ __('common.save') }}</x-button>
                    </form>
                    <form method="POST" action="{{ route('workspace.goals.image.store', [$workspace, $g]) }}" enctype="multipart/form-data" class="mt-4 space-y-2 border-t border-line pt-4">
                        @csrf
                        <label for="goal_image" class="block text-sm font-medium">{{ __('goals.image') }}</label>
                        <input id="goal_image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-muted file:mr-3 file:rounded-[10px] file:border-0 file:bg-elevated file:px-3 file:py-2 file:text-fg">
                        @error('image')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                        <x-button size="sm" variant="ghost">{{ __('goals.upload') }}</x-button>
                    </form>
                </x-card>
            @endif
        </section>
    </div>
    @if ($canEdit)
        <x-bottom-sheet name="fix-saved" :title="__('goals.fix_saved')" :x-init="($errors->has('initial_amount')) ? '$nextTick(() => show())' : ''">
            <form method="POST" action="{{ route('workspace.goals.initial', [$workspace, $g]) }}" class="space-y-4">
                @csrf @method('PUT')
                <x-input name="initial_amount" id="fix_initial" inputmode="decimal" :label="__('goals.initial_label')" :value="Format::input($initial)" :hint="__('goals.initial_hint')" required />
                <p class="text-xs text-muted">{{ __('goals.fix_saved_help') }}</p>
                <x-button class="w-full">{{ __('common.save') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
