<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        Request $request,
        Product $product
    ): JsonResponse {
        $data = $request->validate([
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_variants', 'slug')
                    ->where('product_id', $product->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'price_cents' => [
                'required',
                'integer',
                'min:0',
                'max:4294967295',
            ],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_custom_design' => ['sometimes', 'boolean'],
            'images' => ['nullable', 'array'],
            'meta' => ['nullable', 'array'],
        ]);

        $variant = $product->variants()->create($data);

        return response()->json($variant, 201);
    }

    public function update(
        Request $request,
        Product $product,
        ProductVariant $variant
    ): JsonResponse {
        $this->ensureBelongsToProduct($product, $variant);

        $data = $request->validate([
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('product_variants', 'slug')
                    ->where('product_id', $product->id)
                    ->ignore($variant->id),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'price_cents' => [
                'sometimes',
                'integer',
                'min:0',
                'max:4294967295',
            ],
            'sort_order' => [
                'sometimes',
                'integer',
                'min:0',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
            'is_custom_design' => [
                'sometimes',
                'boolean',
            ],
            'images' => ['sometimes', 'nullable', 'array'],
            'meta' => ['sometimes', 'nullable', 'array'],
        ]);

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
        Request $request,
        Product $product
    ): JsonResponse {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('product_variants', 'id')
                    ->where('product_id', $product->id),
            ],
        ]);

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
