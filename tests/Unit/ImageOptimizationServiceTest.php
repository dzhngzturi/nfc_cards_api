<?php

namespace Tests\Unit;

use App\Services\Media\ImageOptimizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImageOptimizationServiceTest extends TestCase
{
    private ImageOptimizationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->service = app(
            ImageOptimizationService::class
        );
    }

    public function test_image_is_converted_to_webp(): void
    {
        $file = UploadedFile::fake()
            ->image('photo.jpg', 800, 600);

        $path = $this->service->store(
            $file,
            'uploads/tmp',
            'temporary'
        );

        $this->assertStringEndsWith('.webp', $path);

        $this->assertTrue(
            Storage::disk('public')->exists($path)
        );

        $info = getimagesize(
            Storage::disk('public')->path($path)
        );

        $this->assertNotFalse($info);
        $this->assertSame('image/webp', $info['mime']);
    }

    public function test_large_image_is_resized_proportionally(): void
    {
        $file = UploadedFile::fake()
            ->image('large.jpg', 3000, 1500);

        $path = $this->service->store(
            $file,
            'products',
            'product'
        );

        $info = getimagesize(
            Storage::disk('public')->path($path)
        );

        $this->assertNotFalse($info);
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);
    }

    public function test_small_image_is_not_upscaled(): void
    {
        $file = UploadedFile::fake()
            ->image('small.jpg', 200, 100);

        $path = $this->service->store(
            $file,
            'avatars',
            'avatar'
        );

        $info = getimagesize(
            Storage::disk('public')->path($path)
        );

        $this->assertNotFalse($info);
        $this->assertSame(200, $info[0]);
        $this->assertSame(100, $info[1]);
    }

    public function test_optimization_reduces_file_size(): void
    {
        $file = UploadedFile::fake()
            ->image('large.jpg', 3000, 2000);

        $originalSize = filesize(
            $file->getRealPath()
        );

        $path = $this->service->store(
            $file,
            'products',
            'product'
        );

        $optimizedSize = Storage::disk('public')
            ->size($path);

        $this->assertGreaterThan(0, $optimizedSize);

        $this->assertLessThan(
            $originalSize,
            $optimizedSize
        );
    }

    public function test_png_transparency_is_preserved(): void
    {
        $image = imagecreatetruecolor(100, 100);

        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha(
            $image,
            0,
            0,
            0,
            127
        );

        imagefill($image, 0, 0, $transparent);

        ob_start();
        imagepng($image);
        $contents = ob_get_clean();

        unset($image);

        $file = UploadedFile::fake()
            ->createWithContent(
                'transparent.png',
                $contents
            );

        $path = $this->service->store(
            $file,
            'products',
            'product'
        );

        $result = imagecreatefromwebp(
            Storage::disk('public')->path($path)
        );

        $this->assertInstanceOf(
            \GdImage::class,
            $result
        );

        $pixel = imagecolorat($result, 0, 0);

        $color = imagecolorsforindex(
            $result,
            $pixel
        );

        $this->assertSame(127, $color['alpha']);

        unset($result);
    }

    public function test_corrupted_image_is_rejected(): void
    {
        $file = UploadedFile::fake()
            ->createWithContent(
                'broken.jpg',
                'This is not a valid image.'
            );

        $this->expectException(
            ValidationException::class
        );

        $this->service->store(
            $file,
            'uploads/tmp',
            'temporary'
        );
    }

    public function test_image_exceeding_pixel_limit_is_rejected(): void
    {
        config([
            'media.images.max_pixels' => 10000,
        ]);

        $file = UploadedFile::fake()
            ->image('large.jpg', 200, 200);

        $this->expectException(
            ValidationException::class
        );

        $this->service->store(
            $file,
            'uploads/tmp',
            'temporary'
        );
    }
}
