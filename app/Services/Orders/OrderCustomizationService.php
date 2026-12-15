<?php

namespace App\Services\Orders;

use App\Support\MediaPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderCustomizationService
{
    private const LOGO_KEYS = [
        'backLogoPath' => 'backLogoUrl',
        'logo_path' => 'logo_url',
    ];

    public function persist(
        ?string $customization,
        int $orderId,
        array &$createdPaths,
        int $itemIndex
    ): ?string {
        if ($customization === null || $customization === '') {
            return $customization;
        }

        $data = json_decode($customization, true);

        if (
            json_last_error() !== JSON_ERROR_NONE ||
            !is_array($data)
        ) {
            throw ValidationException::withMessages([
                "items.{$itemIndex}.customization" => [
                    'Invalid customization JSON.',
                ],
            ]);
        }

        $disk = Storage::disk('public');

        foreach (self::LOGO_KEYS as $pathKey => $urlKey) {
            if (!array_key_exists($pathKey, $data)) {
                unset($data[$urlKey]);

                continue;
            }

            $path = $data[$pathKey];

            if (
                !is_string($path) ||
                $path === '' ||
                !preg_match(
                    '~^uploads/tmp/[a-zA-Z0-9_-]+\.(png|jpg|jpeg|webp)$~i',
                    $path
                ) ||
                !$disk->exists($path)
            ) {
                throw ValidationException::withMessages([
                    "items.{$itemIndex}.customization" => [
                        'Uploaded logo was not found or is invalid.',
                    ],
                ]);
            }

            $extension = strtolower(
                pathinfo($path, PATHINFO_EXTENSION)
            );

            $newPath = "orders/{$orderId}/logos/"
                . Str::uuid()
                . ".{$extension}";

            if (!$disk->copy($path, $newPath)) {
                throw new RuntimeException(
                    'Could not save order logo.'
                );
            }

            $createdPaths[] = $newPath;

            $data[$pathKey] = $newPath;
            $data[$urlKey] = MediaPath::publicPath($newPath);
        }

        return json_encode(
            $data,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
        );
    }

    public function cleanup(array $createdPaths): void
    {
        if ($createdPaths !== []) {
            Storage::disk('public')->delete($createdPaths);
        }
    }
}
