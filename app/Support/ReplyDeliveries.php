<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ReplyDeliveries
{
    public function due(): Builder
    {
        return DB::table('deliveries')->where('kind', 'public_reply')->where(function (Builder $query) {
            $query->where(fn (Builder $pending) => $pending->where('state', 'pending')->where('next_try_at', '<=', now()))
                ->orWhere(fn (Builder $expired) => $expired->where('state', 'sending')->where('lease_expires_at', '<=', now()));
        });
    }

    public function deliver(int $id): bool
    {
        $lease = (string) Str::uuid();
        if (! $this->due()->where('id', $id)->update([
            'state' => 'sending',
            'lease' => $lease,
            'lease_expires_at' => now()->addMinutes(2),
            'tries' => DB::raw('tries + 1'),
            'updated_at' => now(),
        ])) {
            return false;
        }

        $claim = DB::table('deliveries')->where('id', $id)->where('lease', $lease);
        $delivery = $claim->first();
        if (! $delivery) {
            return false;
        }

        $ticket = Ticket::where('workspace_id', $delivery->workspace_id)->find($delivery->ticket_id);
        $workspace = Workspace::find($delivery->workspace_id);
        $customer = $ticket ? User::find($ticket->customer_id) : null;
        $updates = ['lease' => null, 'lease_expires_at' => null, 'updated_at' => now()];

        if ($delivery->tries > 8 || ! $ticket || ! $workspace || ! $customer?->hasVerifiedEmail() || $customer->email !== $delivery->recipient) {
            $claim->update($updates + ['state' => 'failed', 'last_error_code' => 'recipient_unavailable']);

            return false;
        }

        $url = route('portal.show', [$workspace->slug, $ticket->reference]);
        try {
            Mail::raw("An agent replied to your support request. Sign in to read the reply:\n\n".$url, function (Message $message) use ($delivery) {
                $message->to($delivery->recipient)->subject('New reply to your support request');
                $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'supportdesk.local';
                $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', 'reply-'.$delivery->id.'@'.$host);
            });
        } catch (Throwable) {
            $claim->update($updates + [
                'state' => $delivery->tries >= 8 ? 'failed' : 'pending',
                'last_error_code' => 'transport',
                'next_try_at' => now()->addMinutes(min(60, 2 ** $delivery->tries)),
            ]);

            return false;
        }

        $claim->update($updates + ['state' => 'sent', 'last_error_code' => null]);

        return true;
    }
}
