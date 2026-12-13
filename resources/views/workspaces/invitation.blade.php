<x-layouts.guest :title="__('workspaces.invitations.page_title')">
    <div class="rounded-xl border border-line bg-card p-6">
        @if ($state === 'pending')
            <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent"><x-icon name="users" class="size-6" /></div>
            <h1 class="text-xl font-semibold">{{ $inviterName ? __('workspaces.invitations.page_heading_by', ['inviter' => $inviterName, 'name' => $workspaceName]) : __('workspaces.invitations.page_heading', ['name' => $workspaceName]) }}</h1>
            <p class="mt-2 text-sm text-muted">{{ auth()->check() ? __('workspaces.invitations.page_text_auth', ['email' => $invitation->email, 'current' => auth()->user()->email]) : __('workspaces.invitations.page_text', ['email' => $invitation->email]) }}</p>

            @auth
                @if (! auth()->user()->hasVerifiedEmail())
                    <p class="mt-4 text-sm">{{ __('workspaces.invitations.verify_first') }}</p>
                    <x-site.button :href="route('verification.notice')" class="mt-4 w-full">{{ __('auth.verify_title') }}</x-site.button>
                @elseif ($emailMatches)
                    <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}" class="mt-6">
                        @csrf
                        <x-site.button class="w-full" size="lg">{{ __('workspaces.invitations.accept') }}</x-site.button>
                    </form>
                @else
                    <p class="mt-4 rounded-lg bg-danger/15 px-3 py-2 text-sm text-danger" role="alert">{{ __('workspaces.errors.invitation_email_mismatch') }}</p>
                @endif
            @else
                <div class="mt-6 flex flex-col gap-3">
                    <x-site.button :href="route('login')" size="lg">{{ __('auth.login_action') }}</x-site.button>
                    <x-site.button :href="route('register')" variant="secondary" size="lg">{{ __('auth.register_action') }}</x-site.button>
                </div>
            @endauth
        @elseif ($state === 'member')
            <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent"><x-icon name="check" class="size-6" /></div>
            <h1 class="text-xl font-semibold">{{ __('workspaces.invitations.already_member', ['name' => $workspaceName]) }}</h1>
            <x-site.button :href="route('workspace.dashboard', $invitation->workspace)" class="mt-6 w-full" size="lg" data-testid="open-workspace">{{ __('workspaces.invitations.open_workspace') }}</x-site.button>
        @else
            <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-danger/15 text-danger"><x-icon name="alert" class="size-6" /></div>
            <h1 class="text-xl font-semibold">{{ __('workspaces.invitations.state_'.$state) }}</h1>
            <p class="mt-2 text-sm text-muted">{{ __('workspaces.invitations.ask_new') }}</p>
        @endif
        @error('invitation')<p class="mt-4 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
    </div>
</x-layouts.guest>
