<?php

use App\Modules\Identity\Models\User;

it('shows only the workspaces the user belongs to', function () {
    $user = User::factory()->create();
    $mine = workspaceFor($user, ['name' => 'My personal space']);
    $other = User::factory()->create();
    $shared = workspaceFor($other, ['name' => 'Shared household']);
    addMember($shared, 'member', $user);
    $foreign = workspaceFor($other, ['name' => 'Private of someone else']);

    $html = $this->actingAs($user)->get(route('workspace.dashboard', $mine))->assertOk()->getContent();

    expect($html)->toContain('My personal space')
        ->toContain('Shared household')
        ->toContain('data-testid="workspace-selector"')
        ->toContain('data-testid="workspace-pill"')
        ->not->toContain('Private of someone else')
        ->not->toContain($foreign->public_id);
});

it('always shows the current workspace name', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user, ['name' => 'Visible name']);

    foreach (['workspace.dashboard', 'workspace.planning', 'workspace.goals', 'workspace.settings', 'workspace.members', 'workspace.more'] as $route) {
        $this->actingAs($user)->get(route($route, $ws))->assertOk()->assertSee('Visible name');
    }
});
