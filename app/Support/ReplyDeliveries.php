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

    public function retryable(): Builder
    {
        return DB::table('deliveries')->where('kind', 'public_reply')->where(function (Builder $query) {
            $query->where('state', 'pending')
                ->orWhere(fn (Builder $failed) => $failed->where('state', 'failed')->where('last_error_code', 'transport'))
                ->orWhere(fn (Builder $expired) => $expired->where('state', 'sending')->where('lease_expires_at', '<=', now()));
        });
    }

    public function deliver(int $id): bool
    {
        $lease = $this->claim($this->due()->where('id', $id));

        return $lease !== null && $this->send($id, $lease);
    }

    public function retry(Workspace $workspace, User $actor, int $id, int $tries): ?bool
    {
        $lease = DB::transaction(function () use ($workspace, $actor, $id, $tries) {
            abort_unless(StaffAccess::for($workspace, $actor, lock: true)->canRoute, 403);
            $delivery = DB::table('deliveries')->where('workspace_id', $workspace->id)->where('kind', 'public_reply')->where('id', $id);
            abort_unless($delivery->exists(), 404);
            $lease = $this->claim($this->retryable()->where('workspace_id', $workspace->id)->where('id', $id)->where('tries', $tries));
            if ($lease !== null) {
                DB::table('activity_logs')->insert([
                    'workspace_id' => $workspace->id,
                    'actor_id' => $actor->id,
                    'event' => 'reply_delivery_retried',
                    'subject_id' => $id,
                    'created_at' => now(),
                ]);
            }

            return $lease;
        }, attempts: 3);

        return $lease === null ? null : $this->send($id, $lease, manual: true);
    }

    private function claim(Builder $query): ?string
    {
        $lease = (string) Str::uuid();

        return $query->update([
            'state' => 'sending',
            'lease' => $lease,
            'lease_expires_at' => now()->addMinutes(2),
            'tries' => DB::raw('tries + 1'),
            'updated_at' => now(),
        ]) ? $lease : null;
    }

    private function send(int $id, string $lease, bool $manual = false): bool
    {
        $claim = DB::table('deliveries')->where('id', $id)->where('lease', $lease);
        $delivery = $claim->first();
        if (! $delivery) {
            return false;
        }

        $ticket = Ticket::where('workspace_id', $delivery->workspace_id)->find($delivery->ticket_id);
        $workspace = Workspace::find($delivery->workspace_id);
        $customer = $ticket ? User::find($ticket->customer_id) : null;
        $updates = ['lease' => null, 'lease_expires_at' => null, 'updated_at' => now()];

        if (! $manual && $delivery->tries > 8) {
            $claim->update($updates + ['state' => 'failed', 'last_error_code' => 'transport']);

            return false;
        }

        if (! $ticket || ! $workspace || ! $customer?->hasVerifiedEmail() || $customer->email !== $delivery->recipient) {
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
                'next_try_at' => now()->addMinutes(min(60, 2 ** min(6, $delivery->tries))),
            ]);

            return false;
        }

        $claim->update($updates + ['state' => 'sent', 'last_error_code' => null]);

        return true;
    }
}
