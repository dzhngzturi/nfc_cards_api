<?php

namespace App\Http\Controllers\Api\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\StoreProductVariantRequest;
use App\Http\Requests\Admin\Catalog\UpdateProductVariantRequest;
use App\Http\Requests\Admin\Catalog\ReorderProductVariantsRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminProductVariantController extends Controller
{
    public function index(Product $product): JsonResponse
    {
        return response()->json(
            $product->variants()
                ->orderBy('id')
                ->get()
        );
    }

    public function show(
        Product $product,
        ProductVariant $variant
    ): JsonResponse {
        $this->ensureBelongsToProduct($product, $variant);

        return response()->json($variant);
    }

    public function store(
        StoreProductVariantRequest $request,
        Product $product
    ): JsonResponse {
        $data = $request->validated();

        $variant = $product->variants()->create($data);

        return response()->json($variant, 201);
    }

    public function update(
        UpdateProductVariantRequest $request,
        Product $product,
        ProductVariant $variant
    ): JsonResponse {
        $this->ensureBelongsToProduct($product, $variant);

        $data = $request->validated();

        $variant->update($data);

        return response()->json($variant->fresh());
    }

    /**
     * DELETE означава деактивиране.
     */
    public function destroy(
        Product $product,
        ProductVariant $variant
    ): JsonResponse {
        $this->ensureBelongsToProduct($product, $variant);

        $variant->update([
            'is_active' => false,
        ]);

        return response()->json([
            'message' => 'Variant deactivated successfully.',
        ]);
    }

    public function reorder(
        ReorderProductVariantsRequest $request,
        Product $product
    ): JsonResponse {
        $data = $request->validated();

        DB::transaction(function () use ($data, $product) {
            foreach ($data['ids'] as $position => $id) {
                $product->variants()
                    ->whereKey($id)
                    ->update([
                        'sort_order' => $position,
                    ]);
            }
        });

        return response()->json([
            'message' => 'Variants reordered successfully.',
        ]);
    }

    private function ensureBelongsToProduct(
        Product $product,
        ProductVariant $variant
    ): void {
        abort_unless(
            $variant->product_id === $product->id,
            404
        );
    }
}
