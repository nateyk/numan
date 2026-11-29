<?php

namespace App\Observers;

use App\Jobs\SendAdminTelegramAlert;
use App\Models\AdminNotification;
use App\Models\TelegramAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminNotificationObserver
{
    public function created(AdminNotification $alert): void
    {
        if (! filled(config('services.telegram.token')) || config('queue.default') === 'sync') {
            return;
        }

        DB::afterCommit(function () use ($alert): void {
            try {
                TelegramAccount::query()
                    ->whereIn('admin_alerts_mode', ['urgent', 'all'])
                    ->whereNotNull('admin_alerts_nonce')
                    ->whereHas('user', fn ($query) => $query->where('is_superadmin', true))
                    ->each(function (TelegramAccount $account) use ($alert): void {
                        SendAdminTelegramAlert::dispatch($account->id, $alert->id, $account->admin_alerts_nonce);
                    });
            } catch (Throwable) {
                // An unavailable queue must not break the completed business operation.
                Log::warning('Unable to queue Telegram admin alerts.', ['alert_id' => $alert->id]);
            }
        });
    }
}
