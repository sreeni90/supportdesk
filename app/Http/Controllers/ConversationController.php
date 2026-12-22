<?php

namespace App\Http\Controllers;

use App\Actions\PostTicketMessage;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\PrivateAttachments;
use App\Support\ReplyDeliveries;
use App\Support\StaffAccess;
use App\Support\TicketEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ConversationController extends Controller
{
    public function customer(Request $request, Workspace $site, string $ref, PostTicketMessage $action): RedirectResponse
    {
        $site->tickets()->where('customer_id', $request->user()->id)->where('reference', $ref)->firstOrFail(['id']);
        $action->handle($site, $request->user(), $ref, $this->message($request), 'customer');

        return redirect()->route('portal.show', [$site->slug, $ref], 303);
    }

    public function reply(Request $request, Workspace $ws, string $id, PostTicketMessage $action, ReplyDeliveries $deliveries): RedirectResponse
    {
        StaffAccess::for($ws, $request->user())->tickets()->findOrFail($id, ['id']);
        $delivery = $action->handle($ws, $request->user(), $id, $this->message($request, public: true), 'agent');
        $status = $delivery && ! $deliveries->deliver($delivery) ? 'Reply saved. Email delivery is pending.' : 'Reply saved.';

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', $status);
    }

    public function note(Request $request, Workspace $ws, string $id, PostTicketMessage $action): RedirectResponse
    {
        StaffAccess::for($ws, $request->user())->tickets()->findOrFail($id, ['id']);
        $action->handle($ws, $request->user(), $id, $this->message($request), 'note');

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', 'Internal note saved.');
    }

    public function state(Request $request, Workspace $ws, string $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws, $id) {
            $access = StaffAccess::for($ws, $request->user(), lock: true);
            $ticket = $access->tickets()->lockForUpdate()->findOrFail($id);
            $input = $request->validate(['state' => ['required', Rule::in(array_keys(Ticket::STATES))], 'from_state' => ['required', 'string']]);
            abort_unless($input['from_state'] === $ticket->state, 409, 'The status changed. Reload the ticket.');
            abort_unless(in_array($input['state'], $ticket->nextStates(), true), 409, 'That status change is unavailable.');

            $ticket->state = $input['state'];
            $ticket->last_activity_at = now();
            $ticket->save();
            TicketEvents::record($ticket, $request->user(), 'status_changed', ['from' => $input['from_state'], 'to' => $ticket->state]);
        }, attempts: 3);

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', 'Status updated.');
    }

    private function message(Request $request, bool $public = false): array
    {
        return $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'request_key' => ['required', 'uuid'],
            ...($public ? ['confirm_public' => ['accepted']] : []),
            ...PrivateAttachments::rules(),
        ]);
    }
}
