<?php

namespace Tests\Feature;

use App\Actions\OpenTicket;
use App\Models\Attachment;
use App\Models\User;
use App\Models\Workspace;
use App\Support\UploadScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_note_file_disappears_for_the_former_department_and_is_never_customer_visible(): void
    {
        [$workspace, $ticket, $owner, $agent, $customer] = $this->fixture();
        Storage::fake('local');
        $scanner = $this->mock(UploadScanner::class);
        $scanner->shouldReceive('available')->andReturnTrue();
        $scanner->shouldReceive('verify')->once();
        $file = UploadedFile::fake()->createWithContent('diagnostic.pdf', "%PDF-1.4\n%%EOF");
        $note = ['request_key' => Str::uuid()->toString(), 'body' => 'Internal diagnosis', 'attachments' => [$file]];

        $this->actingAs($agent)->post(route('agent.note', ['acme', $ticket->id]), $note)->assertStatus(303);
        $attachment = Attachment::firstOrFail();
        $url = route('files.download', $attachment);
        $this->get($url)->assertOk()->assertDownload('diagnostic.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($customer)->get(route('portal.show', ['acme', $ticket->reference]))->assertOk()
            ->assertDontSee('Internal diagnosis')->assertDontSee('diagnostic.pdf');
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount('deliveries', 0);
        $this->assertNull($ticket->fresh()->first_reply_at);
        $this->assertEquals($ticket->last_activity_at, $ticket->fresh()->last_activity_at);

        $department = $workspace->departments()->create(['name' => 'Technical']);
        $this->actingAs($owner)->patch(route('agent.assign', ['acme', $ticket->id]), [
            'routing_version' => 0, 'department_id' => $department->id,
        ])->assertStatus(303);
        $this->actingAs($agent)->get($url)->assertNotFound();
        $this->actingAs($owner)->get($url)->assertDownload('diagnostic.pdf');
    }

    public function test_executable_disguised_as_pdf_and_unscanned_uploads_are_rejected(): void
    {
        [, $ticket, , $agent] = $this->fixture();
        Storage::fake('local');
        $this->actingAs($agent);
        $url = route('agent.note', ['acme', $ticket->id]);
        $bad = UploadedFile::fake()->createWithContent('report.pdf', "#!/bin/sh\necho text");
        $valid = UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n%%EOF");

        foreach ([$bad, $valid] as $file) {
            $this->postJson($url, ['request_key' => Str::uuid()->toString(), 'body' => 'A note', 'attachments' => [$file]])
                ->assertUnprocessable();
        }

        $this->assertDatabaseCount('ticket_messages', 1);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_public_reply_persists_once_and_retries_after_mail_failure(): void
    {
        [, $ticket, , $agent, $customer] = $this->fixture();
        $mail = Mail::partialMock();
        $mail->shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        $url = route('agent.reply', ['acme', $ticket->id]);
        $payload = ['request_key' => Str::uuid()->toString(), 'body' => 'Try signing in again.', 'confirm_public' => '1'];

        $this->actingAs($agent)->post($url, $payload)->assertStatus(303)->assertSessionHas('status', 'Reply saved. Email delivery is pending.');
        $firstReply = $ticket->fresh()->first_reply_at;
        $this->assertNotNull($firstReply);
        $this->post($url, $payload)->assertStatus(303);
        $this->assertDatabaseCount('deliveries', 1);
        $this->assertDatabaseCount('ticket_events', 1);
        $this->assertDatabaseCount('ticket_messages', 2);
        $this->assertDatabaseHas('deliveries', ['state' => 'pending', 'tries' => 1, 'last_error_code' => 'transport']);
        $this->actingAs($customer)->get(route('portal.show', ['acme', $ticket->reference]))->assertOk()->assertSee($payload['body']);
        $this->travel(5)->minutes();
        $mail->shouldReceive('raw')->once()->withArgs(fn ($text) => str_contains($text, $ticket->reference) && ! str_contains($text, $payload['body']));
        $this->artisan('supportdesk:deliveries')->assertSuccessful();
        $this->assertDatabaseHas('deliveries', ['state' => 'sent', 'tries' => 2]);
        $this->assertEquals($firstReply, $ticket->fresh()->first_reply_at);
    }

    public function test_customer_replies_reopen_resolved_tickets_and_closed_tickets_reject_new_replies(): void
    {
        [, $ticket, , $agent, $customer] = $this->fixture();
        $state = route('agent.state', ['acme', $ticket->id]);
        $reply = route('portal.reply', ['acme', $ticket->reference]);
        $this->actingAs($agent)->patch($state, ['from_state' => 'open', 'state' => 'resolved'])->assertStatus(303);
        $this->actingAs($customer)->post($reply, ['request_key' => Str::uuid()->toString(), 'body' => 'The issue persists.'])->assertStatus(303);
        $this->assertSame('open', $ticket->fresh()->state);
        $this->actingAs($agent)->patch($state, ['from_state' => 'open', 'state' => 'resolved'])->assertStatus(303);
        $this->patch($state, ['from_state' => 'resolved', 'state' => 'closed'])->assertStatus(303);
        $this->actingAs($customer)->post($reply, ['request_key' => Str::uuid()->toString(), 'body' => 'Still here.'])->assertConflict();
        $this->assertSame('closed', $ticket->fresh()->state);
        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_workspace_templates_are_manager_controlled_and_visible_only_in_their_department(): void
    {
        [$workspace, $ticket, $owner, $agent] = $this->fixture();
        $template = ['department_id' => $ticket->department_id, 'title' => 'Next steps', 'body' => 'Check for an update.', 'enabled' => '1'];
        $this->actingAs($agent)->post(route('agent.template.create', 'acme'), $template)->assertForbidden();
        $this->actingAs($owner)->post(route('agent.template.create', 'acme'), $template)->assertStatus(303);
        $this->get(route('agent.admin', 'acme'))->assertOk()->assertSee('Average first reply')->assertSee('Next steps');
        $this->actingAs($agent)->get(route('agent.show', ['acme', $ticket->id]))->assertOk()->assertSee('Next steps');
        $id = DB::table('canned_replies')->value('id');
        $this->actingAs($owner)->patch(route('agent.template.update', ['acme', $id]), array_replace($template, ['enabled' => '0']))->assertStatus(303);
        $this->actingAs($agent)->get(route('agent.show', ['acme', $ticket->id]))->assertOk()->assertDontSee('Next steps');
    }

    public function test_manager_retries_email_without_circumventing_workspace_scope_or_active_leases(): void
    {
        [, $ticket, $owner, $agent, $customer] = $this->fixture();
        $this->artisan('supportdesk:workspace', ['slug' => 'elsewhere', 'name' => 'Elsewhere', 'owner-email' => $owner->email])->assertSuccessful();
        $mail = Mail::partialMock();
        $mail->shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        $this->actingAs($agent)->post(route('agent.reply', ['acme', $ticket->id]), [
            'request_key' => Str::uuid()->toString(), 'body' => 'Public message', 'confirm_public' => '1',
        ])->assertStatus(303);

        $id = DB::table('deliveries')->value('id');
        $retry = route('agent.deliveries.retry', ['acme', $id]);
        $list = route('agent.deliveries.index', 'acme');
        $this->get($list)->assertForbidden();
        $this->post($retry, ['tries' => 1])->assertForbidden();
        $this->actingAs($owner)->get($list)->assertOk()
            ->assertSee($ticket->reference)->assertSee('Retry email')
            ->assertDontSee($customer->email)->assertDontSee('Public message');
        $this->post(route('agent.deliveries.retry', ['elsewhere', $id]), ['tries' => 1])->assertNotFound();

        DB::table('deliveries')->where('id', $id)->update([
            'state' => 'sending', 'lease' => Str::uuid()->toString(), 'lease_expires_at' => now()->addMinute(),
        ]);
        $this->post($retry, ['tries' => 1])->assertStatus(303)->assertSessionHas('status', 'The delivery status changed. Review the current list.');
        $this->assertDatabaseHas('deliveries', ['id' => $id, 'state' => 'sending', 'tries' => 1]);

        DB::table('deliveries')->where('id', $id)->update([
            'state' => 'failed', 'last_error_code' => 'transport', 'tries' => 8, 'lease' => null, 'lease_expires_at' => null,
        ]);
        $mail->shouldReceive('raw')->once()->withArgs(fn ($text) => str_contains($text, $ticket->reference));
        $this->post($retry, ['tries' => 8])->assertStatus(303)->assertSessionHas('status', 'Reply email sent.');
        $this->post($retry, ['tries' => 8])->assertStatus(303)->assertSessionHas('status', 'The delivery status changed. Review the current list.');
        $this->assertDatabaseHas('deliveries', ['id' => $id, 'state' => 'sent', 'tries' => 9]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'reply_delivery_retried', 'subject_id' => $id, 'actor_id' => $owner->id]);
        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertDatabaseCount('ticket_messages', 2);
        $this->get($list)->assertOk()->assertDontSee($ticket->reference);
    }

    public function test_retry_refuses_a_recipient_who_no_longer_matches_the_ticket_customer(): void
    {
        [, $ticket, $owner, $agent, $customer] = $this->fixture();
        $mail = Mail::partialMock();
        $mail->shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        $this->actingAs($agent)->post(route('agent.reply', ['acme', $ticket->id]), [
            'request_key' => Str::uuid()->toString(), 'body' => 'Public reply', 'confirm_public' => '1',
        ])->assertStatus(303);
        $customer->forceFill(['email' => 'replacement@example.test'])->save();
        $id = DB::table('deliveries')->value('id');

        $this->actingAs($owner)->post(route('agent.deliveries.retry', ['acme', $id]), ['tries' => 1])
            ->assertStatus(303)->assertSessionHas('status', 'The email could not be sent. Check the current delivery status.');
        $this->assertDatabaseHas('deliveries', ['id' => $id, 'state' => 'failed', 'last_error_code' => 'recipient_unavailable']);
        $this->get(route('agent.deliveries.index', 'acme'))->assertOk()
            ->assertSee('The verified recipient is unavailable.')->assertDontSee('Retry email');
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $this->artisan('supportdesk:workspace', ['slug' => 'acme', 'name' => 'Acme', 'owner-email' => $owner->email])->assertSuccessful();
        $this->artisan('supportdesk:department', ['workspace' => 'acme', 'department' => 'General', '--agent' => $agent->email])->assertSuccessful();
        $workspace = Workspace::firstOrFail();
        $ticket = app(OpenTicket::class)->handle($workspace, $customer, [
            'department_id' => $workspace->departments()->value('id'),
            'subject' => 'Installation', 'body' => 'Help with setup', 'request_key' => Str::uuid()->toString(),
        ]);

        return [$workspace, $ticket, $owner, $agent, $customer];
    }
}
