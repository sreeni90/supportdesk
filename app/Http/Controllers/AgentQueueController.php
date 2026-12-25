<?php

namespace App\Http\Controllers;

use App\Actions\RouteTicket;
use App\Http\Requests\RouteTicketRequest;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\FirstResponseSla;
use App\Support\StaffAccess;
use App\Support\TicketEvents;
use App\Support\UploadScanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AgentQueueController extends Controller
{
    public function index(Request $request, Workspace $ws): View
    {
        $access = StaffAccess::for($ws, $request->user());
        $filters = $request->validate([
            'department' => ['nullable', 'integer', 'min:1'],
            'assignee' => ['nullable', 'regex:/^(?:me|unassigned|[1-9][0-9]{0,17})$/D'],
            'q' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::in(['recent', 'oldest', 'priority', 'deadline'])],
            'sla' => ['nullable', Rule::in(array_keys(FirstResponseSla::FILTERS))],
            'priority' => ['nullable', Rule::in(array_keys(Ticket::PRIORITIES))],
            'state' => ['nullable', Rule::in(array_keys(Ticket::STATES))],
        ]);

        $queue = $access->tickets()
            ->when($filters['department'] ?? null, fn ($query, $id) => $query->where('department_id', $id))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->when($filters['state'] ?? null, fn ($query, $state) => $query->where('state', $state));

        if (filled($filters['q'] ?? null)) {
            $term = $filters['q'];
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $queue->where(fn ($query) => $query
                ->where('reference', strtoupper($term))
                ->orWhereRaw("LOWER(subject) LIKE LOWER(?) ESCAPE '!'", [$pattern]));
        }

        $asOf = now()->startOfSecond();
        if (filled($filters['sla'] ?? null)) {
            FirstResponseSla::filter($queue->getQuery(), $filters['sla'], $asOf);
        }

        $assignee = $filters['assignee'] ?? null;
        $tickets = (clone $queue)
            ->when($assignee === 'unassigned', fn ($query) => $query->whereNull('assignee_id'))
            ->when($assignee === 'me', fn ($query) => $query->where('assignee_id', $request->user()->id))
            ->when($assignee && ! in_array($assignee, ['unassigned', 'me'], true), fn ($query) => $query
                ->where('assignee_id', $assignee)
                ->whereIn('assignee_id', $access->agents()->select('users.id')))
            ->with(['department:id,name', 'assignee:id,name']);

        match ($filters['sort'] ?? 'recent') {
            'priority' => $tickets->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 ELSE 4 END")
                ->orderByDesc('last_activity_at')->orderByDesc('id'),
            'deadline' => $tickets->orderByRaw('CASE WHEN first_reply_at IS NULL AND first_reply_due_at IS NOT NULL AND state IN (?, ?) THEN 0 ELSE 1 END', FirstResponseSla::ACTIVE_STATES)
                ->orderBy('first_reply_due_at')->orderBy('id'),
            'oldest' => $tickets->orderBy('created_at')->orderBy('id'),
            default => $tickets->orderByDesc('last_activity_at')->orderByDesc('id'),
        };

        $tickets = $tickets->paginate(25)->appends($filters);

        return view('agent.index', [
            'workspace' => $ws,
            'tickets' => $tickets,
            'canRoute' => $access->canRoute,
            'unassignedCount' => $queue->whereNull('assignee_id')->count(),
            'filters' => $filters,
            'departments' => $access->departments()->orderBy('name')->get(['id', 'name']),
            'agents' => $access->agents()->orderBy('name')->get(['id', 'name']),
            'states' => Ticket::STATES,
            'slaFilters' => FirstResponseSla::FILTERS,
            'asOf' => $asOf,
            'priorities' => Ticket::PRIORITIES,
        ]);
    }

    public function show(Request $request, Workspace $ws, string $id): View
    {
        $access = StaffAccess::for($ws, $request->user());
        $ticket = $access->tickets()
            ->with(['department:id,name', 'assignee:id,name'])
            ->findOrFail($id);

        return view('agent.show', [
            'workspace' => $ws,
            'ticket' => $ticket,
            'messages' => $ticket->messages()->orderBy('id')->with('attachments:id,message_id,display_name,scan_state')->get(['id', 'visibility', 'body', 'created_at']),
            'canRoute' => $access->canRoute,
            'uploads' => app(UploadScanner::class)->available(),
            'templates' => DB::table('canned_replies')->where('workspace_id', $ws->id)
                ->where('department_id', $ticket->department_id)->where('enabled', true)
                ->orderBy('title')->get(['title', 'body']),
            'departments' => $access->canRoute
                ? $access->departments()->where('active', true)->orderBy('name')->get(['id', 'name'])
                : [],
            'agents' => $access->canRoute
                ? $access->agents($ticket->department_id)->orderBy('name')->get(['id', 'name'])
                : [],
            'asOf' => now()->startOfSecond(),
            'stateLabel' => Ticket::STATES[$ticket->state],
            'priorityLabel' => Ticket::PRIORITIES[$ticket->priority],
        ]);
    }

    public function priority(Request $request, Workspace $ws, string $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws, $id) {
            $access = StaffAccess::for($ws, $request->user(), lock: true);
            $ticket = $access->tickets()->lockForUpdate()->findOrFail($id);
            $priorities = array_keys(Ticket::PRIORITIES);
            $input = $request->validate([
                'priority' => ['required', Rule::in($priorities)],
                'from_priority' => ['required', Rule::in($priorities)],
            ]);
            abort_unless($input['from_priority'] === $ticket->priority, 409, 'The priority changed. Reload the ticket.');

            if ($input['priority'] !== $ticket->priority) {
                $ticket->priority = $input['priority'];
                $ticket->save();
                TicketEvents::record($ticket, $request->user(), 'priority_changed', [
                    'from' => $input['from_priority'],
                    'to' => $ticket->priority,
                ]);
            }
        }, attempts: 3);

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', 'Priority saved.');
    }

    public function assign(RouteTicketRequest $request, Workspace $ws, string $id, RouteTicket $action): RedirectResponse
    {
        $action->handle($ws, $request->user(), $id, $request->validated());

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', 'Routing saved.');
    }
}
