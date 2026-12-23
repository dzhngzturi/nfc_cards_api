<?php

namespace App\Support;

use Closure;

final class PasswordRules
{
    public const MIN_NEW_CHARACTERS = 12;
    public const MAX_NEW_BYTES = 72;
    public const MAX_LOGIN_BYTES = 4096;

    /**
     * Bcrypt uses bytes, not Unicode character counts.
     * Only account creation enforces the new-password minimum.
     */
    public static function forCreation(): array
    {
        return [
            'bail',
            'required',
            'string',
            'min:' . self::MIN_NEW_CHARACTERS,
            self::byteLimit(self::MAX_NEW_BYTES),
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (preg_match('/^\s*$/u', $value) === 1) {
                    $fail('Паролата не може да съдържа само празни символи.');
                }
            },
        ];
    }

    /**
     * Accept existing short passwords and old long passwords at login.
     * Do not truncate or alter the password supplied by the user.
     */
    public static function forLogin(): array
    {
        return [
            'bail',
            'required',
            'string',
            self::byteLimit(self::MAX_LOGIN_BYTES),
        ];
    }

    private static function byteLimit(int $maxBytes): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($maxBytes): void {
            if (str_contains($value, "\0")) {
                $fail('Паролата съдържа недопустим символ.');
                return;
            }

            if (strlen($value) > $maxBytes) {
                $fail("Паролата не може да надвишава {$maxBytes} байта.");
            }
        };
    }
}
