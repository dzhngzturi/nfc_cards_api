<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\Media\TemporaryUploadService;
use App\Support\MediaPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderCustomizationService
{
    private const LOGO_KEYS = [
        'backLogoPath' => [
            'url' => 'backLogoUrl',
            'token' => 'backLogoUploadToken',
        ],
        'logo_path' => [
            'url' => 'logo_url',
            'token' => 'logo_upload_token',
        ],
    ];

    public function __construct(
        private readonly TemporaryUploadService $uploads
    ) {}

    public function persist(
        ?string $customization,
        int $orderId,
        array &$createdPaths,
        int $itemIndex,
        ?User $user = null
    ): ?string {
        if ($customization === null || $customization === '') {
            return $customization;
        }

        $data = json_decode($customization, true);

        $field = "items.{$itemIndex}.customization";

        if (
            json_last_error() !== JSON_ERROR_NONE ||
            !is_array($data)
        ) {
            throw ValidationException::withMessages([
                $field => [
                    'Invalid customization JSON.',
                ],
            ]);
        }

        $disk = Storage::disk('public');

        foreach (self::LOGO_KEYS as $pathKey => $keys) {
            $urlKey = $keys['url'];
            $tokenKey = $keys['token'];

            $token = $data[$tokenKey] ?? null;

            unset($data[$tokenKey]);

            if (!array_key_exists($pathKey, $data)) {
                unset($data[$urlKey]);

                continue;
            }

            $path = $data[$pathKey];

            if (
                !is_string($path) ||
                !preg_match(
                    '~^uploads/tmp/[a-zA-Z0-9_-]+\.webp$~',
                    $path
                ) ||
                !is_string($token) ||
                !preg_match('/^[a-f0-9]{64}$/', $token)
            ) {
                throw ValidationException::withMessages([
                    $field => [
                        'Uploaded logo or upload token is invalid.',
                    ],
                ]);
            }

            $upload = $this->uploads->resolveForOrder(
                path: $path,
                token: $token,
                user: $user,
                orderId: $orderId,
                field: $field
            );

            $newPath = "orders/{$orderId}/logos/"
                . Str::uuid()
                . '.webp';

            $createdPaths[] = $newPath;

            if (!$disk->copy($upload->path, $newPath)) {
                throw new RuntimeException(
                    'Could not save order logo.'
                );
            }

            $this->uploads->consume(
                $upload,
                $orderId
            );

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
