<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\FirstResponseSla;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FirstResponseController extends Controller
{
    public function index(Request $request, Workspace $ws): View
    {
        abort_unless(StaffAccess::for($ws, $request->user())->canRoute, 403);

        $asOf = now()->startOfSecond();
        $tracked = $ws->tickets()->whereNotNull('first_reply_due_at');
        $summary = (clone $tracked)->selectRaw($this->counts(), [
            ...FirstResponseSla::ACTIVE_STATES, $asOf,
            ...FirstResponseSla::ACTIVE_STATES, $asOf,
            ...FirstResponseSla::ACTIVE_STATES,
        ])->first();

        $departments = $ws->departments()->orderBy('name')->paginate(25);
        $byDepartment = $tracked->whereIn('sla_department_id', $departments->pluck('id'))
            ->select('sla_department_id')->selectRaw($this->counts(), [
                ...FirstResponseSla::ACTIVE_STATES, $asOf,
                ...FirstResponseSla::ACTIVE_STATES, $asOf,
                ...FirstResponseSla::ACTIVE_STATES,
            ])->groupBy('sla_department_id')->get()->keyBy('sla_department_id');

        return view('agent.first-response', [
            'workspace' => $ws,
            'priorities' => Ticket::PRIORITIES,
            'summary' => $summary,
            'departments' => $departments,
            'byDepartment' => $byDepartment,
        ]);
    }

    public function update(Request $request, Workspace $ws, string $department): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws, $department) {
            abort_unless(StaffAccess::for($ws, $request->user(), lock: true)->canRoute, 403);
            $record = $ws->departments()->lockForUpdate()->findOrFail($department);
            $input = $request->validate([
                'opening_priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
                'hours' => ['sometimes', 'array:'.implode(',', array_keys(Ticket::PRIORITIES))],
                'hours.*' => ['nullable', 'integer', 'between:1,720'],
            ]);

            $hours = [];
            foreach (Ticket::PRIORITIES as $value => $label) {
                if (isset($input['hours'][$value])) {
                    $hours[$value] = (int) $input['hours'][$value];
                }
            }

            $record->opening_priority = $input['opening_priority'];
            $record->first_response_hours = $hours ?: null;

            if ($record->isDirty()) {
                $record->save();
                DB::table('activity_logs')->insert([
                    'workspace_id' => $ws->id,
                    'actor_id' => $request->user()->id,
                    'event' => 'first_response_target_updated',
                    'subject_id' => $record->id,
                    'created_at' => now(),
                ]);
            }
        }, attempts: 3);

        return redirect()->route('agent.sla.index', $ws->slug, 303)->with('status', 'First-response targets saved.');
    }

    private function counts(): string
    {
        return '
            COUNT(CASE WHEN first_reply_at <= first_reply_due_at THEN 1 END) AS on_time,
            COUNT(CASE WHEN first_reply_at > first_reply_due_at THEN 1 END) AS late,
            COUNT(CASE WHEN first_reply_at IS NULL AND state IN (?, ?) AND first_reply_due_at < ? THEN 1 END) AS overdue,
            COUNT(CASE WHEN first_reply_at IS NULL AND state IN (?, ?) AND first_reply_due_at >= ? THEN 1 END) AS awaiting,
            COUNT(CASE WHEN first_reply_at IS NULL AND state NOT IN (?, ?) THEN 1 END) AS ended
        ';
    }
}
