<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Catalog\AdminCategoryController;
use App\Http\Controllers\Api\Admin\Catalog\AdminProductController;
use App\Http\Controllers\Api\Admin\Catalog\AdminProductVariantController;

Route::get('/categories', [AdminCategoryController::class, 'index'])->middleware('permission:categories.manage');

    Route::post('/categories', [AdminCategoryController::class, 'store'])->middleware('permission:categories.manage');

    Route::post('/categories/reorder', [AdminCategoryController::class, 'reorder'])->middleware('permission:categories.manage');

    Route::get('/categories/{category}', [AdminCategoryController::class, 'show'])
      ->whereNumber('category')->middleware('permission:categories.manage');

    Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])
      ->whereNumber('category')->middleware('permission:categories.manage');

    Route::patch('/categories/{category}', [AdminCategoryController::class, 'update'])
      ->whereNumber('category')->middleware('permission:categories.manage');

    Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])
      ->whereNumber('category')->middleware('permission:categories.manage');



    /*
|--------------------------------------------------------------------------
| ADMIN PRODUCTS
|--------------------------------------------------------------------------
| Управление на продуктите.
*/

    Route::get('/products', [AdminProductController::class, 'index'])->middleware('permission:products.manage');

    Route::get('/products/category-options', [AdminProductController::class, 'categoryOptions'])
      ->middleware('permission:products.manage');

    Route::post('/products', [AdminProductController::class, 'store'])->middleware('permission:products.manage');

    Route::post('/products/reorder', [AdminProductController::class, 'reorder'])->middleware('permission:products.manage');

    Route::get('/products/{product}', [AdminProductController::class, 'show'])
      ->whereNumber('product')->middleware('permission:products.manage');

    Route::put('/products/{product}', [AdminProductController::class, 'update'])
      ->whereNumber('product')->middleware('permission:products.manage');

    Route::patch('/products/{product}', [AdminProductController::class, 'update'])
      ->whereNumber('product')->middleware('permission:products.manage');

    Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])
      ->whereNumber('product')->middleware('permission:products.manage');




    /*
|--------------------------------------------------------------------------
| ADMIN PRODUCT VARIANTS
|--------------------------------------------------------------------------
| Управление на вариантите на продуктите.
*/

    Route::get('/products/{product}/variants', [
      AdminProductVariantController::class,
      'index',
    ])->whereNumber('product')->middleware('permission:products.manage');

    Route::post('/products/{product}/variants', [
      AdminProductVariantController::class,
      'store',
    ])->whereNumber('product')->middleware('permission:products.manage');

    Route::post('/products/{product}/variants/reorder', [
      AdminProductVariantController::class,
      'reorder',
    ])->whereNumber('product')->middleware('permission:products.manage');

    Route::get('/products/{product}/variants/{variant}', [
      AdminProductVariantController::class,
      'show',
    ])->whereNumber('product')->whereNumber('variant')->middleware('permission:products.manage');

    Route::put('/products/{product}/variants/{variant}', [
      AdminProductVariantController::class,
      'update',
    ])->whereNumber('product')->whereNumber('variant')->middleware('permission:products.manage');

    Route::patch('/products/{product}/variants/{variant}', [
      AdminProductVariantController::class,
      'update',
    ])->whereNumber('product')->whereNumber('variant')->middleware('permission:products.manage');

    Route::delete('/products/{product}/variants/{variant}', [
      AdminProductVariantController::class,
      'destroy',
    ])->whereNumber('product')->whereNumber('variant')->middleware('permission:products.manage');
