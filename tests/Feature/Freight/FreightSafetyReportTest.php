<?php

use App\Enums\TicketPriority;
use App\Jobs\SendAdminTelegramAlert;
use App\Models\AdminNotification;
use App\Models\FreightPost;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('records a private freight safety ticket and queues a single admin alert', function () {
    config([
        'services.telegram.token' => 'test-token',
        'queue.default' => 'database',
    ]);
    Queue::fake();

    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101']);
    $account->forceFill(['admin_alerts_mode' => 'urgent', 'admin_alerts_nonce' => 'nonce'])->save();

    $reporter = User::factory()->create();
    $listing = FreightPost::factory()->active()->create();
    $route = route('freight.report', $listing->ulid);
    $payload = ['reason' => 'suspected_fraud', 'details' => 'Private evidence from the reporter.'];

    $this->actingAs($reporter)->post($route, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($route, $payload)->assertRedirect()->assertSessionHasNoErrors();

    $ticket = Ticket::where('freight_report_ulid', $listing->ulid)->sole();
    expect($ticket->user_id)->toBe($reporter->id)
        ->and($ticket->priority)->toBe(TicketPriority::High)
        ->and($ticket->freight_report_reason)->toBe('suspected_fraud')
        ->and($ticket->replies()->count())->toBe(1);

    $alert = AdminNotification::where('type', AdminNotification::TYPE_FREIGHT_SAFETY_REPORT)->sole();
    expect($alert->severity)->toBe(AdminNotification::SEVERITY_WARNING)
        ->and($alert->metadata)->toBe(['ticket_id' => $ticket->id])
        ->and($alert->message)->not->toContain($payload['details']);

    Queue::assertPushed(SendAdminTelegramAlert::class, fn (SendAdminTelegramAlert $job) => $job->accountId === $account->id && $job->alertId === $alert->id);
    Queue::assertPushed(SendAdminTelegramAlert::class, 1);

    $this->get(route('settings.tickets.show', $ticket))->assertOk();
    $this->actingAs($listing->user)->get(route('settings.tickets.show', $ticket))->assertForbidden();
    $this->get(route('admin.tickets.show', $ticket))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.tickets.show', $ticket))->assertOk();
});

it('rejects reports from guests and listing owners', function () {
    $listing = FreightPost::factory()->active()->create();
    $payload = ['reason' => 'other', 'details' => 'A private safety concern.'];

    $this->post(route('freight.report', $listing->ulid), $payload)->assertRedirect(route('login'));
    $this->actingAs($listing->user)
        ->post(route('freight.report', $listing->ulid), $payload)->assertForbidden();

    expect(Ticket::count())->toBe(0)
        ->and(AdminNotification::where('type', AdminNotification::TYPE_FREIGHT_SAFETY_REPORT)->exists())->toBeFalse();
});

it('rejects reports for listings that are not visible', function () {
    $reporter = User::factory()->create();
    $hidden = FreightPost::factory()->active()->create(['hidden_at' => now()]);
    $draft = FreightPost::factory()->draft()->create();
    $payload = ['reason' => 'other', 'details' => 'A private safety concern.'];

    $this->actingAs($reporter);
    foreach ([$hidden, $draft] as $listing) {
        $this->post(route('freight.report', $listing->ulid), $payload)->assertNotFound();
    }

    expect(Ticket::count())->toBe(0)
        ->and(AdminNotification::where('type', AdminNotification::TYPE_FREIGHT_SAFETY_REPORT)->exists())->toBeFalse();
});

it('validates report reasons and details', function () {
    $listing = FreightPost::factory()->active()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('freight.report', $listing->ulid), [
            'reason' => 'invalid',
            'details' => 'short',
        ])->assertSessionHasErrors(['reason', 'details']);

    expect(Ticket::count())->toBe(0);
});
