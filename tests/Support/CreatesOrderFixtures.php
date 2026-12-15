<?php

namespace Tests\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

trait CreatesOrderFixtures
{
    protected function createVariant(
        bool $productActive = true,
        bool $variantActive = true,
        int $price = 2500
    ): ProductVariant {
        $product = Product::create([
            'name' => 'TURITECH NFC Card',
            'slug' => 'turitech-nfc-card-' . Str::uuid(),
            'description' => 'Digital business card',
            'price_cents' => 0,
            'type' => 'nfc_card',
            'is_active' => $productActive,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'slug' => 'black-card',
            'name' => 'Black',
            'price_cents' => $price,
            'sort_order' => 0,
            'is_active' => $variantActive,
            'is_custom_design' => false,
            'images' => [],
            'meta' => [],
        ]);
    }

    protected function orderData(int $variantId): array
    {
        return [
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'currency' => 'EUR',
            'payment_method' => 'cash_on_delivery',
            'items' => [
                [
                    'product_variant_id' => $variantId,
                    'quantity' => 2,
                ],
            ],
        ];
    }
}
