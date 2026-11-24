<?php

use App\Modules\Identity\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['theme' => 'dark']);
    $this->ws = workspaceFor($this->user, ['name' => 'Home budget']);
});

it('shows a Menu button in the mobile header and in the bottom bar', function () {
    $html = $this->actingAs($this->user)->get(route('workspace.dashboard', $this->ws))->assertOk()->getContent();

    expect($html)->toContain('data-testid="mobile-menu-button"')
        ->toContain('data-testid="bottom-menu-button"')
        ->toContain('data-testid="mobile-header"')
        ->toContain('data-testid="mobile-menu"')
        ->toContain(__('nav.menu'));
});

it('puts every section in the menu (at most 2 taps on mobile)', function () {
    $html = $this->actingAs($this->user)->get(route('workspace.dashboard', $this->ws))->getContent();

    foreach ([
        'workspace.dashboard', 'workspace.planning', 'workspace.transactions', 'workspace.goals', 'workspace.reports',
        'workspace.whatif', 'workspace.recurring', 'workspace.import', 'workspace.members', 'workspace.settings',
        'workspace', 'workspaces.create', 'settings', 'language', 'theme', 'logout',
    ] as $item) {
        expect($html)->toContain('data-menu-item="'.$item.'"');
    }
    foreach (['workspace.transactions', 'workspace.reports', 'workspace.whatif', 'workspace.settings'] as $route) {
        expect($html)->toContain('href="'.route($route, $this->ws).'"');
    }
});

it('lists only the user\'s own spaces in the menu', function () {
    $foreign = workspaceFor(User::factory()->create(), ['name' => 'Someone else']);
    $html = $this->actingAs($this->user)->get(route('workspace.dashboard', $this->ws))->getContent();

    expect($html)->toContain('Home budget')->not->toContain('Someone else')->not->toContain($foreign->public_id);
});

it('keeps the bottom bar fixed above the content with safe-area padding', function () {
    $html = $this->actingAs($this->user)->get(route('workspace.dashboard', $this->ws))->getContent();

    expect($html)->toMatch('/<nav class="fixed inset-x-0 bottom-0 z-30[^"]*safe-bottom/')
        ->toContain('pb-[calc(7rem+env(safe-area-inset-bottom))]')
        ->toContain('overflow-x-clip')
        ->toMatch('/<header class="sticky top-0/');
});

it('switches the theme in one tap and keeps the same page', function () {
    $this->actingAs($this->user)->from(route('workspace.goals', $this->ws))->post(route('settings.theme'))
        ->assertRedirect(route('workspace.goals', $this->ws));
    expect($this->user->fresh()->theme)->toBe('light');
});

it('also offers the full menu as a page', function () {
    $this->actingAs($this->user)->get(route('workspace.more', $this->ws))->assertOk()->assertSee('data-testid="mobile-menu"', false);
});
