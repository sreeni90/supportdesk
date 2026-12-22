<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceAdminController extends Controller
{
    public function index(Request $request, Workspace $ws): View
    {
        abort_unless(StaffAccess::for($ws, $request->user())->canRoute, 403);
        $departments = $ws->departments()->orderBy('name')->get();
        $replies = DB::table('canned_replies')->where('workspace_id', $ws->id)->orderBy('title')->paginate(25);
        $tickets = $ws->tickets()->getQuery();
        $open = (clone $tickets)->whereIn('state', ['open', 'pending_customer'])->count();
        $samples = (clone $tickets)->whereNotNull('first_reply_at')->count();
        $interval = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%s', first_reply_at) - strftime('%s', created_at)",
            default => 'TIMESTAMPDIFF(SECOND, created_at, first_reply_at)',
        };
        $average = (clone $tickets)->whereNotNull('first_reply_at')->selectRaw("AVG($interval) AS elapsed")->first()->elapsed;
        $pending = DB::table('deliveries')->where('workspace_id', $ws->id)->whereIn('state', ['pending', 'sending', 'failed'])->count();

        return view('agent.admin', compact('ws', 'departments', 'replies', 'open', 'samples', 'average', 'pending'));
    }

    public function department(Request $request, Workspace $ws): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws) {
            $this->authorizeManager($request, $ws);
            $input = $request->validate([
                'name' => ['required', 'string', 'max:120', Rule::unique('departments')->where('workspace_id', $ws->id)],
            ]);
            $ws->departments()->create($input);
        }, attempts: 3);

        return $this->back($ws, 'Department created.');
    }

    public function agent(Request $request, Workspace $ws): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws) {
            $this->authorizeManager($request, $ws);
            $input = $request->validate(['department_id' => ['required', 'integer'], 'email' => ['required', 'email']]);
            $department = $ws->departments()->findOrFail($input['department_id']);
            $member = StaffAccess::activeMemberships()
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('workspace_id', $ws->id)->where('users.email', strtolower($input['email']))
                ->whereNotNull('users.email_verified_at')->lockForUpdate()->first(['memberships.user_id']);
            if (! $member) {
                throw ValidationException::withMessages(['email' => 'Choose a verified member of this workspace.']);
            }
            DB::table('department_agents')->upsert([[
                'workspace_id' => $ws->id,
                'department_id' => $department->id,
                'user_id' => $member->user_id,
            ]], ['workspace_id', 'department_id', 'user_id'], ['user_id']);
        }, attempts: 3);

        return $this->back($ws, 'Agent added to the department.');
    }

    public function template(Request $request, Workspace $ws, ?string $template = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws, $template) {
            $this->authorizeManager($request, $ws);
            $input = $request->validate([
                'department_id' => ['required', 'integer'],
                'title' => ['required', 'string', 'max:120'],
                'body' => ['required', 'string', 'max:10000'],
                'enabled' => ['required', 'boolean'],
            ]);
            $department = $ws->departments()->findOrFail($input['department_id']);
            $query = DB::table('canned_replies')->where('workspace_id', $ws->id);
            if ($template !== null) {
                abort_unless((clone $query)->where('id', $template)->lockForUpdate()->first(), 404);
            }
            $duplicate = (clone $query)->where('department_id', $department->id)->where('title', $input['title'])
                ->when($template !== null, fn ($query) => $query->where('id', '!=', $template))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['title' => 'A reply with that title already exists in this department.']);
            }
            if ($template === null) {
                DB::table('canned_replies')->insert($input + ['workspace_id' => $ws->id, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $query->where('id', $template)->update($input + ['updated_at' => now()]);
            }
        }, attempts: 3);

        return $this->back($ws, 'Canned reply saved.');
    }

    private function authorizeManager(Request $request, Workspace $workspace): void
    {
        abort_unless(StaffAccess::for($workspace, $request->user(), lock: true)->canRoute, 403);
    }

    private function back(Workspace $workspace, string $status): RedirectResponse
    {
        return redirect()->route('agent.admin', $workspace->slug, 303)->with('status', $status);
    }
}
