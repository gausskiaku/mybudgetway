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

    <div class="grid gap-6 lg:grid-cols-3" x-data="{ edit: null }">
        <x-card class="lg:col-span-2" padding="p-0">
            <ul class="divide-y divide-line">
                @foreach ($categories as $category)
                    <li class="px-4 py-3 sm:px-5 {{ $category->archived_at ? 'opacity-60' : '' }}">
                        <div class="flex items-center gap-3">
                            <x-category-dot :category="$category" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium">{{ $category->name }}
                                    @if ($category->is_essential)<span class="ml-1 rounded-full bg-elevated px-2 py-0.5 text-xs text-muted">{{ __('planning.essential') }}</span>@endif
                                    @if ($category->kind === 'income')<span class="ml-1 rounded-full bg-accent/15 px-2 py-0.5 text-xs text-accent">{{ __('finance.income') }}</span>@endif
                                    @if ($category->archived_at)<span class="ml-1 text-xs text-muted">({{ __('planning.archived') }})</span>@endif
                                </p>
                                @if ($category->children->isNotEmpty())
                                    <p class="truncate text-xs text-muted">{{ $category->children->pluck('name')->join(' · ') }}</p>
                                @endif
                            </div>
                            @if ($canEdit)
                                <button type="button" class="rounded-lg p-2 text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.edit') }} {{ $category->name }}"
                                        x-on:click="edit = @js($category->public_id); $dispatch('open-sheet', 'cat-{{ $category->public_id }}')">
                                    <x-icon name="edit" class="size-4" />
                                </button>
                                <form method="POST" action="{{ route($category->archived_at ? 'workspace.categories.restore' : 'workspace.categories.archive', [$workspace, $category]) }}">
                                    @csrf
                                    <button class="rounded-lg px-2 py-1 text-xs text-muted hover:bg-elevated hover:text-fg">{{ $category->archived_at ? __('planning.restore') : __('planning.archive') }}</button>
                                </form>
                                <form method="POST" action="{{ route('workspace.categories.destroy', [$workspace, $category]) }}" x-data x-on:submit="if (! confirm(@js(__('planning.delete').' — '.$category->name))) $event.preventDefault()">
                                    @csrf @method('DELETE')
                                    <button class="rounded-lg p-1.5 text-muted hover:bg-elevated hover:text-danger" aria-label="{{ __('planning.delete') }} — {{ $category->name }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </div>
                    </li>
                    @if ($canEdit)
                        @push('sheets')
                            <x-bottom-sheet :name="'cat-'.$category->public_id" :title="__('planning.edit_category')">
                                @include('planning.partials.category-form', ['category' => $category, 'action' => route('workspace.categories.update', [$workspace, $category]), 'method' => 'PUT'])
                            </x-bottom-sheet>
                        @endpush
                    @endif
                @endforeach
            </ul>
        </x-card>

        @if ($canEdit)
            <x-card :title="__('planning.add_category')">
                @include('planning.partials.category-form', ['category' => null, 'action' => route('workspace.categories.store', $workspace), 'method' => 'POST', 'parents' => $categories->whereNull('archived_at')])
            </x-card>
        @endif
    </div>
</x-layouts.app>
