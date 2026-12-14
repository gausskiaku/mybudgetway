@extends('admin.layout')
@php
    use App\Modules\Admin\SettingsForm;
    $label = fn ($key) => __('admin_settings.fields.'.str_replace('.', '_', $key).'.label');
    $help = function ($key) {
        $k = 'admin_settings.fields.'.str_replace('.', '_', $key).'.help';
        return \Illuminate\Support\Facades\Lang::has($k) ? __($k) : null;
    };
    $inputClass = 'block w-full rounded-lg border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent';
@endphp
@section('content')
    <a href="{{ route('admin.settings') }}" class="mb-3 inline-flex items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('admin.nav.settings') }}</a>
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin_settings.sections.'.$section.'.title') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin_settings.sections.'.$section.'.text') }}</p>

    @if (session('bypass_url'))
        <div class="mb-4 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" role="status" data-testid="bypass-url">
            <p class="font-medium">{{ __('admin_settings.bypass_once') }}</p>
            <input readonly value="{{ session('bypass_url') }}" class="{{ $inputClass }} mt-2 h-11 font-mono text-xs" onclick="this.select()" aria-label="{{ __('admin_settings.bypass_once') }}">
        </div>
    @endif

    @if ($section === 'access' && ! settings('access.require_verification'))
        <p class="mb-4 flex items-start gap-2 rounded-lg bg-warning/15 px-3 py-2.5 text-sm text-warning" role="alert"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" /> {{ __('admin_settings.verification_off_warning') }}</p>
    @endif

    @if ($section === 'google')
        @php
            $googleOn = \App\Modules\Identity\Support\GoogleLogin::enabled();
        @endphp
        <x-card :title="__('admin_settings.google_check.title')" class="mb-4" data-testid="google-check">
            <p class="flex items-start gap-2 text-sm {{ $googleOn ? '' : 'text-warning' }}"><x-icon :name="$googleOn ? 'check' : 'alert'" class="mt-0.5 size-4" /> {{ $googleOn ? __('admin_settings.google_check.on') : __('admin_settings.google_check.off') }}</p>
            <p class="mt-3 text-sm text-muted">{{ __('admin_settings.google_check.redirect') }}</p>
            <input readonly value="{{ url(config('services.google.redirect')) }}" class="{{ $inputClass }} mt-1 h-11 font-mono text-xs" onclick="this.select()" aria-label="{{ __('admin_settings.google_check.redirect') }}">
        </x-card>
    @endif

    @if ($section === 'mail')
        @php
            $from = (string) config('mail.from.address');
            $fromHost = mb_strtolower((string) substr((string) strrchr($from, '@'), 1));
            $appHost = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            $sameDomain = $fromHost !== '' && ($appHost === $fromHost || str_ends_with($appHost, '.'.$fromHost));
            $checks = [
                ['ok' => \App\Modules\Platform\Services\ContactMailer::configured(), 'text' => __('admin_settings.mail_check.sending'), 'fail' => __('admin_settings.mail_check.sending_fail')],
                ['ok' => $sameDomain, 'text' => __('admin_settings.mail_check.domain', ['from' => $from, 'domain' => $appHost]), 'fail' => __('admin_settings.mail_check.domain_fail', ['from' => $from, 'domain' => $appHost])],
                ['ok' => settings('brand.support_email') !== '', 'text' => __('admin_settings.mail_check.support'), 'fail' => __('admin_settings.mail_check.support_fail')],
            ];
        @endphp
        <x-card :title="__('admin_settings.mail_check.title')" class="mb-4" data-testid="mail-check">
            <ul class="space-y-2 text-sm">
                @foreach ($checks as $check)
                    <li class="flex items-start gap-2 {{ $check['ok'] ? '' : 'text-warning' }}"><x-icon :name="$check['ok'] ? 'check' : 'alert'" class="mt-0.5 size-4" /> {{ $check['ok'] ? $check['text'] : $check['fail'] }}</li>
                @endforeach
                <li class="flex items-start gap-2 text-muted"><x-icon name="info" class="mt-0.5 size-4" /> {{ __('admin_settings.mail_check.dns', ['domain' => $fromHost ?: $appHost]) }}</li>
            </ul>
        </x-card>
    @endif

    @if ($section === 'branding')
        {{-- Logo and app icon --}}
        <div class="mb-4 grid gap-4 sm:grid-cols-2">
            @foreach (['logo' => settings('brand.logo'), 'icon' => settings('brand.icon')] as $kind => $current)
                <x-card :title="__('admin_settings.assets.'.$kind)" :subtitle="__('admin_settings.assets.'.$kind.'_help')">
                    <div class="flex items-center gap-3">
                        <img src="{{ $current ? route('brand.asset', $kind === 'logo' ? 'logo' : 'icon-192').'?v='.crc32((string) $current.now()->format('YmdH')) : '/icons/icon.svg' }}" alt="" class="size-14 rounded-lg border border-line bg-surface object-contain p-1">
                        <span class="text-sm text-muted">{{ $current ? __('admin_settings.assets.custom') : __('admin_settings.assets.default') }}</span>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.upload') }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <label class="sr-only" for="file_{{ $kind }}">{{ __('admin_settings.assets.'.$kind) }}</label>
                        <input id="file_{{ $kind }}" type="file" name="file" accept="{{ $kind === 'logo' ? '.svg,.png,image/svg+xml,image/png' : '.png,image/png' }}" required class="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-elevated file:px-3 file:py-2 file:text-fg">
                        <x-button size="sm" icon="upload" class="w-full">{{ __('admin_settings.assets.upload') }}</x-button>
                    </form>
                    @if ($current)
                        <form method="POST" action="{{ route('admin.settings.asset.remove', $kind) }}" class="mt-2">
                            @csrf @method('DELETE')
                            <x-button size="sm" variant="ghost" icon="trash" class="w-full">{{ __('admin_settings.assets.remove') }}</x-button>
                        </form>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('admin.settings.update', $section) }}" class="space-y-4" data-testid="settings-form">
        @csrf @method('PUT')
        <x-card>
            <div class="space-y-5">
                @foreach ($fields as $f)
                    @php
                        $key = $f['key'];
                        $name = SettingsForm::field($key);
                        $id = 'f_'.$name;
                        $value = $f['input'] === 'secret' ? null : $settings->get($key);
                        $error = $errors->first($name) ?: $errors->first($name.'.*');
                    @endphp
                    <div class="space-y-1.5" data-setting="{{ $key }}">
                        @switch($f['input'])
                            @case('bool')
                                <label class="flex min-h-11 items-center justify-between gap-4">
                                    <span>
                                        <span class="block text-sm font-medium">{{ $label($key) }}</span>
                                        @if ($help($key))<span class="block text-xs text-muted">{{ $help($key) }}</span>@endif
                                    </span>
                                    <input type="hidden" name="{{ $name }}" value="0">
                                    <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $value)) class="size-6 shrink-0 accent-[var(--c-accent)]">
                                </label>
                                @break
                            @case('checkboxes')
                                <fieldset>
                                    <legend class="text-sm font-medium">{{ $label($key) }}</legend>
                                    @if ($help($key))<p class="text-xs text-muted">{{ $help($key) }}</p>@endif
                                    @php($selected = ($f['assoc'] ?? false) ? array_keys(array_filter((array) $value)) : (array) $value)
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($f['options'] as $opt => $optLabel)
                                            <label class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-line px-3 text-sm">
                                                <input type="checkbox" name="{{ $name }}[]" value="{{ $opt }}" @checked(in_array($opt, (array) old($name, $selected), true)) class="size-5 accent-[var(--c-accent)]">
                                                {{ \Illuminate\Support\Facades\Lang::has('admin_settings.options.'.$opt) ? __('admin_settings.options.'.$opt) : $optLabel }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @break
                            @default
                                <label for="{{ $id }}" class="block text-sm font-medium">{{ $label($key) }}</label>
                                @if ($f['input'] === 'select')
                                    <select id="{{ $id }}" name="{{ $name }}" class="{{ $inputClass }} h-11">
                                        @foreach ($f['options'] as $opt => $optLabel)
                                            <option value="{{ $opt }}" @selected((string) old($name, $value) === (string) $opt)>{{ \Illuminate\Support\Facades\Lang::has('admin_settings.options.'.($opt === '' ? 'env' : $opt)) ? __('admin_settings.options.'.($opt === '' ? 'env' : $opt)) : $optLabel }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($f['input'] === 'textarea' || $f['input'] === 'faq')
                                    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $f['rows'] ?? 4 }}" class="{{ $inputClass }} py-2 text-sm">{{ old($name, $f['input'] === 'faq' ? SettingsForm::faqText((array) $value) : $value) }}</textarea>
                                @elseif ($f['input'] === 'secret')
                                    <div class="flex items-center gap-2 text-sm text-muted" data-secret-state>
                                        <x-icon name="lock" class="size-4" />
                                        {{ $settings->has($key) ? __('admin_settings.secret_set') : __('admin_settings.secret_empty') }}
                                    </div>
                                    <input id="{{ $id }}" name="{{ $name }}" type="password" autocomplete="new-password" value="" placeholder="{{ __('admin_settings.secret_replace') }}" class="{{ $inputClass }} h-11">
                                    @if ($settings->has($key))
                                        <label class="mt-1 inline-flex items-center gap-2 text-xs text-muted"><input type="checkbox" name="{{ $name }}_clear" value="1" class="size-4"> {{ __('admin_settings.secret_clear') }}</label>
                                    @endif
                                @elseif ($f['input'] === 'color')
                                    <div class="flex items-center gap-2" x-data>
                                        <input type="color" aria-label="{{ $label($key) }}" value="{{ old($name, $value) }}" class="h-11 w-14 rounded-lg border border-line bg-surface" x-on:input="$refs.hex.value = $event.target.value" tabindex="-1">
                                        <input id="{{ $id }}" name="{{ $name }}" x-ref="hex" value="{{ old($name, $value) }}" class="{{ $inputClass }} h-11 font-mono" pattern="#[0-9a-fA-F]{6}">
                                    </div>
                                @else
                                    <input id="{{ $id }}" name="{{ $name }}"
                                           type="{{ ['number' => 'number', 'email' => 'email', 'datetime' => 'datetime-local'][$f['input']] ?? 'text' }}"
                                           @isset($f['min']) min="{{ $f['min'] }}" @endisset @isset($f['max']) max="{{ $f['max'] }}" @endisset
                                           value="{{ old($name, $f['input'] === 'datetime' && $value ? \Carbon\CarbonImmutable::parse($value)->format('Y-m-d\TH:i') : $value) }}"
                                           class="{{ $inputClass }} h-11">
                                @endif
                                @if ($help($key))<p class="text-xs text-muted">{{ $help($key) }}</p>@endif
                        @endswitch
                        @if ($error)<p class="text-sm text-danger" role="alert">{{ $error }}</p>@endif
                    </div>
                @endforeach
            </div>
        </x-card>
        <div class="sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-20 lg:bottom-4">
            <x-button size="lg" icon="check" class="w-full shadow-lg sm:w-auto">{{ __('common.save') }}</x-button>
        </div>
    </form>

    @if ($section === 'mail')
        <x-card :title="__('admin_settings.test_mail_title')" :subtitle="__('admin_settings.test_mail_help')" class="mt-4">
            <form method="POST" action="{{ route('admin.settings.mail.test') }}">
                @csrf
                <x-button variant="secondary" icon="globe" class="w-full sm:w-auto">{{ __('admin_settings.test_mail_send') }}</x-button>
            </form>
        </x-card>
    @endif
@endsection
