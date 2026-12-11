<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['sometimes', 'string', 'max:100'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $products = Product::query()
            ->active()
            ->with([
                'category',
                'variants' => fn($query) =>
                $query->where('is_active', true)
                    ->orderBy('sort_order'),
            ])
            ->when(
                isset($data['type']),
                fn($query) => $query->where('type', $data['type'])
            )
            ->when(
                isset($data['category_id']),
                fn($query) => $query->where(
                    'category_id',
                    $data['category_id']
                )
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(
            $products->map(
                fn($product) =>
                $this->formatProduct($product)
            )->values()
        );
    }

    public function show(string $slug): JsonResponse
    {
        $product = Product::query()
            ->active()
            ->where('slug', $slug)
            ->with([
                'category',
                'variants' => fn($query) =>
                $query->where('is_active', true)
                    ->orderBy('sort_order'),
            ])
            ->firstOrFail();

        return response()->json(
            $this->formatProduct($product)
        );
    }

    private function formatProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'type' => $product->type,
            'price_cents' => $product->price_cents,

            'category_id' => $product->category_id,

            'category' => $product->category
                ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                    'image_url' => $product->category->image_url,
                ]
                : null,

            'variants' => $product->variants
                ->map(fn($variant) => [
                    'id' => $variant->id,
                    'slug' => $variant->slug,
                    'name' => $variant->name,
                    'price_cents' => $variant->price_cents,
                    'is_custom_design' => $variant->is_custom_design,
                    'images' => $variant->images,
                ])
                ->values(),
        ];
    }
}
