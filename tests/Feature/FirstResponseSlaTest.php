<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class FirstResponseSlaTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_settings_snapshot_opening_priority_and_deadline(): void
    {
        [$workspace, $owner, $agent, $customer] = $this->workspace();
        $general = $workspace->departments()->firstOrFail();
        $other = $workspace->departments()->create(['name' => 'Technical']);
        $settings = route('agent.sla.update', [$workspace->slug, $general->id]);
        $report = route('agent.sla.index', $workspace->slug);
        $this->freezeSecond();

        $before = $this->open($workspace, $customer, $general->id, 'Already open');
        $this->assertNull($before->first_reply_due_at);
        $this->actingAs($agent)->get($report)->assertForbidden();
        $this->patchJson($settings, ['opening_priority' => 'normal', 'hours' => ['normal' => 1]])->assertForbidden();
        $this->actingAs($owner)->get($report)->assertOk()->assertSee('First-response SLAs');
        $this->patchJson($settings, ['opening_priority' => 'high', 'hours' => ['high' => 721]])
            ->assertUnprocessable()->assertJsonValidationErrors('hours.high');
        $this->patch($settings, ['opening_priority' => 'high', 'hours' => ['high' => 2]])->assertStatus(303);

        $ticket = $this->open($workspace, $customer, $general->id, 'Tracked request');
        $this->assertSame('high', $ticket->priority);
        $this->assertEquals($ticket->created_at->copy()->addHours(2), $ticket->first_reply_due_at);
        $this->assertEquals($general->id, $ticket->sla_department_id);

        $this->actingAs($owner)->patch($settings, ['opening_priority' => 'urgent', 'hours' => ['urgent' => 1]])->assertStatus(303);
        $this->patch(route('agent.assign', [$workspace->slug, $ticket->id]), ['department_id' => $other->id, 'routing_version' => 0])->assertStatus(303);
        $this->patch(route('agent.priority', [$workspace->slug, $ticket->id]), ['from_priority' => 'high', 'priority' => 'low'])->assertStatus(303);
        $this->assertEquals($ticket->first_reply_due_at, $ticket->fresh()->first_reply_due_at);
        $this->assertEquals($general->id, $ticket->fresh()->sla_department_id);
        $this->assertNull($before->fresh()->first_reply_due_at);

        $next = $this->open($workspace, $customer, $general->id, 'Next request');
        $this->assertSame('urgent', $next->priority);
        $this->assertEquals($next->created_at->copy()->addHour(), $next->first_reply_due_at);
        $this->get(route('portal.show', [$workspace->slug, $next->reference]))->assertOk()->assertDontSee('First-response deadline');

        $this->actingAs($owner)->get($report)->assertOk()->assertViewHas('byDepartment', function ($report) use ($general, $other) {
            return (int) $report[$general->id]->awaiting === 2 && ! $report->has($other->id);
        });
    }

    public function test_future_exact_overdue_and_transferred_tickets_in_the_agent_queue(): void
    {
        [$workspace, $owner, $agent, $customer] = $this->workspace();
        $general = $workspace->departments()->firstOrFail();
        $technical = $workspace->departments()->create(['name' => 'Technical']);
        $agent = User::factory()->create();
        $this->artisan('supportdesk:department', ['workspace' => $workspace->slug, 'department' => 'Technical', '--agent' => $agent->email])->assertSuccessful();
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $past = $this->open($workspace, $customer, $general->id, 'Past deadline');
        $exact = $this->open($workspace, $customer, $general->id, 'Exact deadline');
        $soon = $this->open($workspace, $customer, $general->id, 'One hour away');
        $later = $this->open($workspace, $customer, $general->id, 'Later deadline');
        foreach ([$past->id => '09:59:59', $exact->id => '10:00:00', $soon->id => '11:00:00', $later->id => '11:00:01'] as $id => $time) {
            Ticket::findOrFail($id)->forceFill(['first_reply_due_at' => '2027-01-10 '.$time, 'sla_department_id' => $general->id])->save();
        }

        $queue = route('agent.index', $workspace->slug);
        $this->actingAs($agent)->get($queue.'?sla=overdue')->assertOk()->assertSee('0 tickets')->assertDontSee($past->subject);
        $this->actingAs($owner)->patch(route('agent.assign', [$workspace->slug, $past->id]), [
            'department_id' => $technical->id, 'routing_version' => 0,
        ])->assertStatus(303);
        $this->actingAs($agent)->get($queue.'?sla=overdue')->assertOk()->assertSee($past->subject)->assertDontSee($exact->subject);
        $this->actingAs($owner)->get($queue.'?sla=due_soon&sort=deadline')->assertOk()
            ->assertSeeInOrder([$exact->subject, $soon->subject])->assertDontSee($past->subject)->assertDontSee($later->subject);
    }

    public function test_report_counts_public_replies_at_the_boundary_and_preserves_reopened_history(): void
    {
        [$workspace, $owner, , $customer] = $this->workspace();
        $department = $workspace->departments()->firstOrFail();
        $this->travelTo(Carbon::parse('2027-01-10 09:00:00'));
        $this->actingAs($owner)->patch(route('agent.sla.update', [$workspace->slug, $department->id]), [
            'opening_priority' => 'normal', 'hours' => ['normal' => 1],
        ])->assertStatus(303);

        $onTime = $this->open($workspace, $customer, $department->id, 'Exact reply');
        $late = $this->open($workspace, $customer, $department->id, 'Late reply');
        $waiting = $this->open($workspace, $customer, $department->id, 'Waiting');
        $resolved = $this->open($workspace, $customer, $department->id, 'Resolved without reply');
        $report = route('agent.sla.index', $workspace->slug);
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $this->actingAs($owner)->post(route('agent.note', [$workspace->slug, $waiting->id]), [
            'request_key' => Str::uuid()->toString(), 'body' => 'An internal note',
        ])->assertStatus(303);
        $this->assertNull($waiting->fresh()->first_reply_at);
        $this->post(route('agent.reply', [$workspace->slug, $onTime->id]), [
            'request_key' => Str::uuid()->toString(), 'body' => 'Public reply at the deadline', 'confirm_public' => '1',
        ])->assertStatus(303);

        $this->travel(1)->seconds();
        $this->post(route('agent.reply', [$workspace->slug, $late->id]), [
            'request_key' => Str::uuid()->toString(), 'body' => 'Public reply after the deadline', 'confirm_public' => '1',
        ])->assertStatus(303);
        foreach ([$resolved, $onTime] as $ticket) {
            $this->patch(route('agent.state', [$workspace->slug, $ticket->id]), ['from_state' => 'open', 'state' => 'resolved'])->assertStatus(303);
        }
        $this->get($report)->assertOk()->assertViewHas('summary', fn ($result) => (int) $result->on_time === 1 && (int) $result->late === 1 && (int) $result->overdue === 1 && (int) $result->ended === 1
        );

        foreach ([$resolved, $onTime] as $ticket) {
            $this->actingAs($customer)->post(route('portal.reply', [$workspace->slug, $ticket->reference]), [
                'request_key' => Str::uuid()->toString(), 'body' => 'Please reopen this ticket',
            ])->assertStatus(303);
        }
        $this->assertEquals($onTime->first_reply_due_at, $onTime->fresh()->first_reply_at);
        $this->assertNull($resolved->fresh()->first_reply_at);
        $this->actingAs($owner)->get($report)->assertOk()->assertViewHas('summary', fn ($result) => (int) $result->on_time === 1 && (int) $result->late === 1 && (int) $result->overdue === 2 && (int) $result->ended === 0
        );
    }

    private function workspace(): array
    {
        $owner = User::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $this->artisan('supportdesk:workspace', ['slug' => 'acme', 'name' => 'Acme', 'owner-email' => $owner->email])->assertSuccessful();
        $this->artisan('supportdesk:department', ['workspace' => 'acme', 'department' => 'General', '--agent' => $agent->email])->assertSuccessful();

        return [Workspace::where('slug', 'acme')->firstOrFail(), $owner, $agent, $customer];
    }

    private function open(Workspace $workspace, User $customer, int $department, string $subject): Ticket
    {
        $this->actingAs($customer)->post(route('portal.store', $workspace->slug), [
            'request_key' => Str::uuid()->toString(), 'department_id' => $department, 'subject' => $subject, 'body' => 'Help with setup',
        ])->assertStatus(303);

        return $workspace->tickets()->where('subject', $subject)->firstOrFail();
    }
}
