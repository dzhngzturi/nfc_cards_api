<?php

namespace App\Support;

use Closure;

final class OrderMoneyLimits
{
    // Maximum value of MariaDB/MySQL UNSIGNED INT monetary columns.
    public const MAX_CENTS = 4_294_967_295;

    /**
     * All catalog prices are integer cents. Integer strings remain supported
     * for form submissions, but booleans and floating-point values are not prices.
     */
    public static function priceRules(bool $partial = false): array
    {
        return [
            ...($partial ? ['sometimes'] : []),
            'bail',
            'required',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (!is_int($value) && !is_string($value)) {
                    $fail('The :attribute must be an integer number of cents.');
                }
            },
            'integer',
            'min:0',
            'max:' . self::MAX_CENTS,
        ];
    }
}
