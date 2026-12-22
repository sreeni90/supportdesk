<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class MembershipController extends Controller
{
    public function index(Request $request, Workspace $ws): View
    {
        $this->owner($request, $ws);
        $members = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('workspace_id', $ws->id)->orderBy('users.name')->paginate(25, [
                'users.id', 'users.email', 'users.name', 'memberships.role', 'memberships.revoked_at',
            ]);

        return view('agent.members', ['workspace' => $ws, 'members' => $members]);
    }

    public function invite(Request $request, Workspace $ws): RedirectResponse
    {
        $url = DB::transaction(function () use ($request, $ws) {
            $this->owner($request, $ws, lock: true);
            $input = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(['member', 'manager'])]]);
            $token = Str::random(64);
            $email = strtolower($input['email']);
            DB::table('invitations')->where('workspace_id', $ws->id)->where('email', $email)->whereNull('accepted_at')->update(['expires_at' => now()]);
            $id = DB::table('invitations')->insertGetId([
                'workspace_id' => $ws->id,
                'email' => $email,
                'role' => $input['role'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(2),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit($ws, $request->user(), 'invitation_created', $id);

            return route('invitation.page').'#'.$token;
        }, attempts: 3);

        return $this->back($ws, 'Invitation created. Share the link privately with the invited member.')->with('invitation_url', $url);
    }

    public function accept(Request $request): RedirectResponse
    {
        $token = $request->input('token');
        abort_unless(is_string($token) && preg_match('/^[a-z0-9]{64}$/iD', $token) === 1, 404);
        $user = $request->user();
        $workspace = DB::transaction(function () use ($user, $token) {
            $invitation = DB::table('invitations')->where('token_hash', hash('sha256', $token))->first();
            abort_unless($invitation, 404);
            $workspace = Workspace::lockForUpdate()->findOrFail($invitation->workspace_id);
            $invitation = DB::table('invitations')->where('id', $invitation->id)
                ->whereNull('accepted_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($invitation && $invitation->email === strtolower($user->email), 404);

            $membership = DB::table('memberships')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $membership || $membership->revoked_at !== null) {
                DB::table('memberships')->updateOrInsert(
                    ['workspace_id' => $workspace->id, 'user_id' => $user->id],
                    fn ($exists) => [
                        'role' => $invitation->role,
                        'active_at' => now(),
                        'revoked_at' => null,
                        'updated_at' => now(),
                        ...($exists ? [] : ['created_at' => now()]),
                    ],
                );
            }
            DB::table('invitations')->where('id', $invitation->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->audit($workspace, $user, 'invitation_accepted', $invitation->id);

            return $workspace;
        }, attempts: 3);

        return redirect()->route('agent.index', $workspace->slug, 303);
    }

    public function member(Request $request, Workspace $ws, string $member): RedirectResponse
    {
        DB::transaction(function () use ($request, $ws, $member) {
            $workspace = $this->owner($request, $ws, lock: true);
            abort_if((int) $member === (int) $workspace->owner_user_id, 403);
            $input = $request->validate(['change' => ['required', Rule::in(['member', 'manager', 'revoke', 'transfer'])]]);
            $membership = StaffAccess::activeMemberships()
                ->where('workspace_id', $ws->id)->where('user_id', $member);
            abort_unless((clone $membership)->lockForUpdate()->first(), 404);

            if ($input['change'] === 'transfer') {
                $request->validate(['current_password' => ['required', 'current_password']]);
                abort_unless(User::whereNotNull('email_verified_at')->find($member), 404);
                $workspace->owner_user_id = (int) $member;
                $workspace->save();
            } elseif ($input['change'] === 'revoke') {
                $membership->update(['revoked_at' => now(), 'updated_at' => now()]);
                DB::table('department_agents')->where('workspace_id', $ws->id)->where('user_id', $member)->delete();
                $ws->tickets()->where('assignee_id', $member)->update([
                    'assignee_id' => null,
                    'routing_version' => DB::raw('routing_version + 1'),
                ]);
                $email = User::findOrFail($member)->email;
                DB::table('invitations')->where('workspace_id', $ws->id)->where('email', $email)->whereNull('accepted_at')->update(['expires_at' => now()]);
            } else {
                $membership->update(['role' => $input['change'], 'updated_at' => now()]);
            }

            $this->audit($ws, $request->user(), 'membership_'.$input['change'], (int) $member);
        }, attempts: 3);

        return $request->input('change') === 'transfer'
            ? redirect()->route('agent.index', $ws->slug, 303)->with('status', 'Workspace ownership transferred.')
            : $this->back($ws, 'Membership updated.');
    }

    public function mail(Request $request, Workspace $ws): RedirectResponse
    {
        abort_unless(StaffAccess::for($ws, $request->user())->canRoute, 403);

        try {
            Mail::raw('This message confirms the SupportDesk mail transport can send a test.', fn ($message) => $message
                ->to($request->user()->email)->subject('SupportDesk mail test'));
        } catch (Throwable) {
            return redirect()->route('agent.admin', $ws->slug, 303)->withErrors(['mail' => 'The mail transport failed. Check the SMTP settings.']);
        }

        return redirect()->route('agent.admin', $ws->slug, 303)->with('status', 'The configured transport accepted the test message.');
    }

    private function owner(Request $request, Workspace $ws, bool $lock = false): Workspace
    {
        $workspace = $lock ? Workspace::lockForUpdate()->findOrFail($ws->id) : $ws;
        StaffAccess::for($workspace, $request->user(), $lock);
        abort_unless((int) $workspace->owner_user_id === $request->user()->id, 403);

        return $workspace;
    }

    private function audit(Workspace $workspace, User $actor, string $event, int $subject): void
    {
        DB::table('activity_logs')->insert([
            'workspace_id' => $workspace->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'subject_id' => $subject,
            'created_at' => now(),
        ]);
    }

    private function back(Workspace $workspace, string $status): RedirectResponse
    {
        return redirect()->route('workspace.members', $workspace->slug, 303)->with('status', $status);
    }
}
