<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketEvents
{
    public static function record(Ticket $ticket, User $actor, string $event, array $details): void
    {
        DB::table('ticket_events')->insert([
            'workspace_id' => $ticket->workspace_id,
            'ticket_id' => $ticket->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'occurred_at' => now(),
            'internal_data' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
