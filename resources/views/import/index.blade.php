@php use App\Modules\Shared\Support\Format; @endphp
<x-layouts.app :title="__('import.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('import.title') }}</h1>
            <p class="text-sm text-muted">{{ __('import.subtitle') }}</p>
        </div>
    </x-slot:header>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2" :title="__('import.upload_title')">
            <form method="POST" action="{{ route('workspace.import.store', $workspace) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">{{ __('import.kind') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (['plan', 'actual'] as $kind)
                            <label class="flex cursor-pointer items-start gap-3 rounded-[12px] border border-line p-3 has-[:checked]:border-accent">
                                <input type="radio" name="kind" value="{{ $kind }}" class="mt-1 accent-[var(--c-accent)]" @checked(old('kind', 'plan') === $kind)>
                                <span><span class="block text-sm font-medium">{{ __('import.kinds.'.$kind) }}</span><span class="block text-xs text-muted">{{ __('import.kinds_hint.'.$kind) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="space-y-1.5">
                    <label for="import_file" class="block text-sm font-medium">{{ __('import.file') }}</label>
                    <input id="import_file" type="file" name="file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required
                           class="block w-full text-sm text-muted file:mr-3 file:rounded-[10px] file:border-0 file:bg-elevated file:px-3 file:py-2 file:text-fg">
                    <p class="text-xs text-muted">{{ __('import.file_hint', ['size' => 2]) }}</p>
                    @error('file')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <x-input name="year" id="import_year" type="number" min="2000" max="2100" :value="now()->year" :label="__('import.year')" :hint="__('import.year_hint')" class="max-w-xs" />
                <x-button icon="upload">{{ __('import.read_file') }}</x-button>
            </form>
            <p class="mt-4 flex items-start gap-2 text-xs text-muted"><x-icon name="lock" class="size-4 shrink-0" /> {{ __('import.privacy') }}</p>
        </x-card>

        <div class="space-y-6">
            <x-card :title="__('import.templates')">
                <p class="text-sm text-muted">{{ __('import.templates_hint') }}</p>
                <div class="mt-3 flex flex-col gap-2">
                    <x-button variant="secondary" size="sm" icon="download" :href="route('workspace.import.template', [$workspace, 'kind' => 'plan'])">{{ __('import.template_plan') }}</x-button>
                    <x-button variant="secondary" size="sm" icon="download" :href="route('workspace.import.template', [$workspace, 'kind' => 'actual'])">{{ __('import.template_actual') }}</x-button>
                </div>
                <p class="mt-3 text-xs text-muted">{{ __('import.grid_hint') }}</p>
            </x-card>

            <x-card :title="__('import.history')">
                @forelse ($batches as $b)
                    <div class="mb-3 flex items-center justify-between gap-2 text-sm">
                        <a href="{{ route('workspace.import.show', [$workspace, $b]) }}" class="min-w-0 hover:underline">
                            <span class="block truncate">{{ __('import.kinds.'.$b->kind) }} · {{ strtoupper($b->source) }}</span>
                            <span class="block text-xs text-muted">{{ $b->created_at->format('Y-m-d H:i') }} · {{ __('import.statuses.'.$b->status) }}</span>
                        </a>
                        @if ($b->status === 'done')
                            <form method="POST" action="{{ route('workspace.import.undo', [$workspace, $b]) }}">@csrf
                                <button class="inline-flex items-center gap-1 text-xs text-mint hover:underline"><x-icon name="undo" class="size-3.5" /> {{ __('import.undo') }}</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('import.no_history') }}</p>
                @endforelse
            </x-card>
        </div>
    </div>
</x-layouts.app>
