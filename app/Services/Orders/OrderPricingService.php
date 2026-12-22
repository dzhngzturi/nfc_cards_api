<?php

namespace App\Services\Orders;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\OrderMoneyLimits;
use Illuminate\Validation\ValidationException;

class OrderPricingService
{
    public function resolve(array $items): array
    {
        $variantIds = collect($items)
            ->pluck('product_variant_id')
            ->filter(fn($id) => $id !== null)
            ->unique()
            ->values();

        $productIds = collect($items)
            ->pluck('product_id')
            ->filter(fn($id) => $id !== null)
            ->unique()
            ->values();

        $variants = ProductVariant::query()
            ->with('product')
            ->whereIn('id', $variantIds)
            ->where('is_active', true)
            ->whereHas('product', function ($query) {
                $query->where('is_active', true);
            })
            ->get()
            ->keyBy('id');

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->where('is_active', true)
            ->withExists([
                'variants as has_variants',
                'variants as has_active_variants' => function ($query) {
                    $query->where('is_active', true);
                },
            ])
            ->get()
            ->keyBy('id');

        $resolvedItems = [];
        $subtotalCents = 0;

        foreach ($items as $index => $item) {
            $variantId = $item['product_variant_id'] ?? null;
            $productId = $item['product_id'] ?? null;

            if ($variantId === null && $productId === null) {
                throw ValidationException::withMessages([
                    "items.{$index}" => [
                        'Product or product variant is required.',
                    ],
                ]);
            }

            $variant = null;

            if ($variantId !== null) {
                $variant = $variants->get($variantId);

                if (!$variant) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Invalid or inactive product variant.',
                        ],
                    ]);
                }

                $product = $variant->product;

                if (
                    $productId !== null &&
                    (int) $product->id !== (int) $productId
                ) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Variant does not belong to the selected product.',
                        ],
                    ]);
                }

                $unitPrice = (int) $variant->price_cents;
            } else {
                $product = $products->get($productId);

                if (!$product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => [
                            'Invalid or inactive product.',
                        ],
                    ]);
                }


                if ($product->has_variants && ! $product->has_active_variants) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => [
                            'This product has no available variants.',
                        ],
                    ]);
                }

                if ($product->has_active_variants) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Select a product variant.',
                        ],
                    ]);
                }


                $unitPrice = (int) $product->price_cents;
            }

            if ($unitPrice < 0 || $unitPrice > OrderMoneyLimits::MAX_CENTS) {
                throw ValidationException::withMessages([
                    "items.{$index}" => [
                        'Invalid product price.',
                    ],
                ]);
            }

            $quantity = (int) $item['quantity'];

            if ($quantity < 1) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => [
                        'Invalid product quantity.',
                    ],
                ]);
            }

            // Check before multiplying to keep the result within the DB column range.
            if ($unitPrice > intdiv(OrderMoneyLimits::MAX_CENTS, $quantity)) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => [
                        'Стойността на този артикул надвишава допустимия лимит.',
                    ],
                ]);
            }

            $lineTotal = $unitPrice * $quantity;

            // Check the combined order total before adding another line.
            if ($lineTotal > OrderMoneyLimits::MAX_CENTS - $subtotalCents) {
                throw ValidationException::withMessages([
                    'items' => [
                        'Общата стойност на поръчката надвишава допустимия лимит.',
                    ],
                ]);
            }

            $subtotalCents += $lineTotal;

            $resolvedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_variant_id' => $variant?->id,
                'variant_name' => $variant?->name,
                'image_front' => $variant && is_array($variant->images)
                    ? ($variant->images['front'] ?? null)
                    : null,
                'quantity' => $quantity,
                'unit_price_cents' => $unitPrice,
                'line_total_cents' => $lineTotal,
                'customization' => $item['customization'] ?? null,
            ];
        }

        return [
            'items' => $resolvedItems,
            'subtotal_cents' => $subtotalCents,
        ];
    }
}
