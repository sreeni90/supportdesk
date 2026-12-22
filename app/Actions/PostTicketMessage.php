<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Workspace;
use App\Support\PrivateAttachments;
use App\Support\StaffAccess;
use App\Support\TicketEvents;
use Illuminate\Support\Facades\DB;

class PostTicketMessage
{
    public function __construct(private PrivateAttachments $files) {}

    public function handle(Workspace $workspace, User $actor, string $identifier, array $input, string $kind): ?int
    {
        return $this->files->transaction($input['attachments'] ?? [], function ($attach) use ($workspace, $actor, $identifier, $input, $kind) {
            $ticket = $kind === 'customer'
                ? $workspace->tickets()->where('customer_id', $actor->id)->where('reference', $identifier)->lockForUpdate()->firstOrFail()
                : StaffAccess::for($workspace, $actor, lock: true)->tickets()->lockForUpdate()->findOrFail($identifier);
            $key = strtolower($input['request_key']);
            $existing = $ticket->messages()->where('request_key', $key)->first();

            if ($existing) {
                abort_unless((int) $existing->author_id === $actor->id && $existing->visibility === ($kind === 'note' ? 'internal' : 'public'), 409);

                return null;
            }

            abort_if($ticket->state === 'closed' && $kind !== 'note', 409, 'This ticket is closed. Open a new request to continue.');
            $message = $ticket->messages()->create([
                'workspace_id' => $workspace->id,
                'author_id' => $actor->id,
                'visibility' => $kind === 'note' ? 'internal' : 'public',
                'body' => $input['body'],
                'request_key' => $key,
            ]);
            $attach($message);
            $details = ['message_id' => $message->id];

            if ($kind !== 'note') {
                $ticket->last_activity_at = $message->created_at;

                if ($kind === 'customer' && in_array($ticket->state, ['pending_customer', 'resolved'], true)) {
                    $details['reopened_from'] = $ticket->state;
                    $ticket->state = 'open';
                }

                if ($kind === 'agent' && $ticket->first_reply_at === null) {
                    $ticket->first_reply_at = $message->created_at;
                }

                $ticket->save();
            }

            TicketEvents::record($ticket, $actor, match ($kind) {
                'customer' => 'customer_replied',
                'agent' => 'agent_replied',
                'note' => 'internal_note_added',
            }, $details);

            if ($kind !== 'agent') {
                return null;
            }

            return DB::table('deliveries')->insertGetId([
                'workspace_id' => $workspace->id,
                'ticket_id' => $ticket->id,
                'event_key' => 'public-reply:'.$message->id,
                'recipient' => User::findOrFail($ticket->customer_id)->email,
                'kind' => 'public_reply',
                'next_try_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
