{{-- Contact form (home page and "Help & contact"). The success message shows at the top of the form, which comes back empty. --}}
@php
    use App\Modules\Identity\Support\RegistrationGuard;
    $origin ??= 'site';
    $sent = session('contact_sent');
    $hasErrors = $errors->hasAny(['name', 'email', 'subject', 'message']);
@endphp
@if ($sent)
    <p class="mt-6 rounded-lg border border-accent/40 bg-accent/10 px-4 py-3 text-sm" role="status" data-testid="contact-sent"
       x-data x-init="$el.scrollIntoView({ block: 'center' })">{{ __('contact.sent') }}</p>
@endif
<form method="POST" action="{{ route('contact.store') }}" class="mt-6 space-y-3" data-testid="contact-form"
      @if ($hasErrors) x-data x-init="$el.scrollIntoView({ block: 'start' })" @endif>
    @csrf
    <input type="hidden" name="origin" value="{{ $origin }}">
    <div class="hidden" aria-hidden="true">
        <label for="contact_website">{{ __('auth.honeypot_label') }}</label>
        <input type="text" id="contact_website" name="{{ RegistrationGuard::HONEYPOT }}" tabindex="-1" autocomplete="off" aria-hidden="true">
    </div>
    <input type="hidden" name="{{ RegistrationGuard::TIMESTAMP }}" value="{{ RegistrationGuard::token() }}">
    <div class="grid gap-3 sm:grid-cols-2">
        <x-site.input name="name" id="contact_name" :label="__('contact.name')" maxlength="80" autocomplete="name" :value="$prefillName ?? ''" required />
        <x-site.input name="email" id="contact_email" type="email" :label="__('contact.email')" maxlength="255" autocomplete="email" :value="$prefillEmail ?? ''" required />
    </div>
    <x-site.input name="subject" id="contact_subject" :label="__('contact.subject')" maxlength="120" required />
    <div class="space-y-1.5">
        <label for="contact_message" class="block text-sm font-medium">{{ __('contact.message') }}</label>
        <textarea id="contact_message" name="message" rows="5" minlength="10" maxlength="4000" required class="block w-full rounded-lg border border-line bg-card px-3 py-2 text-fg shadow-[inset_0_1px_2px_rgb(var(--c-shadow)/0.05)] transition hover:border-line-strong focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/20">{{ old('message') }}</textarea>
        @error('message')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </div>
    <x-site.button size="lg" icon="check" class="w-full sm:w-auto">{{ __('contact.send') }}</x-site.button>
</form>
