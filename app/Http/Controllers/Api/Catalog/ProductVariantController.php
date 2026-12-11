<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;

class ProductVariantController extends Controller
{
    public function show(ProductVariant $id): JsonResponse
    {
        $variant = ProductVariant::query()
            ->with('product')
            ->whereKey($id->id)
            ->where('is_active', true)
            ->whereHas('product', function ($query) {
                $query->where('is_active', true);
            })
            ->firstOrFail();

        return response()->json([
            'id' => $variant->id,
            'slug' => $variant->slug,
            'name' => $variant->name,
            'price_cents' => $variant->price_cents,
            'is_custom_design' => $variant->is_custom_design,
            'images' => $variant->images,
            'product' => [
                'id' => $variant->product->id,
                'name' => $variant->product->name,
                'slug' => $variant->product->slug,
                'description' => $variant->product->description,
            ],
        ]);
    }
}
