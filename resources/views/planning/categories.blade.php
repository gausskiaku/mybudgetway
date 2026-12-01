@php use App\Modules\Planning\Models\Category; @endphp
<x-layouts.app :title="__('planning.categories_title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('planning.categories_title') }}</h1>
            <p class="text-sm text-muted">{{ __('planning.categories_subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>
    @error('category')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3" x-data="{ edit: null }">
        <x-card class="min-w-0 lg:col-span-2" padding="p-0">
            @if ($canEdit)<p class="px-3 pt-3 text-xs text-muted sm:px-5">{{ __('planning.drag_hint') }}</p>@endif
            <p class="sr-only" aria-live="polite" data-lines-live></p>
            <ul class="divide-y divide-line" data-lines data-move-url="{{ route('workspace.categories.move', [$workspace, '__ID__']) }}" data-error="{{ __('planning.move_failed') }}" data-moved-text="{{ __('planning.line_moved') }}">
                @foreach ($categories->flatMap(fn ($c) => collect([$c])->concat($c->children)) as $category)
                    @php
                        $parentId = $category->parent_id ? $categories->firstWhere('id', $category->parent_id)?->public_id : '';
                    @endphp
                    <li data-line="{{ $category->public_id }}" data-parent="{{ $parentId }}" data-name="{{ $category->name }}" class="{{ $parentId ? 'bg-surface/40 pl-8' : ($canEdit ? 'pl-1' : 'pl-3 sm:pl-5') }} py-2.5 pr-3 sm:pr-5 {{ $category->archived_at ? 'opacity-60' : '' }}" data-testid="category-item">
                        <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                            @if ($canEdit && ! $category->archived_at)
                                <button type="button" data-grip class="-mr-1 flex min-h-11 w-9 shrink-0 items-center justify-center text-muted hover:text-fg" aria-label="{{ __('planning.move_line', ['line' => $category->name]) }}"><x-icon name="grip" class="size-5" /></button>
                            @endif
                            <x-category-dot :category="$category" />
                            {{-- Tap the name to rename it (default categories too). --}}
                            <button type="button" class="min-w-0 flex-1 text-left disabled:cursor-default" @disabled(! $canEdit)
                                    x-on:click="$dispatch('open-lazy', @js(route('workspace.categories.edit', [$workspace, $category])))">
                                <span class="block truncate font-medium">{{ $category->name }}</span>
                                <span class="flex flex-wrap gap-1 text-xs text-muted">
                                    @if ($category->is_essential)<span class="rounded-full bg-elevated px-2 py-0.5">{{ __('planning.essential') }}</span>@endif
                                    @if ($category->kind === 'income')<span class="rounded-full bg-accent/15 px-2 py-0.5 text-accent">{{ __('finance.income') }}</span>@endif
                                    @if ($category->archived_at)<span>{{ __('planning.archived') }}</span>@endif
                                </span>
                            </button>
                            @if ($canEdit)
                                <div class="flex shrink-0 items-center">
                                    <button type="button" class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.edit') }} {{ $category->name }}"
                                            x-on:click="$dispatch('open-lazy', @js(route('workspace.categories.edit', [$workspace, $category])))">
                                        <x-icon name="edit" class="size-4" />
                                    </button>
                                    <form method="POST" action="{{ route($category->archived_at ? 'workspace.categories.restore' : 'workspace.categories.archive', [$workspace, $category]) }}">
                                        @csrf
                                        <button class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" title="{{ $category->archived_at ? __('planning.restore') : __('planning.archive') }}" aria-label="{{ $category->archived_at ? __('planning.restore') : __('planning.archive') }} — {{ $category->name }}">
                                            <x-icon :name="$category->archived_at ? 'undo' : 'archive'" class="size-4" />
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('workspace.categories.destroy', [$workspace, $category]) }}" data-confirm="{{ __('planning.delete_category_confirm') }}" data-confirm-title="{{ __('planning.delete_category_title', ['name' => $category->name]) }}">
                                        @csrf @method('DELETE')
                                        <button class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-danger" aria-label="{{ __('planning.delete') }} — {{ $category->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </li>
                    @if ($canEdit && old('_cat') === $category->public_id && $errors->any())
                        @push('sheets')
                            <x-bottom-sheet :name="'cat-'.$category->public_id" :title="__('planning.edit_category')" x-init="$nextTick(() => show())">
                                @include('planning.partials.category-form', ['category' => $category, 'action' => route('workspace.categories.update', [$workspace, $category]), 'method' => 'PUT'])
                            </x-bottom-sheet>
                        @endpush
                    @endif
                @endforeach
            </ul>
        </x-card>

        @if ($canEdit)
            <x-card :title="__('planning.add_category')" class="min-w-0">
                @include('planning.partials.category-form', ['category' => null, 'action' => route('workspace.categories.store', $workspace), 'method' => 'POST', 'parents' => $categories->whereNull('archived_at')])
            </x-card>
        @endif
    </div>
    @includeWhen($canEdit, 'planning.partials.move-line', ['parents' => $categories->whereNull('archived_at')->where('kind', 'expense')])
</x-layouts.app>
