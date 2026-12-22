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

            $ticket = $workspace->tickets()->createOrFirst($identity, [
                'department_id' => $department->id,
                'reference' => (string) Str::ulid(),
                'subject' => $input['subject'],
                'last_activity_at' => now(),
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
