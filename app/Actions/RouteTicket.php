<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Workspace;
use App\Support\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RouteTicket
{
    public function handle(Workspace $workspace, User $actor, string $ticketId, array $input): void
    {
        DB::transaction(function () use ($workspace, $actor, $ticketId, $input) {
            $access = StaffAccess::for($workspace, $actor, lock: true);
            $ticket = $access->tickets()->lockForUpdate()->findOrFail($ticketId);
            abort_unless($access->canRoute, 403);
            abort_unless((int) $ticket->routing_version === (int) $input['routing_version'], 409, 'Open the request again before changing its routing.');

            $department = $access->departments()
                ->whereKey($input['department_id'])
                ->lockForUpdate()
                ->first();
            if (! $department || (! $department->active && $department->id !== $ticket->department_id)) {
                throw ValidationException::withMessages(['department_id' => 'Choose an available department.']);
            }

            $explicitAssignee = array_key_exists('assignee_id', $input);
            $requestedAssignee = $explicitAssignee ? $input['assignee_id'] : $ticket->assignee_id;
            $assigneeId = null;

            if ($requestedAssignee !== null) {
                $membership = StaffAccess::activeMemberships()
                    ->where('workspace_id', $workspace->id)
                    ->where('user_id', $requestedAssignee)
                    ->lockForUpdate()
                    ->first();

                if ($membership && $access->agents($department->id)->where('users.id', $requestedAssignee)->exists()) {
                    $assigneeId = (int) $requestedAssignee;
                } elseif ($explicitAssignee) {
                    throw ValidationException::withMessages(['assignee_id' => 'Choose an active agent in this department.']);
                }
            }

            $previous = ['department_id' => $ticket->department_id, 'assignee_id' => $ticket->assignee_id];
            $next = ['department_id' => $department->id, 'assignee_id' => $assigneeId];

            if ($previous === $next) {
                return;
            }

            $ticket->forceFill($next + ['routing_version' => $ticket->routing_version + 1])->save();

            DB::table('ticket_events')->insert([
                'workspace_id' => $workspace->id,
                'ticket_id' => $ticket->id,
                'actor_id' => $actor->id,
                'event' => 'routing_changed',
                'occurred_at' => now(),
                'internal_data' => json_encode(['from' => $previous, 'to' => $next], JSON_THROW_ON_ERROR),
            ]);
        }, attempts: 3);
    }
}
