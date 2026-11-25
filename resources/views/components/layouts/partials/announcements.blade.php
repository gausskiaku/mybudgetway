{{-- Live announcements for the signed-in user: banners inline, at most one popup. --}}
@auth
    @php($announcements = \App\Modules\Platform\Models\Announcement::forUser(auth()->user()))
    @php($tones = ['info' => 'border-[#5B9BD5]/40 bg-[#5B9BD5]/10', 'warning' => 'border-warning/40 bg-warning/10', 'success' => 'border-accent/40 bg-accent/10'])
    @php($icons = ['info' => 'info', 'warning' => 'alert', 'success' => 'check'])
    @foreach ($announcements->where('display', 'banner') as $a)
        <div class="mb-4 flex items-start gap-3 rounded-[12px] border px-4 py-3 text-sm {{ $tones[$a->type] ?? $tones['info'] }}" role="status" data-announcement="{{ $a->public_id }}">
            <x-icon :name="$icons[$a->type] ?? 'info'" class="mt-0.5 size-4 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ $a->title() }}</p>
                <p class="mt-0.5 whitespace-pre-line text-muted">{{ $a->body() }}</p>
            </div>
            @if ($a->dismissible && ! $a->once)
                <form method="POST" action="{{ route('announcements.dismiss', $a) }}">
                    @csrf
                    <button class="rounded-full p-1.5 text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.close') }}"><x-icon name="x" class="size-4" /></button>
                </form>
            @endif
        </div>
    @endforeach
    @if ($modal = $announcements->firstWhere('display', 'modal'))
        <div x-data="{ open: true }" x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-labelledby="announcement-title" data-announcement="{{ $modal->public_id }}">
            <div class="absolute inset-0 bg-black/60" x-on:click="open = false"></div>
            <div class="relative w-full rounded-t-[20px] border border-line bg-surface p-5 safe-bottom sm:max-w-md sm:rounded-[16px]">
                <div class="flex items-start gap-3">
                    <x-icon :name="$icons[$modal->type] ?? 'info'" class="mt-1 size-5 shrink-0 {{ ['info' => 'text-[#5B9BD5]', 'warning' => 'text-warning', 'success' => 'text-accent'][$modal->type] ?? '' }}" />
                    <div>
                        <h2 id="announcement-title" class="text-lg font-semibold">{{ $modal->title() }}</h2>
                        <p class="mt-2 whitespace-pre-line text-sm text-muted">{{ $modal->body() }}</p>
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    @if ($modal->dismissible && ! $modal->once)
                        <form method="POST" action="{{ route('announcements.dismiss', $modal) }}">
                            @csrf
                            <x-button variant="secondary">{{ __('admin_settings.announcement_dont_show') }}</x-button>
                        </form>
                    @endif
                    <x-button type="button" x-on:click="open = false">{{ __('common.close') }}</x-button>
                </div>
            </div>
        </div>
    @endif
@endauth
