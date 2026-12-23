<?php

namespace App\Support;

use Closure;
use JsonException;

final class CatalogMedia
{
    // Match categories.image_url and the order_items.image_front snapshot.
    public const MAX_REFERENCE_LENGTH = 2048;
    public const MAX_META_BYTES = 16_384;
    public const MAX_META_DEPTH = 8;

    public static function referenceRules(bool $partial = false): array
    {
        return [
            ...($partial ? ['sometimes'] : []),
            'bail',
            'nullable',
            'string',
            'max:' . self::MAX_REFERENCE_LENGTH,
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (!self::isSafeReference($value)) {
                    $fail('The :attribute must be a valid HTTP(S) URL or local image path.');
                }
            },
        ];
    }

    public static function variantRules(bool $partial = false): array
    {
        return [
            'images' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'nullable',
                'array:front,back',
            ],
            'images.front' => self::referenceRules(),
            'images.back' => self::referenceRules(),
            'meta' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'nullable',
                'array',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    // Meta is an extensible record, not a top-level list. Keep
                    // the empty array compatible with existing empty metadata.
                    if (!is_array($value) || ($value !== [] && array_is_list($value))) {
                        $fail('The :attribute must be an object.');
                        return;
                    }

                    try {
                        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE, self::MAX_META_DEPTH);
                    } catch (JsonException) {
                        $fail('The :attribute is too deeply nested or invalid.');
                        return;
                    }

                    if (!is_string($json) || strlen($json) > self::MAX_META_BYTES) {
                        $fail('The :attribute exceeds the maximum metadata size.');
                    }
                },
            ],
        ];
    }

    /**
     * Validate the reference syntax only. Never fetch a remote URL or
     * interpret an untrusted reference as a server filesystem path.
     */
    public static function isSafeReference(mixed $value): bool
    {
        if (!is_string($value) || $value === '' || mb_strlen($value) > self::MAX_REFERENCE_LENGTH) {
            return false;
        }

        if (str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value)) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $path = $parts['path'] ?? '';

        if (isset($parts['scheme'])) {
            if (
                !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                || !isset($parts['host'])
                || filter_var($value, FILTER_VALIDATE_URL) === false
            ) {
                return false;
            }
        } elseif (isset($parts['host']) || str_starts_with($value, '//') || $path === '' || $path === '/') {
            // Local paths must name a resource; protocol-relative URLs and
            // fragment/query-only references are not accepted.
            return false;
        }

        // Check encoded separators, controls and dot segments as well.
        // A bounded decode loop rejects excessively nested encodings.
        for ($i = 0; $i < 5; $i++) {
            if (
                str_contains($path, '\\')
                || str_starts_with($path, '//')
                || preg_match('/[\x00-\x1f\x7f]/', $path)
                || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)
            ) {
                return false;
            }

            $decoded = rawurldecode($path);

            if ($decoded === $path) {
                return true;
            }

            $path = $decoded;
        }

        return false;
    }

    /** Legacy malformed images must not break creation of an otherwise valid order. */
    public static function snapshotFront(mixed $images): ?string
    {
        $front = is_array($images) ? ($images['front'] ?? null) : null;

        return self::isSafeReference($front) ? $front : null;
    }
}
