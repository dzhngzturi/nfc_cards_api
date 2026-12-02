<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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

    public function show(Product $product): JsonResponse
    {
        return response()->json(
            $product->load(['category', 'variants'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'unique:products,slug',
            ],
            'description' => ['nullable', 'string'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'type' => ['required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['slug'] = $data['slug']
            ?? Str::slug($data['name']);

        if ($data['slug'] === '') {
            return response()->json([
                'message' => 'Invalid product slug.',
            ], 422);
        }

        $request->merge(['slug' => $data['slug']]);

        $request->validate([
            'slug' => ['required', 'unique:products,slug'],
        ]);

        $product = Product::create($data);

        return response()->json(
            $product->load(['category', 'variants']),
            201
        );
    }

    public function update(
        Request $request,
        Product $product
    ): JsonResponse {
        $data = $request->validate([
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'slug')
                    ->ignore($product->id),
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'price_cents' => [
                'sometimes',
                'integer',
                'min:0',
            ],
            'type' => [
                'sometimes',
                'required',
                'string',
                'max:100',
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
        ]);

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

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:products,id',
            ],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $position => $id) {
                Product::whereKey($id)->update([
                    'sort_order' => $position,
                ]);
            }
        });

        return response()->json([
            'message' => 'Products reordered successfully.',
        ]);
    }
}
