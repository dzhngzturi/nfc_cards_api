<?php

namespace Tests\Feature;

use App\Services\Orders\OrderCustomizationService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderCustomizationMediaTest extends TestCase
{
    public function test_order_logos_use_relative_public_paths(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('uploads/tmp/logo.png', 'test logo');
        $service = new OrderCustomizationService();
        foreach (['backLogoPath' => 'backLogoUrl', 'logo_path' => 'logo_url'] as $pathKey => $urlKey) {
            $created = [];
            $result = $service->persist(json_encode([
                $pathKey => 'uploads/tmp/logo.png',
                $urlKey => 'http://old-host/storage/uploads/tmp/logo.png',
            ], JSON_THROW_ON_ERROR), 42, $created, 0);
            $data = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
            $this->assertStringStartsWith('orders/42/logos/', $data[$pathKey]);
            $this->assertSame('/storage/' . $data[$pathKey], $data[$urlKey]);
            $this->assertSame([$data[$pathKey]], $created);
            $this->assertTrue(Storage::disk('public')->exists($data[$pathKey]));

            $service->cleanup($created);

            $this->assertFalse(Storage::disk('public')->exists($data[$pathKey]));

            $this->assertTrue(Storage::disk('public')->exists('uploads/tmp/logo.png'));
        }
    }
}
