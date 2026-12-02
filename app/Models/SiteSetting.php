<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public static function paymentMethods(): array
    {
        $settings = self::query()
            ->where('key', 'payment_methods')
            ->first();

        $methods = $settings?->value ?? [];

        return [
            'cash_on_delivery' => (bool) ($methods['cash_on_delivery'] ?? true),
            'bank_transfer' => (bool) ($methods['bank_transfer'] ?? true),
        ];
    }
}
