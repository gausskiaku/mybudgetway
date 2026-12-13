{{-- Shown by the service worker when a page cannot load without a connection.
     Everything below is filled in the browser from the encrypted copy kept on
     this device (resources/js/offline): this page itself holds no figure. --}}
<x-layouts.guest :title="__('offline.title')" offline wide>
    <div x-data="offlinePage" class="space-y-5" data-testid="offline-page">
        <p x-show="view === 'loading'" class="py-12 text-center text-sm text-muted" role="status">{{ __('common.loading') }}</p>

        {{-- Nothing kept on this device (or the account was seen logged out). --}}
        <div x-show="view === 'empty' || view === 'locked'" x-cloak data-testid="offline-empty">
            <x-site.empty-state icon="globe" :title="__('common.offline_title')">
                <p class="mb-4 max-w-sm text-sm text-muted" x-show="view === 'empty'">{{ __('offline.no_data_text') }}</p>
                <div x-show="view === 'locked'" class="mb-4 max-w-sm space-y-1 text-sm">
                    <p class="font-medium text-warning" x-show="store.pending + store.attention > 0" x-text="store.chip()"></p>
                    <p class="text-muted">{{ __('offline.locked_text') }}</p>
                </div>
                <x-site.button :href="route('home')" variant="secondary">{{ __('common.retry') }}</x-site.button>
            </x-site.empty-state>
        </div>

        <div x-show="backOnline" x-cloak class="flex items-center gap-3 rounded-lg border border-accent/40 bg-accent/10 px-4 py-3 text-sm" role="status">
            <span class="flex-1">{{ __('offline.back_online') }}</span>
            <x-site.button type="button" size="sm" x-on:click="reload()">{{ __('offline.reload') }}</x-site.button>
        </div>

        <template x-if="view === 'ready' && snap">
            <div class="space-y-5" data-testid="offline-snapshot">
                <div class="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm" role="status">
                    <x-icon name="globe" class="mt-0.5 size-4 shrink-0 text-warning" />
                    <span><strong>{{ __('offline.title') }}</strong> · <span x-text="@js(__('offline.figures_of', ['time' => '__T__'])).replace('__T__', figuresOf())" data-testid="offline-figures-of"></span></span>
                </div>

                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="truncate text-2xl font-semibold" x-text="snap.workspace.name"></h1>
                        <p class="text-sm text-muted"><span class="capitalize" x-text="snap.month.label"></span> · <span x-text="snap.month.state"></span></p>
                    </div>
                    <template x-if="spaceList().length > 1">
                        <label class="text-xs text-muted">{{ __('offline.space') }}
                            <select x-on:change="show($event.target.value)" class="mt-1 block h-11 rounded-lg border border-line bg-surface px-3 text-sm text-fg" data-testid="offline-space">
                                <template x-for="s in spaceList()" :key="s.id">
                                    <option x-bind:value="s.id" x-bind:selected="s.id === snap.workspace.id" x-text="s.name"></option>
                                </template>
                            </select>
                        </label>
                    </template>
                </div>

                <x-site.card>
                    <p class="text-sm text-muted" x-text="snap.headline.caption"></p>
                    <p class="amount mt-1 text-4xl font-semibold" x-bind:class="snap.headline.negative ? 'text-danger' : 'text-accent'" x-text="snap.headline.value" data-testid="offline-headline"></p>
                    <p class="text-xs text-muted" x-text="snap.headline.label"></p>
                    <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <template x-for="f in snap.figures" :key="f.label">
                            <div><p class="text-xs text-muted" x-text="f.label"></p><p class="amount font-semibold" x-bind:class="f.tone === 'danger' ? 'text-danger' : (f.tone === 'accent' ? 'text-accent' : '')" x-text="f.value"></p></div>
                        </template>
                    </div>
                </x-site.card>

                <x-site.button type="button" class="w-full" size="lg" icon="plus" x-show="editing === null" x-on:click="openForm(snap.workspace.id)" data-testid="offline-add">{{ __('offline.add_expense') }}</x-site.button>
            </div>
        </template>

        {{-- Entries waiting to be sent (and the offline form). --}}
        <section x-show="view === 'ready' || view === 'queue'" x-cloak class="space-y-2">
            <h2 class="text-sm font-semibold">{{ __('offline.queue_title') }}</h2>
            <p class="text-xs text-muted">{{ __('offline.queue_help') }}</p>
            <x-site.card>@include('offline.partials.queue', ['page' => true])</x-site.card>
        </section>

        <template x-if="view === 'ready' && snap">
            <div class="space-y-5">
                <x-site.card :title="__('offline.lines')">
                    <p x-show="snap.categories.length === 0" class="text-sm text-muted">{{ __('offline.no_lines') }}</p>
                    <ul class="space-y-3">
                        <template x-for="c in snap.categories" :key="c.label">
                            <li>
                                <div class="flex items-baseline justify-between gap-2 text-sm">
                                    <span class="min-w-0 truncate font-medium" x-text="c.label"></span>
                                    <span class="amount shrink-0"><span x-text="c.actual"></span> <span class="text-xs text-muted">/ <span x-text="c.planned"></span></span></span>
                                </div>
                                <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-elevated" role="progressbar" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="c.pct ?? 100" x-bind:aria-label="c.label">
                                    <div class="h-full rounded-full" x-bind:style="{ width: (c.pct ?? 100) + '%' }"
                                         x-bind:class="c.status === 'warning' ? 'bg-warning' : (c.status === 'exceeded' || c.status === 'unplanned' ? 'bg-exceeded' : (c.status === 'full' ? 'bg-[#5B9BD5]' : 'bg-accent'))"></div>
                                </div>
                                <p class="mt-0.5 text-xs" x-bind:class="c.over ? 'text-danger' : 'text-muted'"><span x-text="c.status_label"></span> · <span x-text="c.remaining"></span></p>
                            </li>
                        </template>
                    </ul>
                </x-site.card>

                <x-site.card :title="__('offline.recent')" x-show="snap.recent.length > 0">
                    <ul class="divide-y divide-line text-sm">
                        <template x-for="(r, i) in snap.recent" :key="i">
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0"><span class="block truncate" x-text="r.label"></span><span class="text-xs text-muted" x-text="r.date"></span></span>
                                <span class="amount shrink-0 font-medium" x-bind:class="r.type === 'income' ? 'text-accent' : ''" x-text="r.amount"></span>
                            </li>
                        </template>
                    </ul>
                </x-site.card>

                <p class="text-xs text-muted">{{ __('offline.read_only') }}</p>
            </div>
        </template>
    </div>
</x-layouts.guest>
