<x-layouts.guest :title="__('account.restore.title')">
    <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent"><x-icon name="undo" class="size-6" /></div>
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('account.restore.title') }}</h1>
    <p class="mt-2 text-sm text-muted">{{ __('account.restore.text', ['email' => $user->email, 'date' => \App\Modules\Shared\Support\Format::date($until)]) }}</p>
    <form method="POST" action="{{ route('account.restore.store') }}" class="mt-6">
        @csrf
        <x-site.button class="w-full" size="lg" icon="undo">{{ __('account.restore.action') }}</x-site.button>
    </form>
    <p class="mt-4 text-center text-sm"><a href="{{ route('home') }}" class="text-muted hover:underline">{{ __('account.restore.keep_deleted') }}</a></p>
</x-layouts.guest>
