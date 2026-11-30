<?php

namespace App\Models;

use Database\Factories\AdminNotificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdminNotification extends Model
{
    /** @use HasFactory<AdminNotificationFactory> */
    use HasFactory;

    public const TYPE_WEBHOOK_FAILURE = 'webhook_failure';

    public const TYPE_SUBSCRIPTION_CANCELED = 'subscription_canceled';

    public const TYPE_SUBSCRIPTION_PAST_DUE = 'subscription_past_due';

    public const TYPE_SYSTEM_ERROR = 'system_error';

    public const TYPE_NEW_SIGNUP = 'new_signup';

    public const TYPE_FREIGHT_SUBMITTED = 'freight_submitted';

    public const TYPE_VERIFICATION_REQUESTED = 'verification_requested';

    public const TYPE_MANUAL_PAYMENT_SUBMITTED = 'manual_payment_submitted';

    public const TYPE_CHAPA_PAYMENT_FAILED = 'chapa_payment_failed';

    public const TYPE_PAYMENT_REVIEW_OPENED = 'payment_review_opened';

    public const TYPE_FREIGHT_SAFETY_REPORT = 'freight_safety_report';

    public const TYPE_SUPPORT_TICKET_CREATED = 'support_ticket_created';

    public const TYPE_SUPPORT_CUSTOMER_REPLY = 'support_customer_reply';

    public const TYPE_SUPPORT_TICKET_REOPENED = 'support_ticket_reopened';

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'severity',
        'title',
        'message',
        'metadata',
        'read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /**
     * Scope: unread notifications.
     */
    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    /**
     * Mark the notification as read.
     */
    public function markAsRead(): void
    {
        $this->update(['read_at' => now()]);
    }
}
