<?php

namespace App\Support;

use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class FirstResponseSla
{
    public const DUE_SOON_HOURS = 1;

    public const FILTERS = [
        'due_soon' => 'Due soon',
        'overdue' => 'Overdue',
    ];

    public const ACTIVE_STATES = ['open', 'pending_customer'];

    public static function filter(Builder $tickets, string $filter, CarbonInterface $asOf): void
    {
        $tickets->whereNull('first_reply_at')->whereIn('state', self::ACTIVE_STATES);

        if ($filter === 'due_soon') {
            $tickets->whereBetween('first_reply_due_at', [$asOf, $asOf->copy()->addHours(self::DUE_SOON_HOURS)]);
        } else {
            $tickets->where('first_reply_due_at', '<', $asOf);
        }
    }

    public static function status(Ticket $ticket, CarbonInterface $asOf): ?string
    {
        $deadline = $ticket->first_reply_due_at;

        return match (true) {
            $deadline === null => null,
            $ticket->first_reply_at !== null => $ticket->first_reply_at->lte($deadline) ? 'Answered on time' : 'Answered late',
            ! in_array($ticket->state, self::ACTIVE_STATES, true) => 'Ended without a reply',
            $deadline->lt($asOf) => self::FILTERS['overdue'],
            $deadline->lte($asOf->copy()->addHours(self::DUE_SOON_HOURS)) => self::FILTERS['due_soon'],
            default => 'Awaiting first reply',
        };
    }
}
