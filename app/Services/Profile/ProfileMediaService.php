<?php

namespace App\Services\Profile;

use App\Models\Profile;
use App\Models\User;
use App\Services\Media\ImageOptimizationService;
use App\Support\MediaReferences;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfileMediaService
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly ImageOptimizationService $images
    ) {}

    public function replace(
        User $user,
        ProfileMediaType $type,
        UploadedFile $file,
        mixed $position = null
    ): Profile {
        // Optimize outside the row lock and reuse the existing WebP presets.
        $path = $this->images->store($file, $type->folder(), $type->value, $type->value);

        try {
            [$profile, $oldPath] = DB::transaction(function () use ($user, $type, $path, $position): array {
                $this->profiles->ensure($user);
                $profile = $user->profile()->lockForUpdate()->firstOrFail();
                $oldPath = $profile->getAttribute($type->pathAttribute());

                $profile->setAttribute($type->pathAttribute(), $path);
                $profile->setAttribute($type->positionAttribute(), ProfileService::position($position));

                if (! $profile->save()) {
                    throw new RuntimeException('Unable to save profile image.');
                }

                return [$profile, $oldPath];
            });
        } catch (Throwable $e) {
            // Database failure must not leave the newly uploaded file behind.
            $this->deleteFile($path);
            throw $e;
        }

        if ($oldPath !== $path) {
            $this->deleteUnused($oldPath, $type);
        }

        return $profile;
    }

    public function remove(User $user, ProfileMediaType $type): ?Profile
    {
        [$profile, $oldPath] = DB::transaction(function () use ($user, $type): array {
            $profile = $user->profile()->lockForUpdate()->first();

            if (! $profile) {
                return [null, null];
            }

            $oldPath = $profile->getAttribute($type->pathAttribute());
            $profile->setAttribute($type->pathAttribute(), null);
            $profile->setAttribute($type->positionAttribute(), ProfileService::DEFAULT_POSITION);

            if (! $profile->save()) {
                throw new RuntimeException('Unable to remove profile image.');
            }

            return [$profile, $oldPath];
        });

        $this->deleteUnused($oldPath, $type);

        return $profile;
    }

    private function deleteUnused(?string $path, ProfileMediaType $type): void
    {
        // Never interpret old external URLs, nested paths or traversal as
        // local filesystem keys. Only direct image files in the right folder.
        if ($path === null || ! preg_match(
            '~\A' . $type->folder() . '/[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:webp|jpg|jpeg|png)\z~i',
            $path
        )) {
            return;
        }

        try {
            if (! MediaReferences::mayReference($path)) {
                $this->deleteFile($path);
            }
        } catch (Throwable $e) {
            // A failed reference check must retain the file.
            report($e);
        }
    }

    private function deleteFile(string $path): void
    {
        try {
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('Profile media cleanup did not complete', ['path' => $path]);
            }
        } catch (Throwable $e) {
            // Do not turn a successfully saved profile into a failed API
            // response, or mask an earlier database exception during cleanup.
            report($e);
        }
    }
}
