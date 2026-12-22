<?php

namespace App\Services\Media;

use App\Models\TemporaryUpload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

class TemporaryUploadService
{
    public function __construct(
        private readonly ImageOptimizationService $images
    ) {}

    public function store(
        UploadedFile $file,
        ?User $user = null
    ): array {
        $token = bin2hex(random_bytes(32));

        $path = $this->images->store(
            file: $file,
            folder: 'uploads/tmp',
            preset: 'temporary',
            field: 'file'
        );

        try {
            $upload = TemporaryUpload::create([
                'token_hash' => hash('sha256', $token),
                'path' => $path,
                'user_id' => $user?->id,
                'expires_at' => now()->addHours(
                    (int) config(
                        'media.temporary_uploads.ttl_hours',
                        24
                    )
                ),
            ]);
        } catch (Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }

        return [
            'path' => $upload->path,
            'upload_token' => $token,
            'expires_at' => $upload->expires_at,
        ];
    }

    public function resolveForOrder(
        string $path,
        string $token,
        ?User $user,
        int $orderId,
        string $field
    ): TemporaryUpload {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Temporary upload resolution requires a transaction.'
            );
        }

        $upload = TemporaryUpload::query()
            ->where('path', $path)
            ->where('token_hash', hash('sha256', $token))
            ->lockForUpdate()
            ->first();

        if (
            !$upload ||
            (
                $upload->user_id !== null &&
                (int) $upload->user_id !== (int) $user?->id
            ) ||
            $upload->isExpired() ||
            (
                $upload->isConsumed() &&
                (int) $upload->order_id !== $orderId
            ) ||
            !Storage::disk('public')->exists($upload->path)
        ) {
            throw ValidationException::withMessages([
                $field => [
                    'Uploaded image is invalid, expired or unavailable.',
                ],
            ]);
        }

        return $upload;
    }

    public function consume(
        TemporaryUpload $upload,
        int $orderId
    ): void {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Temporary upload consumption requires a transaction.'
            );
        }

        if ($upload->isConsumed()) {
            if ((int) $upload->order_id !== $orderId) {
                throw new LogicException(
                    'Temporary upload is already consumed.'
                );
            }

            return;
        }

        $consumedAt = now();

        $upload->update([
            'order_id' => $orderId,
            'consumed_at' => $consumedAt,
            'expires_at' => $consumedAt->copy()->addHours(
                (int) config('media.temporary_uploads.consumed_ttl_hours', 2)
            ),
        ]);
    }
}
