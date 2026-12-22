<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_must_sign_in_and_verify_before_opening_a_request(): void
    {
        $site = $this->portal('north');
        $url = route('portal.create', $site->slug);

        $this->get($url)->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Email address');

        Notification::fake();
        $this->post(route('register.store'), [
            'name' => 'New Customer',
            'email' => 'CUSTOMER@example.test',
            'password' => 'a long test password',
            'password_confirmation' => 'a long test password',
        ])->assertRedirect($url);

        $customer = User::where('email', 'customer@example.test')->firstOrFail();
        Notification::assertSentTo($customer, VerifyEmail::class);
        $this->get($url)->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee($customer->email);

        $verificationLink = (new VerifyEmail)->toMail($customer)->actionUrl;
        $this->get($verificationLink)->assertRedirect();
        $this->get($url)->assertOk()->assertSee('General');
    }

    public function test_a_request_is_private_to_its_customer_and_portal(): void
    {
        $site = $this->portal('north');
        $otherSite = $this->portal('south');
        $customer = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($customer)->post(route('portal.store', $site->slug), [
            'department_id' => $site->departments()->firstOrFail()->id,
            'subject' => 'Installation problem',
            'body' => '<script>unsafe</script> Visible message',
            'request_key' => (string) Str::uuid(),
            'customer_id' => $stranger->id,
            'state' => 'closed',
            'visibility' => 'internal',
        ])->assertStatus(303);

        $ticket = $site->tickets()->firstOrFail();
        $this->assertSame($customer->id, (int) $ticket->customer_id);
        $this->assertSame('open', $ticket->state);
        $ticket->messages()->create([
            'workspace_id' => $site->id,
            'author_id' => $site->owner_user_id,
            'visibility' => 'internal',
            'body' => 'Confidential note',
            'request_key' => (string) Str::uuid(),
        ]);

        $url = route('portal.show', [$site->slug, $ticket->reference]);
        $this->get($url)->assertOk()
            ->assertSee('Visible message')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('Confidential note');
        $this->get(route('portal.index', $site->slug))->assertOk()->assertSee('Installation problem');
        $this->get(route('portal.show', [$otherSite->slug, $ticket->reference]))->assertNotFound();
        $this->get(route('portal.index', $otherSite->slug))->assertOk()->assertDontSee('Installation problem');

        $this->actingAs($stranger)->get($url)->assertNotFound()->assertDontSee('Installation problem');
        $this->get(route('portal.index', $site->slug))->assertOk()->assertDontSee('Installation problem');
    }

    public function test_ticket_opening_retries_return_the_original_request(): void
    {
        $site = $this->portal('west');
        $department = $site->departments()->firstOrFail();
        $url = route('portal.store', $site->slug);
        $payload = [
            'department_id' => $department->id,
            'subject' => 'One request',
            'body' => 'The original message',
            'request_key' => (string) Str::uuid(),
        ];

        $this->actingAs(User::factory()->create());
        $this->post($url, $payload)->assertStatus(303);
        $ticket = $site->tickets()->firstOrFail();

        $department->update(['active' => false]);
        $this->post($url, $payload)->assertStatus(303)
            ->assertRedirect(route('portal.show', [$site->slug, $ticket->reference]));

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('ticket_messages', 1);
    }

    public function test_inactive_and_foreign_departments_cannot_receive_requests(): void
    {
        $site = $this->portal('north');
        $otherSite = $this->portal('south');
        $inactive = $site->departments()->create(['name' => 'Paused', 'active' => false]);
        $foreign = $otherSite->departments()->create(['name' => 'External']);
        $this->actingAs(User::factory()->create());

        $this->get(route('portal.create', $site->slug))->assertOk()
            ->assertSee('General')
            ->assertDontSee('Paused')
            ->assertDontSee('External');

        foreach ([$inactive, $foreign] as $department) {
            $this->postJson(route('portal.store', $site->slug), [
                'department_id' => $department->id,
                'subject' => 'One request',
                'body' => 'Hello',
                'request_key' => (string) Str::uuid(),
            ])->assertUnprocessable()->assertJsonValidationErrors('department_id');
        }

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_messages', 0);
    }

    private function portal(string $slug): Workspace
    {
        $owner = User::factory()->create();
        $this->artisan('supportdesk:workspace', [
            'slug' => $slug,
            'name' => ucfirst($slug).' Support',
            'owner-email' => $owner->email,
        ])->assertSuccessful();

        $workspace = Workspace::where('slug', $slug)->firstOrFail();
        $this->assertDatabaseHas('memberships', ['workspace_id' => $workspace->id, 'user_id' => $owner->id]);

        return $workspace;
    }
}
