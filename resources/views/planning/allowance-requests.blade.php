@php use App\Modules\Planning\Models\AllowanceLink; @endphp
<x-layouts.app :title="__('allowance.requests_title')">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('allowance.requests_title') }}</h1>
            <p class="text-sm text-muted">{{ __('allowance.requests_subtitle') }}</p>
        </div>
    </x-slot:header>

    <div class="space-y-3" data-testid="allowance-requests">
        @forelse ($links as $link)
            <x-card>
                <p class="font-semibold">{{ $link->household->name }} · {{ $link->category->name }}</p>
                @if ($link->status === AllowanceLink::PENDING)
                    <p class="mt-1 text-sm text-muted">{{ $link->proposed_by === auth()->id()
                        ? __('allowance.request_text_self', ['household' => $link->household->name])
                        : ($link->proposer ? __('allowance.request_text', ['name' => $link->proposer->name, 'household' => $link->household->name]) : __('allowance.request_text_household', ['household' => $link->household->name])) }}</p>
                    @if ($personalSpaces->isEmpty())
                        <p class="mt-3 text-sm text-warning">{{ __('allowance.no_personal_space') }}</p>
                        <x-button :href="route('workspaces.create')" variant="secondary" class="mt-2" icon="plus">{{ __('workspaces.create_new') }}</x-button>
                    @else
                        <form method="POST" action="{{ route('allowance-requests.accept', $link->public_id) }}" class="mt-4 space-y-3" x-data="{ personal: @js($personalSpaces->first()->public_id), currencies: @js($personalSpaces->pluck('currency', 'public_id')), suggestions: @js($rates[$link->household->currency] ?? []), get suggestion() { return this.suggestions[this.currencies[this.personal]] ?? null } }">
                            @csrf
                            <x-select name="personal" :id="'ar_personal_'.$link->public_id" :label="__('allowance.into_space')" :options="$personalSpaces->mapWithKeys(fn ($w) => [$w->public_id => $w->name.' ('.$w->currency.')'])->all()" x-model="personal" />
                            <div x-show="currencies[personal] !== @js($link->household->currency)" x-cloak class="space-y-2 rounded-[12px] border border-warning/40 bg-warning/10 p-3">
                                <p class="text-sm text-warning" role="alert" x-show="! suggestion" data-testid="rate-warning-manual">{{ __('allowance.rate_warning', ['from' => $link->household->currency]) }}</p>
                                <p class="text-sm" x-show="suggestion" x-cloak data-testid="rate-warning-ecb">{{ __('allowance.rate_warning_ecb', ['from' => $link->household->currency]) }}</p>
                                <x-input name="exchange_rate" :id="'ar_rate_'.$link->public_id" inputmode="decimal" value="1.000000" x-bind:value="suggestion ? suggestion.rate : '1.000000'" :label="__('allowance.rate_field', ['from' => $link->household->currency])" :hint="__('allowance.rate_hint')" />
                                <p class="text-xs text-mint" x-show="suggestion" x-text="suggestion ? suggestion.label : ''" data-testid="rate-source"></p>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <x-button icon="check">{{ __('allowance.accept') }}</x-button>
                                <x-button type="submit" variant="secondary" formaction="{{ route('allowance-requests.decline', $link->public_id) }}">{{ __('allowance.decline') }}</x-button>
                            </div>
                        </form>
                    @endif
                @else
                    <p class="mt-1 text-sm text-muted">{{ __('allowance.active_in', ['space' => $link->personal?->name ?? '—']) }}</p>
                    @if ($link->personal && $link->personal->currency !== $link->household->currency)
                        <form method="POST" action="{{ route('allowance-requests.rate', $link->public_id) }}" class="mt-3 flex items-end gap-2">
                            @csrf @method('PUT')
                            <x-input name="exchange_rate" :id="'ar_rate_edit_'.$link->public_id" inputmode="decimal" :value="(string) $link->exchange_rate" :label="__('allowance.rate_field_to', ['from' => $link->household->currency, 'to' => $link->personal->currency])" class="flex-1" />
                            <x-button variant="secondary">{{ __('common.save') }}</x-button>
                        </form>
                        <p class="mt-1 text-xs text-muted">{{ __('allowance.rate_future_only') }}</p>
                    @endif
                    <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('allowance-requests.unlink', $link->public_id) }}" class="mt-3">
                        @csrf @method('DELETE')
                        <x-button variant="ghost" size="sm">{{ __('allowance.unlink') }}</x-button>
                    </form>
                @endif
            </x-card>
        @empty
            <x-empty-state icon="wallet" :title="__('allowance.no_requests')" :text="__('allowance.no_requests_text')" />
        @endforelse
    </div>
</x-layouts.app>
