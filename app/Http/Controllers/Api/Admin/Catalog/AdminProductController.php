<?php

namespace App\Http\Controllers\Api\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\StoreProductRequest;
use App\Http\Requests\Admin\Catalog\UpdateProductRequest;
use App\Http\Requests\Admin\Catalog\ReorderProductsRequest;
use App\Models\Category;
use App\Models\Product;
use App\Support\OrderedIds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $products = Product::query()
            ->with(['category', 'variants'])
            ->when(
                $request->filled('category_id'),
                fn($q) => $q->where('category_id', $request->category_id)
            )
            ->when(
                $request->filled('type'),
                fn($q) => $q->where('type', $request->type)
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json($products);
    }

    /** Minimal lookup for a staff member managing products, not categories. */
    public function categoryOptions(): JsonResponse
    {
        return response()->json(
            Category::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name'])
        );
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(
            $product->load(['category', 'variants'])
        );
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->productData();

        $product = Product::create($data);

        return response()->json(
            $product->load(['category', 'variants']),
            201
        );
    }

    public function update(
        UpdateProductRequest $request,
        Product $product
    ): JsonResponse {
        $data = $request->validated();

        $product->update($data);

        return response()->json(
            $product->fresh()->load(['category', 'variants'])
        );
    }

    /**
     * DELETE означава деактивиране.
     * Продуктът и вариантите остават в базата.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->update([
            'is_active' => false,
        ]);

        return response()->json([
            'message' => 'Product deactivated successfully.',
        ]);
    }

    public function reorder(ReorderProductsRequest $request): JsonResponse
    {
        $data = $request->validated();

        OrderedIds::apply(Product::query(), $data['ids']);

        return response()->json([
            'message' => 'Products reordered successfully.',
        ]);
    }
}
