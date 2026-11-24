<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    protected $model = Workspace::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'type' => 'household',
            'color' => Workspace::COLORS[0],
            'currency' => 'CAD',
            'start_month' => now()->startOfYear()->toDateString(),
            'opening_balance' => '0.00',
            'warn_pct' => 80,
            'exceed_pct' => 100,
            'members_can_edit_plan' => true,
        ];
    }

    /**
     * Creates the workspace owned by $owner (with the owner membership row).
     */
    public function ownedBy(User $owner): static
    {
        // owner_id is not mass assignable: set it explicitly.
        return $this->afterMaking(function (Workspace $workspace) use ($owner) {
            $workspace->owner_id = $owner->id;
        })
            ->afterCreating(function (Workspace $workspace) use ($owner) {
                WorkspaceMember::create([
                    'workspace_id' => $workspace->id,
                    'user_id' => $owner->id,
                    'role' => WorkspaceMember::OWNER,
                    'joined_at' => now(),
                ]);
            });
    }
}
