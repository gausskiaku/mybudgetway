<x-card :title="__('account.export.title')" :subtitle="__('account.export.text')">
    <x-button variant="secondary" :href="route('account.export')" icon="download">{{ __('account.export.action') }}</x-button>
</x-card>

<x-card :title="__('account.delete.title')" :subtitle="__('account.delete.text', ['days' => \App\Modules\Identity\Services\AccountService::GRACE_DAYS])">
    @error('account')<p class="mb-3 rounded-[12px] bg-danger/15 px-3 py-2 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    @if (session('transfer_links'))
        <ul class="mb-3 space-y-1 text-sm" data-testid="transfer-links">
            @foreach (session('transfer_links') as $link)
                <li><a href="{{ $link['url'] }}" class="inline-flex items-center gap-1 text-mint hover:underline"><x-icon name="users" class="size-4" /> {{ __('account.delete.transfer_link', ['name' => $link['name']]) }}</a></li>
            @endforeach
        </ul>
    @endif
    <form method="POST" data-confirm="{{ __('account.delete.dialog', ['days' => \App\Modules\Identity\Services\AccountService::GRACE_DAYS]) }}" action="{{ route('account.destroy') }}" class="space-y-3">
        @csrf @method('DELETE')
        <x-input name="password" id="delete_password" type="password" :label="__('auth.password_field')" autocomplete="current-password" required />
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="confirm" value="1" class="mt-0.5 accent-[var(--c-accent)]" required> {{ __('account.delete.confirm') }}
        </label>
        @error('confirm')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        <x-button variant="danger" icon="trash">{{ __('account.delete.action') }}</x-button>
    </form>
</x-card>
