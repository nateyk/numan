<?php

use App\Jobs\SendAdminTelegramAlert;
use App\Models\AdminNotification;
use App\Models\User;
use App\Notifications\AdminTelegramAlert;
use App\Notifications\TelegramBotReply;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'services.telegram.token' => 'test-token',
        'services.telegram.bot_username' => 'NumanFreightBot',
        'services.telegram.webhook_secret' => 'test-secret',
        'queue.default' => 'database',
    ]);
    Queue::fake();
    Notification::fake();
});

it('requires admin access to configure private admin alerts', function () {
    $user = User::factory()->create(['is_superadmin' => false]);
    $user->telegramAccount()->create(['chat_id' => '101']);

    $this->actingAs($user)
        ->post('/admin/system-notifications/telegram/challenge')
        ->assertForbidden();

    Notification::assertNothingSent();
});

it('requires a private chat challenge and current password before enabling admin alerts', function () {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101', 'telegram_username' => 'AdminExample']);

    $this->actingAs($admin)
        ->post('/admin/system-notifications/telegram/confirm', [
            'password' => 'password',
            'mode' => 'all',
            'code' => '12345678',
        ])->assertSessionHasErrors('telegram');

    expect($account->fresh()->admin_alerts_mode)->toBeNull();

    $this->post('/admin/system-notifications/telegram/challenge')->assertRedirect();

    $code = null;
    Notification::assertSentOnDemand(TelegramBotReply::class, function (TelegramBotReply $notification, array $channels, AnonymousNotifiable $notifiable) use (&$code): bool {
        preg_match('/code: ([0-9]{8})/', $notification->text, $matches);
        $code = $matches[1] ?? null;

        return $code !== null && $notifiable->routeNotificationFor('telegram') === '101';
    });

    $this->post('/admin/system-notifications/telegram/confirm', [
        'password' => 'incorrect-password',
        'mode' => 'all',
        'code' => $code,
    ])->assertSessionHasErrors('password');

    expect($account->fresh()->admin_alerts_mode)->toBeNull();

    $this->post('/admin/system-notifications/telegram/confirm', [
        'password' => 'password',
        'mode' => 'all',
        'code' => $code,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($account->fresh()->admin_alerts_mode)->toBe('all')
        ->and($account->fresh()->admin_alerts_nonce)->not->toBeNull();

    $this->post('/admin/system-notifications/telegram/confirm', [
        'password' => 'password',
        'mode' => 'all',
        'code' => $code,
    ])->assertSessionHasErrors('telegram');
});

it('queues alerts for opted-in administrators but not ordinary accounts', function () {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101']);
    $account->forceFill(['admin_alerts_mode' => 'urgent', 'admin_alerts_nonce' => 'nonce'])->save();

    $ordinary = User::factory()->create(['is_superadmin' => false]);
    $ordinary->telegramAccount()->create(['chat_id' => '102'])
        ->forceFill(['admin_alerts_mode' => 'all', 'admin_alerts_nonce' => 'other'])->save();

    $alert = AdminNotification::factory()->create(['severity' => 'warning']);

    Queue::assertPushed(SendAdminTelegramAlert::class, fn (SendAdminTelegramAlert $job) => $job->accountId === $account->id && $job->alertId === $alert->id);
    Queue::assertPushed(SendAdminTelegramAlert::class, 1);
});

it('sends only to current opted-in administrators and honors urgent-only preferences', function () {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101']);
    $account->forceFill(['admin_alerts_mode' => 'urgent', 'admin_alerts_nonce' => 'nonce'])->save();

    $info = AdminNotification::factory()->create(['severity' => 'info']);
    $warning = AdminNotification::factory()->create(['severity' => 'warning']);

    (new SendAdminTelegramAlert($account->id, $info->id, 'nonce'))->handle();
    (new SendAdminTelegramAlert($account->id, $warning->id, 'stale'))->handle();
    Notification::assertNothingSent();

    (new SendAdminTelegramAlert($account->id, $warning->id, 'nonce'))->handle();
    Notification::assertSentOnDemand(AdminTelegramAlert::class, fn (AdminTelegramAlert $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routeNotificationFor('telegram') === '101' && $notification->alert->id === $warning->id);

    Notification::fake();
    $this->actingAs($admin)->delete('/admin/system-notifications/telegram')->assertRedirect();
    (new SendAdminTelegramAlert($account->id, $warning->id, 'nonce'))->handle();
    Notification::assertNothingSent();

    $account->refresh()->forceFill(['admin_alerts_mode' => 'all', 'admin_alerts_nonce' => 'new'])->save();
    $account->update(['chat_id' => '103']);
    expect($account->fresh()->admin_alerts_mode)->toBeNull();

    (new SendAdminTelegramAlert($account->id, $warning->id, 'new'))->handle();
    Notification::assertNothingSent();
});

it('does not deliver queued alerts after administrator access is revoked', function () {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $account = $admin->telegramAccount()->create(['chat_id' => '101']);
    $account->forceFill(['admin_alerts_mode' => 'all', 'admin_alerts_nonce' => 'nonce'])->save();
    $alert = AdminNotification::factory()->create();

    $admin->forceFill(['is_superadmin' => false])->save();

    (new SendAdminTelegramAlert($account->id, $alert->id, 'nonce'))->handle();
    Notification::assertNothingSent();
});
