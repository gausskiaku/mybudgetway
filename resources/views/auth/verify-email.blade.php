<x-layouts.guest :title="__('auth.verify_title')">
    <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent">
        <x-icon name="check" class="size-6" />
    </div>
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.verify_title') }}</h1>
    <p class="mt-2 text-sm text-muted">{{ __('auth.verify_intro', ['email' => auth()->user()->email]) }}</p>
    <ol class="mt-4 list-decimal space-y-1 pl-5 text-sm">
        <li>{{ __('auth.verify_step1') }}</li>
        <li>{{ __('auth.verify_step2') }}</li>
        <li>{{ __('auth.verify_step3') }}</li>
    </ol>

    @if (session()->pull(\App\Modules\Identity\Models\User::VERIFICATION_MAIL_FAILED))
        <p class="mt-4 rounded-lg bg-elevated px-3 py-2 text-sm" role="alert">{{ __('auth.verify_mail_failed') }}</p>
    @elseif (session('status') === 'verification-link-sent')
        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-2 text-sm text-accent" role="status">{{ __('auth.verify_sent') }}</p>
    @endif

    <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
        @csrf
        <x-site.button class="w-full" variant="secondary">{{ __('auth.verify_resend') }}</x-site.button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="text-sm text-muted hover:text-fg">{{ __('auth.logout') }}</button>
    </form>
</x-layouts.guest>
