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
