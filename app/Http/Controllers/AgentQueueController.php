<?php

namespace App\Http\Controllers;

use App\Actions\RouteTicket;
use App\Http\Requests\RouteTicketRequest;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\StaffAccess;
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
            'assignee' => ['nullable', 'regex:/^(?:unassigned|[1-9][0-9]{0,17})$/D'],
            'priority' => ['nullable', Rule::in(array_keys(Ticket::PRIORITIES))],
            'state' => ['nullable', Rule::in(array_keys(Ticket::STATES))],
        ]);

        $queue = $access->tickets()
            ->when($filters['department'] ?? null, fn ($query, $id) => $query->where('department_id', $id))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->when($filters['state'] ?? null, fn ($query, $state) => $query->where('state', $state));

        $assignee = $filters['assignee'] ?? null;
        $tickets = (clone $queue)
            ->when($assignee === 'unassigned', fn ($query) => $query->whereNull('assignee_id'))
            ->when($assignee && $assignee !== 'unassigned', fn ($query) => $query
                ->where('assignee_id', $assignee)
                ->whereIn('assignee_id', $access->agents()->select('users.id')))
            ->with(['department:id,name', 'assignee:id,name'])
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->appends($filters);

        return view('agent.index', [
            'workspace' => $ws,
            'tickets' => $tickets,
            'canRoute' => $access->canRoute,
            'unassignedCount' => $queue->whereNull('assignee_id')->count(),
            'filters' => $filters,
            'departments' => $access->departments()->orderBy('name')->get(['id', 'name']),
            'agents' => $access->agents()->orderBy('name')->get(['id', 'name']),
            'states' => Ticket::STATES,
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
            'stateLabel' => Ticket::STATES[$ticket->state],
            'priorityLabel' => Ticket::PRIORITIES[$ticket->priority],
        ]);
    }

    public function assign(RouteTicketRequest $request, Workspace $ws, string $id, RouteTicket $action): RedirectResponse
    {
        $action->handle($ws, $request->user(), $id, $request->validated());

        return redirect()->route('agent.show', [$ws->slug, $id], 303)->with('status', 'Routing saved.');
    }
}
