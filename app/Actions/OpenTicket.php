<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PrivateAttachments;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OpenTicket
{
    public function __construct(private PrivateAttachments $files) {}

    public function handle(Workspace $workspace, User $customer, array $input): Ticket
    {
        return $this->files->transaction($input['attachments'] ?? [], function ($attach) use ($workspace, $customer, $input) {
            $identity = ['customer_id' => $customer->id, 'opening_key' => strtolower($input['request_key'])];

            $department = $workspace->departments()
                ->whereKey($input['department_id'])
                ->where('active', true)
                ->lockForUpdate()
                ->first();

            $existing = $workspace->tickets()->where($identity)->lockForUpdate()->first();

            if ($existing) {
                return $existing;
            }

            if (! $department) {
                throw ValidationException::withMessages(['department_id' => 'Choose an available department.']);
            }

            $openedAt = now()->startOfSecond();
            $priority = $department->opening_priority;
            $targetHours = $department->first_response_hours[$priority] ?? null;
            $ticket = $workspace->tickets()->createOrFirst($identity, [
                'department_id' => $department->id,
                'reference' => (string) Str::ulid(),
                'subject' => $input['subject'],
                'priority' => $priority,
                'created_at' => $openedAt,
                'last_activity_at' => $openedAt,
                'first_reply_due_at' => $targetHours === null ? null : $openedAt->copy()->addHours($targetHours),
                'sla_department_id' => $targetHours === null ? null : $department->id,
            ]);

            if ($ticket->wasRecentlyCreated) {
                $message = $ticket->messages()->create([
                    'workspace_id' => $workspace->id,
                    'author_id' => $customer->id,
                    'visibility' => 'public',
                    'body' => $input['body'],
                    'request_key' => $identity['opening_key'],
                ]);
                $attach($message);
            }

            return $ticket;
        });
    }
}
