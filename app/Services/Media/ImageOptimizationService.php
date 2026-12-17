<?php

namespace App\Services\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class ImageOptimizationService
{
    public function store(
        UploadedFile $file,
        string $folder,
        string $preset,
        string $field = 'file'
    ): string {
        $settings = config("media.images.presets.{$preset}");

        if (!is_array($settings)) {
            throw new InvalidArgumentException(
                "Unknown image preset: {$preset}"
            );
        }

        $sourcePath = $file->getRealPath();

        $info = $sourcePath
            ? @getimagesize($sourcePath)
            : false;

        if ($info === false) {
            throw ValidationException::withMessages([
                $field => 'Invalid or corrupted image.',
            ]);
        }

        [$width, $height] = $info;

        $maxPixels = (int) config(
            'media.images.max_pixels',
            20000000
        );

        if (
            $width <= 0 ||
            $height <= 0 ||
            $width * $height > $maxPixels
        ) {
            throw ValidationException::withMessages([
                $field => 'Image dimensions are too large.',
            ]);
        }

        $source = match ($info['mime'] ?? null) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/webp' => @imagecreatefromwebp($sourcePath),
            default => false,
        };

        if (!$source instanceof GdImage) {
            throw ValidationException::withMessages([
                $field => 'Unsupported or corrupted image.',
            ]);
        }

        $target = null;
        $temporaryPath = null;

        try {
            $ratio = min(
                1,
                $settings['max_width'] / $width,
                $settings['max_height'] / $height
            );

            $targetWidth = max(
                1,
                (int) round($width * $ratio)
            );

            $targetHeight = max(
                1,
                (int) round($height * $ratio)
            );

            $target = imagecreatetruecolor(
                $targetWidth,
                $targetHeight
            );

            if (!$target instanceof GdImage) {
                throw new RuntimeException(
                    'Unable to allocate image.'
                );
            }

            imagealphablending($target, false);
            imagesavealpha($target, true);

            $transparent = imagecolorallocatealpha(
                $target,
                0,
                0,
                0,
                127
            );

            imagefill($target, 0, 0, $transparent);

            $resampled = imagecopyresampled(
                $target,
                $source,
                0,
                0,
                0,
                0,
                $targetWidth,
                $targetHeight,
                $width,
                $height
            );

            if (!$resampled) {
                throw new RuntimeException(
                    'Image resizing failed.'
                );
            }

            $temporaryPath = tempnam(
                sys_get_temp_dir(),
                'turitech_image_'
            );

            if ($temporaryPath === false) {
                throw new RuntimeException(
                    'Unable to create temporary image.'
                );
            }

            $encoded = imagewebp(
                $target,
                $temporaryPath,
                (int) $settings['quality']
            );

            clearstatcache(true, $temporaryPath);

            $outputInfo = @getimagesize($temporaryPath);

            if (
                !$encoded ||
                !$outputInfo ||
                ($outputInfo['mime'] ?? null) !== 'image/webp'
            ) {
                throw new RuntimeException(
                    'WebP conversion failed.'
                );
            }

            $path = trim($folder, '/')
                . '/'
                . Str::uuid()
                . '.webp';

            $stream = fopen($temporaryPath, 'rb');

            if ($stream === false) {
                throw new RuntimeException(
                    'Unable to read optimized image.'
                );
            }

            try {
                $stored = Storage::disk('public')->put(
                    $path,
                    $stream
                );

                if (!$stored) {
                    throw new RuntimeException(
                        'Image storage failed.'
                    );
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            return $path;
        } finally {
            unset($source, $target);

            if (
                is_string($temporaryPath) &&
                is_file($temporaryPath)
            ) {
                unlink($temporaryPath);
            }
        }
    }
}
