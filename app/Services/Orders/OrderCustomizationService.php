<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\Media\TemporaryUploadService;
use App\Support\MediaPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

class OrderCustomizationService
{
    private const LOGO_KEYS = [
        'backLogoPath' => [
            'url' => 'backLogoUrl',
            'token' => 'backLogoUploadToken',
            'expires' => 'backLogoExpiresAt',
        ],
        'logo_path' => [
            'url' => 'logo_url',
            'token' => 'logo_upload_token',
            'expires' => 'logo_expires_at',
        ],
    ];

    private const TEXT_LIMITS = [
        'personName' => 255,
        'companyName' => 255,
        'business_name' => 255,
    ];

    private const FONT_LIMITS = [
        'fontSizeName' => 38,
        'fontSizeCompany' => 34,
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
            return null;
        }

        $field = "items.{$itemIndex}.customization";
        $data = $this->validatedData($customization, $field);

        $disk = Storage::disk('public');

        foreach (self::LOGO_KEYS as $pathKey => $keys) {
            $urlKey = $keys['url'];
            $tokenKey = $keys['token'];

            $token = $data[$tokenKey] ?? null;

            // Upload credentials and client-provided expiry are not order data.
            unset($data[$tokenKey], $data[$keys['expires']]);

            if (!array_key_exists($pathKey, $data)) {
                continue;
            }

            $path = $data[$pathKey];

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
            (object) $data,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
        );
    }

    /**
     * Validate the flat JSON schema shared by NFC cards and review products,
     * before any upload is resolved or copied. The client cannot add arbitrary
     * fields to the order snapshot.
     */
    private function validatedData(string $customization, string $field): array
    {
        $decoded = json_decode($customization);

        if (json_last_error() !== JSON_ERROR_NONE || !($decoded instanceof stdClass)) {
            $this->invalid($field, 'Invalid customization JSON object.');
        }

        $data = get_object_vars($decoded);
        $allowed = [
            ...array_keys(self::TEXT_LIMITS),
            ...array_keys(self::FONT_LIMITS),
            'fontColor',
            'destination_url',
        ];

        foreach (self::LOGO_KEYS as $pathKey => $keys) {
            $allowed = [...$allowed, $pathKey, ...array_values($keys)];
        }

        if (array_diff(array_keys($data), $allowed) !== []) {
            $this->invalid($field, 'Unsupported customization field.');
        }

        foreach (self::TEXT_LIMITS as $key => $limit) {
            if (
                array_key_exists($key, $data)
                && (!is_string($data[$key]) || mb_strlen($data[$key]) > $limit)
            ) {
                $this->invalid($field, 'Invalid customization text.');
            }
        }

        foreach (self::FONT_LIMITS as $key => $max) {
            if (
                array_key_exists($key, $data)
                && (!is_int($data[$key]) || $data[$key] < 10 || $data[$key] > $max)
            ) {
                $this->invalid($field, 'Invalid customization font size.');
            }
        }

        if (
            array_key_exists('fontColor', $data)
            && !in_array($data['fontColor'], ['white', 'black'], true)
        ) {
            $this->invalid($field, 'Invalid customization font color.');
        }

        // Review products need a business name and a valid HTTP(S) destination
        // whenever the review details are supplied. Do not fetch the URL.
        if (
            array_key_exists('business_name', $data)
            || array_key_exists('destination_url', $data)
        ) {
            $name = $data['business_name'] ?? null;
            $url = $data['destination_url'] ?? null;

            if (
                !is_string($name) || trim($name) === ''
                || !is_string($url) || mb_strlen($url) > 2048
                || !preg_match('~\Ahttps?://~i', $url)
                || filter_var($url, FILTER_VALIDATE_URL) === false
            ) {
                $this->invalid($field, 'Invalid review business name or destination URL.');
            }
        }

        foreach (self::LOGO_KEYS as $pathKey => $keys) {
            $hasMedia = array_key_exists($pathKey, $data);

            foreach ($keys as $key) {
                $hasMedia = $hasMedia || array_key_exists($key, $data);
            }

            if (!$hasMedia) {
                continue;
            }

            $path = $data[$pathKey] ?? null;
            $token = $data[$keys['token']] ?? null;

            if (
                !is_string($path)
                || !preg_match('~\Auploads/tmp/[a-zA-Z0-9_-]+\.webp\z~', $path)
                || !is_string($token)
                || !preg_match('/\A[a-f0-9]{64}\z/', $token)
            ) {
                $this->invalid($field, 'Uploaded logo or upload token is invalid.');
            }

            // The supplied URL is replaced with our own storage path. The
            // supplied expiry is never used to decide whether an upload is valid.
            if (
                array_key_exists($keys['url'], $data)
                && (!is_string($data[$keys['url']])
                    || mb_strlen($data[$keys['url']]) > 2048)
            ) {
                $this->invalid($field, 'Invalid uploaded logo URL.');
            }

            if (
                array_key_exists($keys['expires'], $data)
                && (!is_string($data[$keys['expires']])
                    || mb_strlen($data[$keys['expires']]) > 64)
            ) {
                $this->invalid($field, 'Invalid uploaded logo expiry.');
            }
        }

        return $data;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }

    public function cleanup(array $createdPaths): void
    {
        if ($createdPaths !== []) {
            Storage::disk('public')->delete($createdPaths);
        }
    }
}
