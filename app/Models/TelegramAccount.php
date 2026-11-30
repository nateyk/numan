<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    protected $fillable = [
        'user_id',
        'chat_id',
        'telegram_username',
    ];

    protected $hidden = ['admin_alerts_nonce'];

    protected static function booted(): void
    {
        static::updating(function (self $account): void {
            if ($account->isDirty('chat_id')) {
                $account->admin_alerts_mode = null;
                $account->admin_alerts_nonce = null;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
