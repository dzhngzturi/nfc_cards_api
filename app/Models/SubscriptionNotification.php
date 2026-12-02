<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionNotification extends Model
{
    protected $fillable = [
        'profile_id',
        'subscription_id',
        'days_before',
        'channel',
        'status',
        'scheduled_for',
        'sent_at',
        'error_message',
        'attempts',
        'last_attempt_at',
        'next_attempt_at',
        'read_at',
        'read_by',
    ];

    protected $casts = [
        'days_before' => 'integer',
        'scheduled_for' => 'datetime',
        'sent_at' => 'datetime',
        'attempts' => 'integer',
        'last_attempt_at' => 'datetime',
        'next_attempt_at' => 'datetime',
        'read_at' => 'datetime',
        'read_by' => 'integer',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }
}
