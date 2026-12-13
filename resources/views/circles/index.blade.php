@php
    use App\Modules\Shared\Support\Format;
    use App\Modules\Circles\Models\Circle;
    $cur = $workspace->currency;
    $freqs = collect(Circle::FREQUENCIES)->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all();
@endphp
<x-layouts.app :title="__('circles.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('circles.title') }}</h1>
            <p class="text-sm text-muted">{{ __('circles.subtitle') }}</p>
        </div>
        @if ($canEdit)
            <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-circle')">{{ __('circles.new') }}</x-button>
        @endif
    </x-slot:header>
    <div class="mb-4">@include('circles.partials.bulb')</div>
    @error('circle')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    @if ($alreadyPlanned !== [])
        <p class="mb-4 rounded-[12px] border border-warning/40 bg-warning/10 px-4 py-3 text-sm" data-testid="circle-double">{{ __('circles.double_count', ['names' => implode(', ', $alreadyPlanned)]) }}</p>
    @endif
    @if ($circles->isEmpty())
        <x-empty-state icon="users" :title="__('circles.empty_title')" :text="__('circles.empty_text')">
            @if ($canEdit)<x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-circle')">{{ __('circles.new') }}</x-button>@endif
        </x-empty-state>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        @foreach ($circles as $s)
            @php
                $c = $s['circle'];
                $owes = str_starts_with($s['position'], '-');
            @endphp
            <a href="{{ route('workspace.circles.show', [$workspace, $c]) }}" class="block rounded-[16px] border border-line/60 bg-card p-5 hover:border-accent/50 {{ $c->status !== 'active' ? 'opacity-70' : '' }}" data-testid="circle-card">
                <div class="flex items-start justify-between gap-3">
                    <p class="break-words font-semibold">{{ $c->name }}</p>
                    @if ($c->status !== 'active')<span class="rounded-full bg-elevated px-2 py-0.5 text-xs">{{ $c->status === 'lost' ? __('circles.lost_badge') : __('circles.ended') }}</span>@endif
                </div>
                <p class="mt-1 text-sm text-muted">{{ __('circles.line', ['count' => $c->rounds, 'amount' => Format::money($c->contribution, $cur), 'frequency' => mb_strtolower($freqs[$c->frequency])]) }}</p>
                <p class="mt-3 text-sm">{{ $owes ? __('circles.i_owe') : __('circles.owed_to_me') }} <span class="amount font-semibold {{ $owes ? 'text-danger' : 'text-accent' }}">{{ Format::money(ltrim($s['position'], '-'), $cur) }}</span></p>
                @if ($s['next'] && $c->status === 'active')
                    <p class="mt-1 text-xs {{ $s['next']['state'] === 'late' ? 'text-warning' : 'text-muted' }}">{{ __('circles.next_'.$s['next']['type'], ['date' => Format::date($s['next']['date']), 'amount' => Format::money($s['next']['amount'], $cur)]) }}</p>
                @endif
            </a>
        @endforeach
    </div>

    <x-card class="mt-6" :title="__('circles.how_title')">
        <ul class="list-disc space-y-2 pl-5 text-sm text-muted">
            <li>{{ __('circles.how_1') }}</li>
            <li>{{ __('circles.how_2') }}</li>
            <li>{{ __('circles.how_3') }}</li>
        </ul>
    </x-card>

    @if ($canEdit)
        <x-bottom-sheet name="new-circle" :title="__('circles.new')" :x-init="($errors->any()) ? '$nextTick(() => show())' : ''">
            <form method="POST" action="{{ route('workspace.circles.store', $workspace) }}" class="space-y-4">
                @csrf
                <x-input name="name" id="ci_name" :label="__('workspaces.fields.name')" :placeholder="__('circles.name_placeholder')" required maxlength="80" />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="rounds" id="ci_rounds" type="number" min="2" max="60" :label="__('circles.rounds')" value="10" required />
                    <x-input name="my_round" id="ci_mine" type="number" min="1" max="60" :label="__('circles.my_round')" value="1" required />
                </div>
                <x-input name="contribution" id="ci_contribution" inputmode="decimal" :label="__('circles.contribution')" :hint="__('circles.contribution_hint')" required />
                <x-input name="payout" id="ci_payout" inputmode="decimal" :label="__('circles.payout')" :hint="__('circles.payout_hint')" />
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="pays_own_round" value="1" checked class="size-5 accent-[var(--c-accent)]"> {{ __('circles.pays_own') }}</label>
                <x-select name="frequency" id="ci_freq" :label="__('planning.frequency')" value="biweekly" :options="$freqs" />
                <x-input name="start_date" id="ci_start" type="date" :label="__('circles.start_date')" :value="now()->toDateString()" required />
                <x-input name="rounds_done" id="ci_done" type="number" min="0" max="60" :label="__('circles.rounds_done')" :hint="__('circles.rounds_done_hint')" value="0" />
                <x-input name="note" id="ci_note" :label="__('ledger.notes')" maxlength="500" />
                <x-button class="w-full" size="lg">{{ __('circles.create') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
