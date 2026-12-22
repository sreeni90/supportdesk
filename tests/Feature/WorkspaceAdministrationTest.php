<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspaceAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_is_bound_to_email_single_use_and_revocable(): void
    {
        $owner = User::factory()->create();
        $candidate = User::factory()->create();
        $other = User::factory()->create();
        $this->artisan('supportdesk:workspace', ['slug' => 'test', 'name' => 'Test', 'owner-email' => $owner->email])->assertSuccessful();
        $workspace = Workspace::where('slug', 'test')->firstOrFail();
        $queue = route('agent.index', 'test');
        $this->actingAs($owner)->post(route('workspace.invite', 'test'), ['email' => $candidate->email, 'role' => 'member'])->assertStatus(303);
        $link = session('invitation_url');
        $token = parse_url($link, PHP_URL_FRAGMENT);
        $this->assertDatabaseHas('invitations', ['token_hash' => hash('sha256', $token)]);

        $this->actingAs($other)->post(route('invitation.accept'), ['token' => $token])->assertNotFound();
        $this->actingAs($candidate)->post(route('invitation.accept'), ['token' => $token])->assertStatus(303)->assertRedirect($queue);
        $this->post(route('invitation.accept'), ['token' => $token])->assertNotFound();
        $this->get($queue)->assertOk();
        $this->actingAs($owner)->patch(route('workspace.member', ['test', $candidate->id]), ['change' => 'revoke'])->assertStatus(303);
        $this->assertNotNull(DB::table('memberships')->where('workspace_id', $workspace->id)->where('user_id', $candidate->id)->value('revoked_at'));
        $this->actingAs($candidate)->get($queue)->assertNotFound();
    }

    public function test_transfer_requires_owner_password_and_changes_who_can_manage_members(): void
    {
        $owner = User::factory()->create();
        $successor = User::factory()->create();
        $this->artisan('supportdesk:workspace', ['slug' => 'test', 'name' => 'Test', 'owner-email' => $owner->email])->assertSuccessful();
        $this->artisan('supportdesk:department', ['workspace' => 'test', 'department' => 'General', '--agent' => $successor->email])->assertSuccessful();
        $url = route('workspace.member', ['test', $successor->id]);

        $this->actingAs($owner)->patchJson($url, ['change' => 'transfer', 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->patch($url, ['change' => 'transfer', 'current_password' => 'password'])->assertStatus(303);
        $this->get(route('workspace.members', 'test'))->assertForbidden();
        $this->actingAs($successor)->get(route('workspace.members', 'test'))->assertOk()->assertSee('Owner');
    }

    public function test_installer_is_closed_when_the_application_already_has_a_key(): void
    {
        $this->get('https://localhost/install')->assertNotFound();
        $this->post('https://localhost/install', ['setup_secret' => str_repeat('a', 64)])->assertNotFound();
    }
}
