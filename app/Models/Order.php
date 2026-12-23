<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'guest_token',

        'idempotency_key',
        'request_hash',

        'status',
        'payment_status',
        'payment_provider',
        'payment_ref',

        'currency',
        'subtotal_cents',
        'shipping_cents',
        'discount_cents',
        'total_cents',

        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',

        'email_confirm_token',
        'email_confirmed_at',
        'confirmation_email_pending',

        'admin_confirmed_at',
        'confirmed_by_admin_id',

        'paid_at',
        'payment_recorded_by_admin_id',
    ];

    protected $hidden = [
        'guest_token',
        'email_confirm_token',
        'payment_ref',
        'idempotency_key',
        'request_hash',
        'confirmation_email_pending',
    ];

    protected $casts = [
        'subtotal_cents' => 'integer',
        'shipping_cents' => 'integer',
        'discount_cents' => 'integer',
        'total_cents' => 'integer',

        'email_confirmed_at' => 'datetime',
        'confirmation_email_pending' => 'boolean',

        'admin_confirmed_at' => 'datetime',
        'confirmed_by_admin_id' => 'integer',

        'paid_at' => 'datetime',
        'payment_recorded_by_admin_id' => 'integer',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedByAdmin()
    {
        return $this->belongsTo(User::class, 'confirmed_by_admin_id');
    }

    public function paymentRecordedByAdmin()
    {
        return $this->belongsTo(User::class, 'payment_recorded_by_admin_id');
    }
}
