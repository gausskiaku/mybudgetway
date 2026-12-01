<x-layouts.app :title="__('workspaces.members.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('workspaces.members.title') }}</h1>
            <p class="text-sm text-muted">{{ $workspace->name }}</p>
        </div>
    </x-slot:header>

    @php($me = auth()->user())
    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('workspaces.members.list')" class="lg:col-span-2" padding="p-0">
            <ul class="divide-y divide-line">
                @foreach ($members as $m)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                        <span class="flex size-9 items-center justify-center rounded-full bg-accent/20 text-xs font-bold text-accent">{{ $m->user->initials() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ $m->user->name }} @if ($m->user_id === $me->id)<span class="text-xs text-muted">({{ __('workspaces.members.you') }})</span>@endif</p>
                            <p class="truncate text-xs text-muted">{{ $m->user->email }}</p>
                        </div>
                        <span class="rounded-full bg-elevated px-2 py-0.5 text-xs font-medium">{{ __('workspaces.roles.'.$m->role) }}</span>
                        @can('manageMember', [$workspace, $m])
                            <form method="POST" action="{{ route('workspace.members.role', [$workspace, $m->user->public_id]) }}" class="flex items-center gap-2">
                                @csrf @method('PUT')
                                <label class="sr-only" for="role_{{ $m->user->public_id }}">{{ __('workspaces.fields.role') }}</label>
                                <select id="role_{{ $m->user->public_id }}" name="role" class="h-9 rounded-[10px] border border-line bg-surface px-2 text-sm">
                                    @foreach (['admin', 'member'] as $r)
                                        <option value="{{ $r }}" @selected($m->role === $r)>{{ __('workspaces.roles.'.$r) }}</option>
                                    @endforeach
                                </select>
                                <x-button size="sm" variant="secondary">{{ __('common.save') }}</x-button>
                            </form>
                            <form method="POST" data-confirm="{{ __('workspaces.remove_member_confirm') }}" data-confirm-action="{{ __('common.dialog.remove_action') }}" action="{{ route('workspace.members.remove', [$workspace, $m->user->public_id]) }}">
                                @csrf @method('DELETE')
                                <x-button size="sm" variant="danger" :aria-label="__('workspaces.members.remove')">{{ __('workspaces.members.remove') }}</x-button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </x-card>

        <div class="space-y-6">
            @can('manageMembers', $workspace)
                <x-card :title="__('workspaces.invitations.title')" :subtitle="__('workspaces.invitations.subtitle')">
                    <form method="POST" action="{{ route('workspace.invitations.store', $workspace) }}" class="space-y-3">
                        @csrf
                        <x-input name="email" type="email" :label="__('auth.email')" required />
                        <x-select name="role" :label="__('workspaces.fields.role')" value="member" :options="['member' => __('workspaces.roles.member'), 'admin' => __('workspaces.roles.admin')]" />
                        <x-button class="w-full">{{ __('workspaces.invitations.send') }}</x-button>
                    </form>
                    <details class="mt-3 text-sm text-muted" data-testid="invitation-help">
                        <summary class="min-h-11 cursor-pointer py-2 text-mint">{{ __('workspaces.invitations.how_title') }}</summary>
                        <ol class="list-decimal space-y-1.5 pl-5 text-xs">
                            <li>{{ __('workspaces.invitations.how_1') }}</li>
                            <li>{{ __('workspaces.invitations.how_2') }}</li>
                            <li>{{ __('workspaces.invitations.how_3') }}</li>
                        </ol>
                    </details>
                    @if ($invitations->isNotEmpty())
                        <h3 class="mt-5 text-sm font-semibold">{{ __('workspaces.invitations.pending') }}</h3>
                        <ul class="mt-2 space-y-2">
                            @foreach ($invitations as $inv)
                                <li class="flex items-center gap-2 text-sm">
                                    <span class="flex-1 truncate">{{ $inv->email }} · <span class="text-muted">{{ __('workspaces.roles.'.$inv->role) }}</span></span>
                                    <form method="POST" data-confirm="{{ __('workspaces.revoke_confirm') }}" data-confirm-action="{{ __('common.dialog.remove_action') }}" action="{{ route('workspace.invitations.destroy', [$workspace, $inv]) }}">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-danger hover:underline">{{ __('workspaces.invitations.revoke') }}</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-card>
            @endcan

            @can('transferOwnership', $workspace)
                @php($others = $members->where('user_id', '!=', $me->id))
                @if ($others->isNotEmpty())
                    <x-card :title="__('workspaces.transfer_title')" :subtitle="__('workspaces.transfer_text')">
                        <form method="POST" action="{{ route('workspace.transfer', $workspace) }}" class="space-y-3">
                            @csrf
                            <x-select name="member" :label="__('workspaces.transfer_to')" :options="$others->mapWithKeys(fn ($m) => [$m->user->public_id => $m->user->name])->all()" />
                            <x-button variant="secondary" class="w-full">{{ __('workspaces.transfer_action') }}</x-button>
                        </form>
                    </x-card>
                @endif
            @endcan
        </div>
    </div>
</x-layouts.app>
