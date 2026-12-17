<?php

namespace App\Http\Controllers\Api\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\StoreCategoryRequest;
use App\Http\Requests\Admin\Catalog\UpdateCategoryRequest;
use App\Http\Requests\Admin\Catalog\ReorderCategoriesRequest;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Category::query()
                ->withCount('products')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
        );
    }

    public function show(Category $category): JsonResponse
    {
        return response()->json(
            $category->loadCount('products')
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        if ($data['slug'] === '') {
            return response()->json([
                'message' => 'Invalid category slug.',
            ], 422);
        }

        $request->merge(['slug' => $data['slug']]);

        $request->validate([
            'slug' => ['required', 'unique:categories,slug'],
        ]);

        $category = Category::create($data);

        return response()->json($category, 201);
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $data = $request->validated();

        $category->update($data);

        return response()->json($category->fresh());
    }


    public function destroy(Category $category): JsonResponse
    {
        return DB::transaction(function () use ($category) {
            $category = Category::query()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($category->products()->exists()) {
                return response()->json([
                    'message' => 'Category contains products and cannot be deleted. Move the products to another category first.',
                ], 409);
            }

            $category->delete();

            return response()->json([
                'message' => 'Category deleted successfully.',
            ]);
        });
    }


    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $position => $id) {
                Category::whereKey($id)->update([
                    'sort_order' => $position,
                ]);
            }
        });

        return response()->json([
            'message' => 'Categories reordered successfully.',
        ]);
    }
}
