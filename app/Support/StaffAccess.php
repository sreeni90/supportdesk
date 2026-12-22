<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class StaffAccess
{
    private function __construct(
        public Workspace $workspace,
        private User $user,
        public bool $canRoute,
    ) {}

    public static function activeMemberships(): Builder
    {
        return DB::table('memberships')
            ->where('active_at', '<=', now())
            ->whereNull('revoked_at')
            ->whereIn('role', ['manager', 'member']);
    }

    public static function for(Workspace $workspace, User $user, bool $lock = false): self
    {
        $memberships = self::activeMemberships()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id);

        abort_unless($user->hasVerifiedEmail(), 404);
        $membership = ($lock ? $memberships->lockForUpdate() : $memberships)->first();
        abort_unless($membership, 404);

        return new self($workspace, $user, $membership->role === 'manager' || (int) $workspace->owner_user_id === $user->id);
    }

    public function departments(): HasMany
    {
        return $this->workspace->departments()->when(! $this->canRoute, fn ($query) => $query
            ->whereIn('departments.id', DB::table('department_agents')
                ->select('department_id')
                ->where('workspace_id', $this->workspace->id)
                ->where('user_id', $this->user->id)));
    }

    public function tickets(): HasMany
    {
        return $this->workspace->tickets()->whereIn('department_id', $this->departments()->select('departments.id'));
    }

    public function agents(?int $departmentId = null): Builder
    {
        return DB::table('users')
            ->whereNotNull('email_verified_at')
            ->whereIn('users.id', self::activeMemberships()
                ->select('user_id')
                ->where('workspace_id', $this->workspace->id))
            ->whereIn('users.id', DB::table('department_agents')
                ->select('user_id')
                ->where('workspace_id', $this->workspace->id)
                ->whereIn('department_id', $this->departments()->select('departments.id'))
                ->when($departmentId !== null, fn ($query) => $query->where('department_id', $departmentId)));
    }
}
