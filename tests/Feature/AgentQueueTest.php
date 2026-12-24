<?php

namespace Tests\Feature;

use App\Actions\OpenTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_queue_and_filters_are_scoped_before_counting(): void
    {
        $owner = User::factory()->create();
        $agent = User::factory()->create(['name' => 'Billing Agent']);
        $otherAgent = User::factory()->create(['name' => 'Secret Agent']);
        $customer = User::factory()->create();
        $workspace = $this->workspace($owner, 'acme');
        $otherWorkspace = $this->workspace($owner, 'other');
        $billing = $this->department($workspace, 'Billing', $agent);
        $private = $this->department($workspace, 'Private', $otherAgent);
        $elsewhere = $this->department($otherWorkspace, 'Billing', $otherAgent);
        $visible = $this->ticket($workspace, $customer, $billing, 'Billing request');
        $assigned = $this->ticket($workspace, $customer, $billing, 'Assigned request');
        $assigned->forceFill(['assignee_id' => $agent->id, 'priority' => 'high', 'state' => 'pending_customer'])->save();
        $hidden = $this->ticket($workspace, $customer, $private, 'Hidden request');
        $foreign = $this->ticket($otherWorkspace, $customer, $elsewhere, 'Foreign request');
        $queue = route('agent.index', 'acme');

        $this->actingAs($agent)->get(route('home'))->assertOk()->assertSee($queue);
        $this->get($queue)->assertOk()
            ->assertSee('2 tickets')
            ->assertSee('1 unassigned')
            ->assertSee('Billing request')
            ->assertSee('Assigned request')
            ->assertDontSee('Private')
            ->assertDontSee('Secret Agent')
            ->assertDontSee('Hidden request')
            ->assertDontSee('Foreign request');
        $this->get($queue.'?department='.$private)->assertOk()->assertSee('0 tickets')->assertDontSee('Hidden request');
        $this->get($queue.'?assignee=unassigned')->assertOk()->assertSee('Billing request')->assertDontSee('Assigned request');
        $this->get($queue.'?state=pending_customer&priority=high&assignee='.$agent->id)
            ->assertOk()->assertSee('Assigned request')->assertDontSee('Billing request');
        $this->get(route('agent.show', ['acme', $visible->id]))->assertOk();
        $this->get(route('agent.show', ['acme', $hidden->id]))->assertNotFound();
        $this->get(route('agent.show', ['acme', $foreign->id]))->assertNotFound();
        $this->get(route('agent.index', 'other'))->assertNotFound();
        $this->patchJson(route('agent.assign', ['acme', $visible->id]), [
            'department_id' => $billing,
            'routing_version' => 0,
        ])->assertForbidden();
        $this->patchJson(route('agent.assign', ['acme', $hidden->id]), [
            'department_id' => $billing,
            'routing_version' => 0,
        ])->assertNotFound();

        DB::table('memberships')->where('workspace_id', $workspace->id)->where('user_id', $agent->id)->update(['revoked_at' => now()]);
        $this->get($queue)->assertNotFound();
        $this->get(route('agent.show', ['acme', $visible->id]))->assertNotFound();
        $this->actingAs($customer)->get($queue)->assertNotFound();
    }

    public function test_manager_reroutes_tickets_and_the_old_department_loses_access(): void
    {
        $owner = User::factory()->create();
        $billingAgent = User::factory()->create(['name' => 'Billing Agent']);
        $technicalAgent = User::factory()->create(['name' => 'Technical Agent']);
        $customer = User::factory()->create();
        $workspace = $this->workspace($owner, 'acme');
        $billing = $this->department($workspace, 'Billing', $billingAgent);
        $technical = $this->department($workspace, 'Technical', $technicalAgent);
        $ticket = $this->ticket($workspace, $customer, $billing, 'Trouble logging in');
        $ticket->forceFill(['assignee_id' => $billingAgent->id])->save();
        $ticket->messages()->create([
            'workspace_id' => $workspace->id,
            'author_id' => $billingAgent->id,
            'visibility' => 'internal',
            'body' => 'Staff diagnosis',
            'request_key' => (string) Str::uuid(),
        ]);

        $show = route('agent.show', ['acme', $ticket->id]);
        $assign = route('agent.assign', ['acme', $ticket->id]);
        $this->actingAs($billingAgent)->get($show)->assertOk()->assertSee('Staff diagnosis')->assertDontSee('Save department');
        $this->actingAs($technicalAgent)->get($show)->assertNotFound();
        $this->actingAs($owner)->get($show)->assertOk()->assertSee('Save department')->assertSee('Technical');
        $this->patch($assign, ['department_id' => $technical, 'routing_version' => 0])->assertStatus(303)->assertRedirect($show);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'department_id' => $technical, 'assignee_id' => null, 'routing_version' => 1]);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'actor_id' => $owner->id, 'event' => 'routing_changed']);
        $this->assertDatabaseCount('ticket_events', 1);
        $this->patchJson($assign, [
            'department_id' => $billing,
            'routing_version' => 0,
        ])->assertConflict();
        $this->patch($assign, [
            'department_id' => $technical,
            'assignee_id' => $technicalAgent->id,
            'routing_version' => 1,
        ])->assertStatus(303);
        $this->patch($assign, [
            'department_id' => $technical,
            'assignee_id' => $technicalAgent->id,
            'routing_version' => 2,
        ])->assertStatus(303);

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'assignee_id' => $technicalAgent->id, 'state' => 'open', 'routing_version' => 2]);
        $this->assertDatabaseCount('ticket_events', 2);
        $this->actingAs($billingAgent)->get($show)->assertNotFound();
        $this->actingAs($technicalAgent)->get($show)->assertOk()->assertSee('Technical Agent');
        $this->actingAs($customer)->get(route('portal.show', ['acme', $ticket->reference]))->assertOk()
            ->assertDontSee('Staff diagnosis')->assertDontSee('Technical Agent');
    }

    public function test_invalid_departments_and_ineligible_agents_cannot_be_assigned(): void
    {
        $manager = User::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $workspace = $this->workspace($manager, 'acme');
        $otherWorkspace = $this->workspace($manager, 'other');
        $general = $this->department($workspace, 'General');
        $technical = $this->department($workspace, 'Technical', $agent);
        $foreign = $this->department($otherWorkspace, 'General', $agent);
        $inactive = $workspace->departments()->create(['name' => 'Inactive', 'active' => false])->id;
        $ticket = $this->ticket($workspace, $customer, $general, 'Ticket');
        $assign = route('agent.assign', ['acme', $ticket->id]);
        $this->actingAs($manager);

        foreach ([$foreign, $inactive] as $department) {
            $this->patchJson($assign, ['department_id' => $department, 'routing_version' => 0])
                ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        }

        $this->patchJson($assign, ['department_id' => $general, 'assignee_id' => $agent->id, 'routing_version' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('assignee_id');

        DB::table('memberships')->where('workspace_id', $workspace->id)->where('user_id', $agent->id)->update(['revoked_at' => now()]);
        $this->patchJson($assign, ['department_id' => $technical, 'assignee_id' => $agent->id, 'routing_version' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('assignee_id');

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'department_id' => $general, 'assignee_id' => null, 'routing_version' => 0]);
        $this->assertDatabaseCount('ticket_events', 0);
    }

    public function test_queue_search_is_literal_and_scoped_and_can_sort_by_priority(): void
    {
        $owner = User::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $workspace = $this->workspace($owner, 'acme');
        $billing = $this->department($workspace, 'Billing', $agent);
        $private = $this->department($workspace, 'Private');
        $oldest = $this->ticket($workspace, $customer, $billing, 'Billing setup');
        $high = $this->ticket($workspace, $customer, $billing, 'Billing at 100%');
        $high->forceFill(['assignee_id' => $agent->id, 'priority' => 'urgent'])->save();
        $hidden = $this->ticket($workspace, $customer, $private, 'Billing in another department');
        $queue = route('agent.index', 'acme');

        $this->actingAs($agent)->get($queue.'?q=Billing&sort=priority')->assertOk()
            ->assertSeeInOrder(['Billing at 100%', 'Billing setup'])
            ->assertSee('2 tickets')->assertDontSee($hidden->subject);
        $this->get($queue.'?q=Billing&sort=oldest')->assertOk()
            ->assertSeeInOrder([$oldest->subject, $high->subject]);
        $this->get($queue.'?q=Billing&assignee=me')->assertOk()
            ->assertSee($high->subject)->assertDontSee($oldest->subject);
        $this->get($queue.'?q=%25')->assertOk()
            ->assertSee($high->subject)->assertDontSee($oldest->subject)->assertSee('1 ticket');
        $this->get($queue.'?q='.strtolower($high->reference))->assertOk()->assertSee($high->subject);
        $this->get($queue.'?q='.$hidden->reference)->assertOk()->assertSee('0 tickets');
    }

    public function test_scoped_agent_can_update_priority_without_touching_customer_activity(): void
    {
        $owner = User::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $workspace = $this->workspace($owner, 'acme');
        $billing = $this->department($workspace, 'Billing', $agent);
        $private = $this->department($workspace, 'Private');
        $ticket = $this->ticket($workspace, $customer, $billing, 'Billing request');
        $hidden = $this->ticket($workspace, $customer, $private, 'Hidden request');
        $url = route('agent.priority', ['acme', $ticket->id]);
        $this->travel(1)->minutes();

        $this->actingAs($agent)->patch($url, ['from_priority' => 'normal', 'priority' => 'high'])
            ->assertStatus(303)->assertSessionHas('status', 'Priority saved.');
        $this->patchJson($url, ['from_priority' => 'normal', 'priority' => 'low'])->assertConflict();
        $this->patchJson(route('agent.priority', ['acme', $hidden->id]), ['from_priority' => 'normal', 'priority' => 'urgent'])
            ->assertNotFound();
        $this->actingAs($customer)->patchJson($url, ['from_priority' => 'high', 'priority' => 'urgent'])->assertNotFound();
        $this->assertSame('high', $ticket->fresh()->priority);
        $this->assertEquals($ticket->last_activity_at, $ticket->fresh()->last_activity_at);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'actor_id' => $agent->id, 'event' => 'priority_changed']);
        $this->assertDatabaseCount('ticket_events', 1);
        $this->assertDatabaseCount('deliveries', 0);
    }

    private function workspace(User $owner, string $slug): Workspace
    {
        $this->artisan('supportdesk:workspace', ['slug' => $slug, 'name' => ucfirst($slug).' Support', 'owner-email' => $owner->email])
            ->assertSuccessful();

        return Workspace::where('slug', $slug)->firstOrFail();
    }

    private function department(Workspace $workspace, string $name, ?User $agent = null): int
    {
        $args = ['workspace' => $workspace->slug, 'department' => $name];
        if ($agent) {
            $args['--agent'] = $agent->email;
        }
        $this->artisan('supportdesk:department', $args)->assertSuccessful();

        return $workspace->departments()->where('name', $name)->value('id');
    }

    private function ticket(Workspace $workspace, User $customer, int $department, string $subject): Ticket
    {
        return app(OpenTicket::class)->handle($workspace, $customer, [
            'department_id' => $department,
            'request_key' => (string) Str::uuid(),
            'subject' => $subject,
            'body' => 'Opening message.',
        ]);
    }
}
