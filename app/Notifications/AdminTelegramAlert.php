<?php

namespace App\Notifications;

use App\Models\AdminNotification;
use Illuminate\Notifications\Notification;
use NotificationChannels\Telegram\TelegramMessage;

class AdminTelegramAlert extends Notification
{
    public function __construct(public AdminNotification $alert) {}

    public function via(object $notifiable): array
    {
        return ['telegram'];
    }

    public function toTelegram(object $notifiable): TelegramMessage
    {
        $title = match ($this->alert->type) {
            AdminNotification::TYPE_FREIGHT_SUBMITTED => 'Freight review requested',
            AdminNotification::TYPE_VERIFICATION_REQUESTED => 'Profile verification requested',
            AdminNotification::TYPE_MANUAL_PAYMENT_SUBMITTED => 'Manual payment awaiting confirmation',
            AdminNotification::TYPE_CHAPA_PAYMENT_FAILED => 'Chapa confirmed payment failure',
            AdminNotification::TYPE_PAYMENT_REVIEW_OPENED => 'Payment review opened',
            AdminNotification::TYPE_FREIGHT_SAFETY_REPORT => 'Freight safety report received',
            AdminNotification::TYPE_SUPPORT_TICKET_CREATED => 'New support ticket',
            AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY => 'Customer replied to support ticket',
            AdminNotification::TYPE_SUPPORT_TICKET_REOPENED => 'Support ticket reopened',
            AdminNotification::TYPE_WEBHOOK_FAILURE => 'Webhook delivery failed',
            AdminNotification::TYPE_SUBSCRIPTION_CANCELED => 'Subscription canceled',
            AdminNotification::TYPE_SUBSCRIPTION_PAST_DUE => 'Subscription past due',
            AdminNotification::TYPE_SYSTEM_ERROR => 'System error',
            AdminNotification::TYPE_NEW_SIGNUP => 'New user registered',
            default => 'New admin alert',
        };

        $priority = match ($this->alert->severity) {
            AdminNotification::SEVERITY_CRITICAL => 'CRITICAL',
            AdminNotification::SEVERITY_WARNING => 'ACTION / WARNING',
            default => 'INFO',
        };

        if (in_array($this->alert->type, [AdminNotification::TYPE_CHAPA_PAYMENT_FAILED, AdminNotification::TYPE_PAYMENT_REVIEW_OPENED], true)
            && ($this->alert->metadata['mode'] ?? null) === 'test') {
            $title = '[TEST] '.$title;
        }

        if (in_array($this->alert->type, [AdminNotification::TYPE_SUPPORT_TICKET_CREATED, AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY, AdminNotification::TYPE_SUPPORT_TICKET_REOPENED], true)
            && ($this->alert->metadata['priority'] ?? null) === 'urgent') {
            $title = 'Urgent: '.$title;
        }

        return TelegramMessage::create()
            ->normal()
            ->content("Numan Freight | {$priority}\n{$title}\nAlert #{$this->alert->id}\nSign in to Numan Freight to review.")
            ->button('Review in Numan', $this->actionUrl());
    }

    private function actionUrl(): string
    {
        $freight = $this->alert->metadata['freight_ulid'] ?? null;
        $profile = $this->alert->metadata['profile_slug'] ?? null;

        if ($this->alert->type === AdminNotification::TYPE_FREIGHT_SUBMITTED
            && is_string($freight) && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/iD', $freight) === 1) {
            return url('/admin/freight/'.rawurlencode($freight));
        }

        if ($this->alert->type === AdminNotification::TYPE_VERIFICATION_REQUESTED
            && is_string($profile) && preg_match('/^[a-zA-Z0-9_-]{1,255}$/D', $profile) === 1) {
            return url('/admin/profiles/'.rawurlencode($profile));
        }

        if ($this->alert->type === AdminNotification::TYPE_MANUAL_PAYMENT_SUBMITTED) {
            return route('admin.marketplace.manual.index');
        }

        if (in_array($this->alert->type, [AdminNotification::TYPE_CHAPA_PAYMENT_FAILED, AdminNotification::TYPE_PAYMENT_REVIEW_OPENED], true)) {
            return route('admin.marketplace-payments.index');
        }

        $ticket = $this->alert->metadata['ticket_id'] ?? null;

        if (in_array($this->alert->type, [AdminNotification::TYPE_FREIGHT_SAFETY_REPORT, AdminNotification::TYPE_SUPPORT_TICKET_CREATED, AdminNotification::TYPE_SUPPORT_CUSTOMER_REPLY, AdminNotification::TYPE_SUPPORT_TICKET_REOPENED], true)
            && is_int($ticket) && $ticket > 0) {
            return route('admin.tickets.show', ['ticket' => $ticket]);
        }

        return route('admin.system-notifications.index');
    }
}
