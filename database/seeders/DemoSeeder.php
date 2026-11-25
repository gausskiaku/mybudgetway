<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Invented demo accounts (local development only):
 *   alex@demo.test / demo-password-1   (personal + household owner)
 *   sam@demo.test  / demo-password-1   (personal + household member)
 *   admin@demo.test / demo-password-1  (platform admin, no workspace data)
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo-password-1';

    public function run(WorkspaceService $workspaces): void
    {
        $alex = $this->user('Alex Demo', 'alex@demo.test', 'fr');
        $sam = $this->user('Sam Demo', 'sam@demo.test', 'en');
        $admin = $this->user('Admin Demo', 'admin@demo.test', 'en');
        $admin->forceFill(['platform_role' => User::ROLE_PLATFORM_ADMIN])->save();

        $alexPersonal = $workspaces->ensurePersonalWorkspace($alex);
        $samPersonal = $workspaces->ensurePersonalWorkspace($sam);

        $household = $workspaces->create($alex, [
            'name' => 'Budget du ménage',
            'type' => 'household',
            'color' => '#5B9BD5',
            'start_month' => now()->startOfYear()->toDateString(),
            'opening_balance' => '1500.00',
        ]);

        WorkspaceMember::create([
            'workspace_id' => $household->id,
            'user_id' => $sam->id,
            'role' => WorkspaceMember::MEMBER,
            'joined_at' => now(),
        ]);

        $alex->forceFill(['last_workspace_id' => $household->id])->save();

        if (class_exists(DemoFinanceSeeder::class)) {
            $this->callWith(DemoFinanceSeeder::class, [
                'household' => $household,
                'alexPersonal' => $alexPersonal,
                'samPersonal' => $samPersonal,
                'alex' => $alex,
                'sam' => $sam,
            ]);
        }
    }

    private function user(string $name, string $email, string $locale): User
    {
        $user = User::query()->updateOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make(self::PASSWORD),
            'locale' => $locale,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
