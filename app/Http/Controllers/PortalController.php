<?php

namespace App\Http\Controllers;

use App\Actions\OpenTicket;
use App\Http\Requests\OpenTicketRequest;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\UploadScanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function index(Request $request, Workspace $site): View
    {
        $tickets = $site->tickets()
            ->where('customer_id', $request->user()->id)
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(25, ['reference', 'subject', 'state', 'last_activity_at']);

        return view('portal.index', ['site' => $site, 'tickets' => $tickets]);
    }

    public function create(Workspace $site): View
    {
        Gate::authorize('create', Ticket::class);

        return view('portal.create', [
            'site' => $site,
            'uploads' => app(UploadScanner::class)->available(),
            'departments' => $site->departments()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function store(OpenTicketRequest $request, Workspace $site, OpenTicket $action): RedirectResponse
    {
        $ticket = $action->handle($site, $request->user(), $request->validated());

        return redirect()->route('portal.show', [$site->slug, $ticket->reference], 303);
    }

    public function show(Request $request, Workspace $site, string $ref): View
    {
        $ticket = $site->tickets()
            ->where('customer_id', $request->user()->id)
            ->where('reference', $ref)
            ->firstOrFail(['id', 'customer_id', 'reference', 'subject', 'state', 'created_at']);

        Gate::authorize('view', $ticket);

        return view('portal.show', [
            'site' => $site,
            'ticket' => $ticket,
            'uploads' => app(UploadScanner::class)->available(),
            'messages' => $ticket->messages()->where('visibility', 'public')->orderBy('id')->with('attachments:id,message_id,display_name,scan_state')->get(['id', 'body', 'created_at']),
        ]);
    }
}
