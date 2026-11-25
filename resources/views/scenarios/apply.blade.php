@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('scenarios.apply_to_plan')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('scenarios.apply_title', ['name' => $scenario->name]) }}</h1>
            <p class="text-sm text-muted">{{ __('scenarios.apply_subtitle') }}</p>
        </div>
    </x-slot:header>

    <x-card padding="p-0" class="mb-6">
        @if (empty($diff))
            <p class="p-5 text-sm text-muted">{{ __('scenarios.nothing_to_apply') }}</p>
        @else
            <ul class="divide-y divide-line text-sm sm:hidden">
                @foreach ($diff as $d)
                    <li class="px-4 py-2">
                        <p class="capitalize text-muted">{{ Format::month($d['month'].'-01') }} · <span class="normal-case text-fg">{{ $d['line'] }}</span></p>
                        <p class="amount"><span class="text-muted">{{ Format::money($d['old'], $cur) }}</span> → <strong>{{ Format::money($d['new'], $cur) }}</strong></p>
                    </li>
                @endforeach
            </ul>
            <div class="hidden overflow-x-auto sm:block">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr><th class="px-4 py-2">{{ __('scenarios.month') }}</th><th class="px-4 py-2">{{ __('scenarios.line') }}</th><th class="px-4 py-2 text-right">{{ __('scenarios.current_plan') }}</th><th class="px-4 py-2 text-right">{{ __('scenarios.new_plan') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($diff as $d)
                            <tr>
                                <td class="px-4 py-2 capitalize">{{ Format::month($d['month'].'-01') }}</td>
                                <td class="px-4 py-2">{{ $d['line'] }} @if (in_array($d['type'], ['new_expense', 'new_income'], true))<span class="text-xs text-mint">({{ __('scenarios.new_line') }})</span>@endif</td>
                                <td class="amount px-4 py-2 text-right text-muted">{{ Format::money($d['old'], $cur) }}</td>
                                <td class="amount px-4 py-2 text-right font-semibold">{{ Format::money($d['new'], $cur) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    @if (! empty($ruleChanges))
        <x-card :title="__('scenarios.rule_changes_title')" :subtitle="__('scenarios.rule_changes_help')" class="mb-6" data-testid="rule-changes">
            <ul class="divide-y divide-line text-sm">
                @foreach ($ruleChanges as $rc)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><x-icon name="repeat" class="mr-1 inline size-4 text-mint" /> {{ $rc['line'] }} · <span class="capitalize">{{ __('scenarios.from_month', ['month' => Format::month($rc['from'])]) }}</span></span>
                        <span class="amount"><span class="text-muted">{{ Format::money($rc['old'], $cur) }}</span> → <strong>{{ Format::money($rc['new'], $cur) }}</strong></span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <form method="POST" action="{{ route('workspace.whatif.apply', [$workspace, $scenario]) }}" class="space-y-4">
        @csrf
        <p class="flex items-start gap-2 text-sm text-muted"><x-icon name="shield" class="size-4 shrink-0" /> {{ __('scenarios.transactions_safe') }}</p>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="confirm" value="1" class="accent-[var(--c-accent)]" required> {{ __('scenarios.confirm_label', ['count' => count($diff) + count($ruleChanges)]) }}
        </label>
        @error('confirm')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        <div class="flex gap-2">
            <x-button variant="ghost" :href="route('workspace.whatif.show', [$workspace, $scenario])">{{ __('common.cancel') }}</x-button>
            <x-button :disabled="empty($diff) && empty($ruleChanges)">{{ __('scenarios.apply_action') }}</x-button>
        </div>
    </form>
</x-layouts.app>
