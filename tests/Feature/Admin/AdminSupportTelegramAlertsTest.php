<?php

use App\Enums\TicketStatus;
use App\Jobs\SendAdminTelegramAlert;
use App\Models\AdminNotification;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'services.telegram.token' => 'test-token',
        'queue.default' => 'database',
    ]);

    Queue::fake();
});

it('queues a private support alert when a customer creates a ticket', function () {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101']);
    $account->forceFill(['admin_alerts_mode' => 'urgent', 'admin_alerts_nonce' => 'nonce'])->save();

    $customer = User::factory()->create();

    $this->actingAs($customer)->post(route('settings.tickets.store'), [
        'subject' => 'Private billing issue',
        'content' => 'Private customer message.',
        'priority' => 'urgent',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $ticket = Ticket::sole();
    $alert = AdminNotification::where('type', AdminNotification::TYPE_SUPPORT_TICKET_CREATED)->sole();

    expect($alert->severity)->toBe(AdminNotification::SEVERITY_WARNING)
        ->and($alert->metadata)->toBe(['ticket_id' => $ticket->id, 'priority' => 'urgent'])
        ->and($alert->message)->not->toContain('Private customer message.')
        ->and($alert->title)->not->toContain('Private billing issue')
        ->and($ticket->replies()->count())->toBe(1);

    Queue::assertPushed(SendAdminTelegramAlert::class, fn (SendAdminTelegramAlert $job) => $job->accountId === $account->id && $job->alertId === $alert->id);
    Queue::assertPushed(SendAdminTelegramAlert::class, 1);
});

it('classifies customer reply alerts by ticket priority', function (string $priority, string $severity) {
    $customer = User::factory()->create();
    $ticket = Ticket::factory()->create([
        'user_id' => $customer->id,
        'status' => 'in_progress',
        'priority' => $priority,
    ]);

    $this->actingAs($customer)->post(route('settings.tickets.reply.store', $ticket), [
        'content' => 'Private follow-up.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $alert = AdminNotification::where('type', AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY)->sole();

    expect($alert->severity)->toBe($severity)
        ->and($alert->metadata)->toBe(['ticket_id' => $ticket->id, 'priority' => $priority]);
})->with([
    ['low', AdminNotification::SEVERITY_INFO],
    ['normal', AdminNotification::SEVERITY_INFO],
    ['high', AdminNotification::SEVERITY_WARNING],
    ['urgent', AdminNotification::SEVERITY_WARNING],
]);

it('creates only a reopened alert when a reply reopens a resolved ticket', function () {
    $customer = User::factory()->create();
    $ticket = Ticket::factory()->create(['user_id' => $customer->id, 'status' => 'resolved']);

    $this->actingAs($customer)->post(route('settings.tickets.reply.store', $ticket), [
        'content' => 'The issue is back.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and(AdminNotification::where('type', AdminNotification::TYPE_SUPPORT_TICKET_REOPENED)->count())->toBe(1)
        ->and(AdminNotification::where('type', AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY)->exists())->toBeFalse();
});

it('does not duplicate an explicit reopen alert on a repeated request', function () {
    $customer = User::factory()->create();
    $ticket = Ticket::factory()->create(['user_id' => $customer->id, 'status' => 'closed']);

    $this->actingAs($customer)->post(route('settings.tickets.reopen', $ticket))->assertRedirect();
    $this->post(route('settings.tickets.reopen', $ticket))->assertRedirect();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and(AdminNotification::where('type', AdminNotification::TYPE_SUPPORT_TICKET_REOPENED)->count())->toBe(1);
});

it('does not alert administrators about their own replies or unauthorized customer updates', function () {
    $ticket = Ticket::factory()->create(['status' => 'open']);
    $admin = User::factory()->create(['is_superadmin' => true]);
    $other = User::factory()->create();

    $this->actingAs($other)->post(route('settings.tickets.reply.store', $ticket), [
        'content' => 'Unauthorized reply.',
    ])->assertForbidden();

    $this->post(route('settings.tickets.reopen', $ticket))->assertForbidden();

    $this->actingAs($admin)->post(route('admin.tickets.reply.store', $ticket), [
        'content' => 'Admin response.',
    ])->assertRedirect();

    expect(AdminNotification::whereIn('type', [
        AdminNotification::TYPE_SUPPORT_TICKET_CREATED,
        AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY,
        AdminNotification::TYPE_SUPPORT_TICKET_REOPENED,
    ])->exists())->toBeFalse();

    Queue::assertNotPushed(SendAdminTelegramAlert::class);
});
