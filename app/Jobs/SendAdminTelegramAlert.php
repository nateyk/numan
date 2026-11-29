<?php

namespace App\Jobs;

use App\Models\AdminNotification;
use App\Models\TelegramAccount;
use App\Notifications\AdminTelegramAlert;
use App\Services\TelegramNotificationRouting;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

class SendAdminTelegramAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public int $accountId,
        public int $alertId,
        public string $connectionNonce,
    ) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(): void
    {
        $account = TelegramAccount::query()->with('user')->find($this->accountId);
        $alert = AdminNotification::query()->find($this->alertId);

        if ($account === null || $alert === null || ! $account->user?->is_superadmin
            || ! hash_equals((string) $account->admin_alerts_nonce, $this->connectionNonce)
            || ! in_array($account->admin_alerts_mode, ['urgent', 'all'], true)
            || ! TelegramNotificationRouting::enabled($account->user)
            || ($account->admin_alerts_mode === 'urgent' && $alert->severity === AdminNotification::SEVERITY_INFO)) {
            return;
        }

        try {
            Notification::route('telegram', $account->chat_id)->notify(new AdminTelegramAlert($alert));
        } catch (Throwable) {
            // Do not expose provider URLs, tokens or response payloads in failed_jobs.
            throw new RuntimeException('Telegram admin alert delivery failed.');
        }
    }
}
