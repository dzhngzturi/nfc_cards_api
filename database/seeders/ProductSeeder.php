<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        // Основният продукт
        $product = Product::updateOrCreate(
            ['slug' => 'nfc-digital-business-card'],
            [
                'name' => 'NFC Digital Business Card',
                'description' => 'Смарт визитка с NFC и QR функционалности. Лесно споделяне на контактни данни.',
                'type' => 'single_card',
                'price_cents' => 0,
                'is_active' => true,
            ]
        );

        $variants = [
            [
                'slug' => 'white',
                'name' => 'White',
                'front' => '/assets/products/qr-cards/1.png',
                'back'  => '/assets/products/qr-cards/2.png',
            ],
            [
                'slug' => 'orange',
                'name' => 'Orange',
                'front' => '/assets/products/qr-cards/3.png',
                'back'  => '/assets/products/qr-cards/4.png',
            ],
            [
                'slug' => 'skyblue',
                'name' => 'Sky Blue',
                'front' => '/assets/products/qr-cards/5.png',
                'back'  => '/assets/products/qr-cards/6.png',
            ],
            [
                'slug' => 'burnt-orange',
                'name' => 'Burnt Orange',
                'front' => '/assets/products/qr-cards/9.png',
                'back'  => '/assets/products/qr-cards/10.png',
            ],
            [
                'slug' => 'graphite-gradient',
                'name' => 'Graphite Gradient',
                'front' => '/assets/products/qr-cards/7.png',
                'back'  => '/assets/products/qr-cards/8.png',
            ],
            [
                'slug' => 'gold',
                'name' => 'Gold',
                'front' => '/assets/products/qr-cards/11.png',
                'back'  => '/assets/products/qr-cards/12.png',
            ],
            [
                'slug' => 'green',
                'name' => 'Green',
                'front' => '/assets/products/qr-cards/13.png',
                'back'  => '/assets/products/qr-cards/14.png',
            ],
            [
                'slug' => 'metal',
                'name' => 'Metal',
                'front' => '/assets/products/qr-cards/15.png',
                'back'  => '/assets/products/qr-cards/16.png',
            ],
            [
                'slug' => 'black',
                'name' => 'Black',
                'front' => '/assets/products/qr-cards/17.png',
                'back'  => '/assets/products/qr-cards/18.png',
            ],
        ];

        foreach ($variants as $index => $variant) {
            ProductVariant::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'slug' => $variant['slug'],
                ],
                [
                    'name' => $variant['name'],
                    'price_cents' => 3999, // 39.99
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'is_custom_design' => false,
                    'images' => [
                        'front' => $variant['front'],
                        'back' => $variant['back'],
                    ],
                ]
            );
        }

        // Custom Design вариант (по-скъп)
        ProductVariant::updateOrCreate(
            [
                'product_id' => $product->id,
                'slug' => 'custom-design',
            ],
            [
                'name' => 'Custom Design',
                'price_cents' => 6999, // 69.99
                'sort_order' => 999,
                'is_active' => true,
                'is_custom_design' => true,
                'images' => null,
            ]
        );
    }
}
