@extends('admin.layout')
@php
    use App\Modules\Platform\Models\Announcement;
    $fmt = fn ($d) => $d ? \App\Modules\Shared\Support\Format::date($d->toImmutable()).' '.$d->format('H:i') : '—';
    $inputClass = 'block w-full rounded-lg border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent';
    $tones = ['info' => 'bg-[#5B9BD5]/15 text-[#5B9BD5]', 'warning' => 'bg-warning/15 text-warning', 'success' => 'bg-accent/15 text-accent'];
@endphp
@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.announcements') }}</h1>
            <p class="text-sm text-muted">{{ __('admin_settings.sections.announcements.text') }}</p>
        </div>
        <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'announcement-new')" class="w-full sm:w-auto">{{ __('admin_settings.announcement_new') }}</x-button>
    </div>

    <ul class="space-y-3" data-testid="announcements">
        @forelse ($announcements as $a)
            <li class="rounded-xl border border-line/60 bg-card p-4">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="rounded-full px-2 py-0.5 {{ $tones[$a->type] }}">{{ __('admin_settings.options.'.$a->type) }}</span>
                    <span class="rounded-full bg-elevated px-2 py-0.5 text-muted">{{ __('admin_settings.options.'.$a->display) }}</span>
                    <span class="rounded-full bg-elevated px-2 py-0.5 text-muted">{{ __('admin_settings.audience.'.$a->audience) }}</span>
                    <span class="rounded-full px-2 py-0.5 {{ $a->active ? 'bg-accent/15 text-accent' : 'bg-elevated text-muted' }}">{{ $a->active ? __('admin.active') : __('admin_settings.inactive') }}</span>
                </div>
                <p class="mt-2 font-semibold">{{ $a->title() }}</p>
                <p class="mt-1 line-clamp-2 text-sm text-muted">{{ $a->body() }}</p>
                <p class="mt-2 text-xs text-muted">{{ $fmt($a->starts_at) }} → {{ $fmt($a->ends_at) }} · {{ trans_choice('admin_settings.dismissals', $a->dismissals_count, ['count' => $a->dismissals_count]) }}</p>
                <div class="mt-3 grid grid-cols-3 gap-2">
                    <x-button type="button" size="sm" variant="secondary" icon="edit" x-data x-on:click="$dispatch('open-sheet', 'announcement-{{ $a->public_id }}')">{{ __('common.edit') }}</x-button>
                    <form method="POST" action="{{ route('admin.announcements.toggle', $a) }}">@csrf <x-button size="sm" variant="secondary" class="w-full">{{ $a->active ? __('admin_settings.deactivate') : __('admin_settings.activate') }}</x-button></form>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" data-confirm="{{ __('admin_settings.confirm_delete_announcement') }}">@csrf @method('DELETE') <x-button size="sm" variant="danger" icon="trash" class="w-full">{{ __('common.delete') }}</x-button></form>
                </div>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin_settings.no_announcements') }}</li>
        @endforelse
    </ul>

    @foreach (array_merge([null], $announcements->all()) as $a)
        <x-bottom-sheet :name="$a ? 'announcement-'.$a->public_id : 'announcement-new'" :title="$a ? __('common.edit') : __('admin_settings.announcement_new')">
            <form method="POST" action="{{ $a ? route('admin.announcements.update', $a) : route('admin.announcements.store') }}" class="space-y-3">
                @csrf
                @if ($a) @method('PUT') @endif
                @foreach (['title_fr' => 'text', 'title_en' => 'text', 'body_fr' => 'textarea', 'body_en' => 'textarea'] as $field => $type)
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium" for="{{ $field }}_{{ $a?->public_id ?? 'new' }}">{{ __('admin_settings.announcement_fields.'.$field) }}</label>
                        @if ($type === 'textarea')
                            <textarea id="{{ $field }}_{{ $a?->public_id ?? 'new' }}" name="{{ $field }}" rows="3" required maxlength="2000" class="{{ $inputClass }} py-2 text-sm">{{ $a?->{$field} }}</textarea>
                        @else
                            <input id="{{ $field }}_{{ $a?->public_id ?? 'new' }}" name="{{ $field }}" value="{{ $a?->{$field} }}" required maxlength="120" class="{{ $inputClass }} h-11">
                        @endif
                    </div>
                @endforeach
                <div class="grid grid-cols-3 gap-2">
                    @foreach (['type' => Announcement::TYPES, 'display' => Announcement::DISPLAYS, 'audience' => Announcement::AUDIENCES] as $field => $opts)
                        <div class="space-y-1.5">
                            <label class="block text-xs font-medium" for="{{ $field }}_{{ $a?->public_id ?? 'new' }}">{{ __('admin_settings.announcement_fields.'.$field) }}</label>
                            <select id="{{ $field }}_{{ $a?->public_id ?? 'new' }}" name="{{ $field }}" class="{{ $inputClass }} h-11 px-2 text-sm">
                                @foreach ($opts as $opt)
                                    <option value="{{ $opt }}" @selected(($a?->{$field} ?? $opts[0]) === $opt)>{{ $field === 'audience' ? __('admin_settings.audience.'.$opt) : __('admin_settings.options.'.$opt) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['starts_at', 'ends_at'] as $field)
                        <div class="space-y-1.5">
                            <label class="block text-xs font-medium" for="{{ $field }}_{{ $a?->public_id ?? 'new' }}">{{ __('admin_settings.announcement_fields.'.$field) }}</label>
                            <input type="datetime-local" id="{{ $field }}_{{ $a?->public_id ?? 'new' }}" name="{{ $field }}" value="{{ $a?->{$field}?->format('Y-m-d\TH:i') }}" class="{{ $inputClass }} h-11 px-2 text-sm">
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    @foreach (['dismissible' => $a?->dismissible ?? true, 'once' => $a?->once ?? false, 'active' => $a?->active ?? true] as $field => $checked)
                        <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" name="{{ $field }}" value="1" @checked($checked) class="size-5 accent-[var(--c-accent)]"> {{ __('admin_settings.announcement_fields.'.$field) }}</label>
                    @endforeach
                </div>
                <x-button icon="check" class="w-full">{{ __('common.save') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endforeach
@endsection
