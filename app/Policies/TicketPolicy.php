<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function view(User $user, Ticket $ticket): Response
    {
        return $user->hasVerifiedEmail() && (int) $ticket->customer_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
