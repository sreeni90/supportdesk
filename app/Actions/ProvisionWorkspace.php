<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class ProvisionWorkspace
{
    public function handle(User $owner, string $slug, string $name): Workspace
    {
        return DB::transaction(function () use ($owner, $slug, $name) {
            $workspace = Workspace::create(['slug' => $slug, 'name' => $name, 'owner_user_id' => $owner->id]);

            DB::table('memberships')->insert([
                'workspace_id' => $workspace->id,
                'user_id' => $owner->id,
                'role' => 'manager',
                'active_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $workspace->departments()->create(['name' => 'General']);

            return $workspace;
        });
    }
}
