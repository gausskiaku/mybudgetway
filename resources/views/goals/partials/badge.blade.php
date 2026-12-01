{{-- State and priority in words, next to their colour. Expects $g and $m. --}}
@php
    $state = $g->state($m);
@endphp
<span class="mb-3 flex flex-wrap items-center gap-2 text-xs">
    <span class="goal-badge rounded-full px-2.5 py-1 font-semibold" data-testid="goal-state">{{ __('goals.states.'.$state) }}</span>
    <span class="flex items-center gap-1 text-muted"><span class="flex gap-0.5" aria-hidden="true">@for ($i = 1; $i <= 4 - $g->priority; $i++)<span class="goal-dot size-2 rounded-full"></span>@endfor</span> {{ __('goals.priorities.'.$g->priority) }}</span>
</span>
