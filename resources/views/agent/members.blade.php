<x-layout :title="'Members · '.$workspace->name">
    <a class="back-link" href="{{ route('agent.admin', $workspace->slug) }}">← Workspace settings</a>
    <div class="page-heading"><h1>Workspace members</h1></div>
    @if (session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
    <section class="panel message">
        <h2 class="section-title">Invite a member</h2>
        <form method="post" class="form" action="{{ route('workspace.invite', $workspace->slug) }}">
            @csrf
            <x-field label="Email address" name="email" type="email" required />
            <div class="field">
                <label for="role">Role</label>
                <select id="role" name="role"><option value="member">Agent</option><option value="manager">Manager</option></select>
            </div>
            <button class="button">Create invitation link</button>
        </form>
        @if (session('invitation_url'))
            <label for="invitation-url">Invitation link</label>
            <input class="invitation-input" id="invitation-url" value="{{ session('invitation_url') }}" readonly>
            <p>The link expires in 48 hours and requires the invited, verified email address.</p>
        @endif
    </section>
    <section class="panel message composer">
        <h2 class="section-title">Members</h2>
        @foreach ($members as $member)
            <details class="template-setting">
                <summary>{{ $member->name }} · {{ $member->revoked_at ? 'Revoked' : ((int) $workspace->owner_user_id === (int) $member->id ? 'Owner' : ucfirst($member->role)) }}</summary>
                <p>{{ $member->email }}</p>
                @if (! $member->revoked_at && (int) $workspace->owner_user_id !== (int) $member->id)
                    <form class="form" method="post" action="{{ route('workspace.member', [$workspace->slug, $member->id]) }}">
                        @csrf
                        @method('PATCH')
                        <div class="field">
                            <label for="change-{{ $member->id }}">Membership action</label>
                            <select required id="change-{{ $member->id }}" name="change">
                                <option value="">Choose an action</option>
                                <option value="member">Change role to agent</option>
                                <option value="manager">Change role to manager</option>
                                <option value="revoke">Revoke access</option>
                                <option value="transfer">Transfer ownership</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="password-{{ $member->id }}">Your password (ownership transfer only)</label>
                            <input id="password-{{ $member->id }}" name="current_password" type="password" autocomplete="current-password">
                        </div>
                        <button class="quiet-button">Apply change</button>
                    </form>
                @endif
            </details>
        @endforeach
        {{ $members->links() }}
    </section>
</x-layout>
