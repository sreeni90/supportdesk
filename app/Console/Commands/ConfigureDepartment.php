<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConfigureDepartment extends Command
{
    protected $signature = 'supportdesk:department {workspace} {department} {--agent= : Email address of an agent to add}';

    protected $description = 'Create a department or add a verified agent to it';

    public function handle(): int
    {
        $workspace = Workspace::where('slug', $this->argument('workspace'))->first();
        $name = trim($this->argument('department'));
        $email = $this->option('agent');

        if (! $workspace || $name === '' || Str::length($name) > 120) {
            $this->error('Enter an existing workspace slug and a department name of up to 120 characters.');

            return self::FAILURE;
        }

        $agent = $email === null ? null : User::where('email', Str::lower(trim($email)))
            ->whereNotNull('email_verified_at')->first();

        if ($email !== null && ! $agent) {
            $this->error('The agent must register and verify their email first.');

            return self::FAILURE;
        }

        $configured = DB::transaction(function () use ($workspace, $name, $agent) {
            if ($agent) {
                $memberships = DB::table('memberships')->where('workspace_id', $workspace->id)->where('user_id', $agent->id);
                $membership = $memberships->lockForUpdate()->first();
                if ($membership?->revoked_at !== null || ($membership && ! in_array($membership->role, ['member', 'manager'], true))) {
                    return false;
                }
                if (! $membership) {
                    DB::table('memberships')->insert([
                        'workspace_id' => $workspace->id,
                        'user_id' => $agent->id,
                        'role' => 'member',
                        'active_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $department = $workspace->departments()->firstOrCreate(['name' => $name]);
            if ($agent) {
                $assignment = [
                    'workspace_id' => $workspace->id,
                    'department_id' => $department->id,
                    'user_id' => $agent->id,
                ];
                DB::table('department_agents')->upsert([$assignment], array_keys($assignment), ['user_id']);
            }

            return true;
        }, attempts: 3);

        if (! $configured) {
            $this->error('The agent does not have an eligible workspace membership.');

            return self::FAILURE;
        }

        $this->info(route('agent.index', $workspace->slug));

        return self::SUCCESS;
    }
}
