<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Support\ReplyDeliveries;
use App\Support\StaffAccess;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReplyDeliveryController extends Controller
{
    public function index(Request $request, Workspace $ws, ReplyDeliveries $service): View
    {
        abort_unless(StaffAccess::for($ws, $request->user())->canRoute, 403);
        $deliveries = DB::table('deliveries')->join('tickets', function (JoinClause $join) {
            $join->on('tickets.id', '=', 'deliveries.ticket_id')
                ->on('tickets.workspace_id', '=', 'deliveries.workspace_id');
        })
            ->where('deliveries.workspace_id', $ws->id)
            ->where('kind', 'public_reply')
            ->whereIn('deliveries.state', ['pending', 'sending', 'failed'])
            ->orderByDesc('deliveries.updated_at')
            ->orderByDesc('deliveries.id')
            ->paginate(25, [
                'deliveries.id', 'deliveries.ticket_id', 'deliveries.state', 'deliveries.tries',
                'deliveries.next_try_at', 'deliveries.last_error_code', 'tickets.reference',
            ]);
        $retryable = $service->retryable()
            ->where('workspace_id', $ws->id)
            ->whereIn('id', $deliveries->pluck('id'))
            ->pluck('id')
            ->flip();

        return view('agent.deliveries', ['workspace' => $ws, 'deliveries' => $deliveries, 'retryable' => $retryable]);
    }

    public function retry(Request $request, Workspace $ws, int $delivery, ReplyDeliveries $service): RedirectResponse
    {
        abort_unless(StaffAccess::for($ws, $request->user())->canRoute, 403);
        $input = $request->validate(['tries' => ['required', 'integer', 'min:0']]);
        $result = $service->retry($ws, $request->user(), $delivery, (int) $input['tries']);
        $status = match ($result) {
            true => 'Reply email sent.',
            false => 'The email could not be sent. Check the current delivery status.',
            null => 'The delivery status changed. Review the current list.',
        };

        return redirect()->route('agent.deliveries.index', $ws->slug, 303)->with('status', $status);
    }
}
