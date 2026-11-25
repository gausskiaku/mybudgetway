{{-- One editable row of the annual grid. Only changed cells are submitted. --}}
<tr x-data="{ cells: @js(array_values($values)), orig: @js(array_values($values)), fill() { for (let i = 1; i < 12; i++) { if (! this.$refs['c' + i].disabled) this.cells[i] = this.cells[0]; } this.$dispatch('input'); } }">
    <th scope="row" class="sticky left-0 z-10 bg-card px-3 py-1 text-left font-medium">
        <div class="flex items-center gap-2">
            @isset($category)<x-category-dot :category="$category" size="size-6" />@endisset
            <span class="max-w-40 truncate">{{ $name }}</span>
            @if ($canEdit)
                <button type="button" x-on:click="fill()" class="ml-auto rounded p-1 text-muted hover:bg-elevated hover:text-fg" title="{{ __('planning.fill_right') }}" aria-label="{{ __('planning.fill_right') }} — {{ $name }}">
                    <x-icon name="chevron-right" class="size-4" />
                </button>
            @endif
        </div>
    </th>
    @foreach ($monthKeys as $i => $mk)
        @php($locked = ! $canEdit || $mk < $startMonth)
        <td class="{{ $mk < $startMonth ? 'hidden' : '' }} px-0.5 py-1">
            <label class="sr-only" for="cell_{{ $target }}_{{ $i }}">{{ $name }} {{ $mk }}</label>
            <input id="cell_{{ $target }}_{{ $i }}" x-ref="c{{ $i }}" inputmode="decimal" autocomplete="off"
                   x-model="cells[{{ $i }}]" @disabled($locked)
                   x-bind:name="cells[{{ $i }}] !== orig[{{ $i }}] ? 'cells[{{ $target }}-{{ $i }}][amount]' : null"
                   class="amount h-8 w-full rounded-md border border-transparent bg-transparent px-1.5 text-right hover:border-line focus:border-accent focus:bg-surface focus:outline-none disabled:opacity-40"
                   x-bind:class="cells[{{ $i }}] !== orig[{{ $i }}] ? 'border-accent/60 bg-accent/10' : ''">
            <template x-if="cells[{{ $i }}] !== orig[{{ $i }}]">
                <span>
                    <input type="hidden" name="cells[{{ $target }}-{{ $i }}][type]" value="{{ $type }}">
                    <input type="hidden" name="cells[{{ $target }}-{{ $i }}][target]" value="{{ $target }}">
                    <input type="hidden" name="cells[{{ $target }}-{{ $i }}][month]" value="{{ $mk }}">
                </span>
            </template>
        </td>
    @endforeach
    <td class="amount px-3 py-1 text-right font-medium">{{ $total !== null ? \App\Modules\Shared\Support\Format::number($total) : '' }}</td>
    <td class="px-3 py-1">
        @if ($status)
            <x-status-badge :status="$status->status" />
        @endif
    </td>
</tr>
