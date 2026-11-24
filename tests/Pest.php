<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests run against the MySQL database `mybudgetway_test`
| (see phpunit.xml). Unit tests (financial engine) are pure PHP.
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit', 'Arch');

/**
 * A workspace owned by $owner (owner membership row included).
 */
function workspaceFor(User $owner, array $attributes = []): Workspace
{
    return Workspace::factory()->ownedBy($owner)->create($attributes);
}

/**
 * Adds a (new or given) verified user to $workspace with $role.
 */
function addMember(Workspace $workspace, string $role = WorkspaceMember::MEMBER, ?User $user = null): User
{
    $user ??= User::factory()->create();

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => $role,
        'joined_at' => now(),
    ]);

    return $user;
}

/**
 * Valid registration payload (bot checks satisfied).
 */
function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Person',
        'email' => 'new.person@example.test',
        'password' => 'correct-horse-42',
        'password_confirmation' => 'correct-horse-42',
        RegistrationGuard::HONEYPOT => '',
        RegistrationGuard::TIMESTAMP => RegistrationGuard::token(time() - 10),
    ], $overrides);
}

/**
 * Sets the current workspace as the middleware would (for model-level tests).
 */
function actingInWorkspace(Workspace $workspace): void
{
    app(CurrentWorkspace::class)->set($workspace);
}

require_once __DIR__.'/Helpers/engine.php';
require_once __DIR__.'/Helpers/finance.php';
