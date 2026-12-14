@extends('admin.layout')
@section('content')
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.texts.title') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin.texts.intro') }}</p>
    <form method="GET" class="mb-5 grid gap-3 sm:grid-cols-[1fr_14rem_auto] sm:items-end" role="search">
        <x-input name="q" id="texts_q" type="search" :label="__('admin.texts.search')" :value="$search" />
        <x-select name="group" id="texts_group" :label="__('admin.texts.group')" :value="$group" :placeholder="__('common.all')" :options="['changed' => __('admin.texts.changed')] + array_combine($groups, $groups)" />
        <x-button icon="search">{{ __('common.search') }}</x-button>
    </form>
    <p class="mb-3 text-xs text-muted">{{ trans_choice('admin.texts.count', $total, ['count' => $total]) }}</p>
    <ul class="space-y-3">
        @foreach ($rows as $row)
            <li class="rounded-xl border border-line/60 bg-card p-4" data-testid="text-row">
                <form method="POST" action="{{ route('admin.texts.update') }}" class="space-y-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="key" value="{{ $row['key'] }}">
                    <p class="flex flex-wrap items-center gap-2 font-mono text-xs text-muted">{{ $row['key'] }} @if ($row['changed'])<span class="rounded-full bg-accent/15 px-2 py-0.5 font-sans text-accent">{{ __('admin.texts.changed') }}</span>@endif</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['fr', 'en'] as $l)
                            <label class="block space-y-1 text-sm"><span class="font-medium">{{ __('common.languages.'.$l) }}</span>
                                <textarea name="{{ $l }}" rows="{{ min(8, 2 + intdiv(mb_strlen($row[$l]), 60)) }}" maxlength="2000" placeholder="{{ $row[$l] }}" class="block w-full rounded-lg border border-line bg-surface px-3 py-2">{{ $row['custom_'.$l] }}</textarea>
                            </label>
                        @endforeach
                    </div>
                    <x-button size="sm" variant="secondary">{{ __('common.save') }}</x-button>
                </form>
            </li>
        @endforeach
    </ul>
@endsection
