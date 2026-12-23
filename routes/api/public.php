<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Cards\CardController;
use App\Http\Controllers\Api\Cards\PublicLeadController;
use App\Http\Controllers\Api\Cards\PublicCardEventController;
use App\Http\Controllers\Api\Inquiries\PublicInquiryController;
use App\Http\Controllers\Api\Catalog\ProductController;
use App\Http\Controllers\Api\Orders\OrderController;
use App\Http\Controllers\Api\Catalog\ProductVariantController;
use App\Http\Controllers\Api\Media\UploadController;
use App\Http\Controllers\Api\Site\PublicSiteController;
use App\Http\Controllers\Api\Catalog\CategoryController;
use App\Http\Controllers\Api\Orders\PaymentSettingsController;

// Authentication — само вход
Route::post('/login', [AuthController::class, 'login'])
  ->middleware('throttle:auth-login');

// Public website CMS
Route::get('/public/site-sections', [PublicSiteController::class, 'index']);

// Public payment methods
Route::get('/public/payment-methods', [PaymentSettingsController::class, 'publicIndex']);

// NFC + QR — един UID, една дигитална визитка
Route::get('/public/cards/{uid}', [CardController::class, 'scan'])
  ->middleware('throttle:120,1');

// Public card leads
Route::post('/public/cards/{uid}/lead', [PublicLeadController::class, 'store'])
  ->middleware('throttle:public-card-lead');

// Public card analytics events
Route::post('/public/cards/{uid}/events', [PublicCardEventController::class, 'store'])
  ->middleware('throttle:card-events');

// Website inquiries
Route::post('/public/inquiries', [PublicInquiryController::class, 'store']);


/*|--------------------------------------------------------------------------
  | PUBLIC CATEGORIES   */

Route::get('/categories', [CategoryController::class, 'index']);

/*
|--------------------------------------------------------------------------
| PUBLIC PRODUCTS
|--------------------------------------------------------------------------
*/

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{slug}', [ProductController::class, 'show']);

Route::get('/variants/{id}', [ProductVariantController::class, 'show']);

/*
|--------------------------------------------------------------------------
| PUBLIC ORDERS
|--------------------------------------------------------------------------
*/

Route::middleware('throttle:orders')->group(function () {
  Route::post('/orders', [OrderController::class, 'store']);
});

// Public product-personalization logo uploads (guest checkout).
Route::post('/public/product-logo-upload', [UploadController::class, 'store'])
  ->middleware('throttle:5,1');

// Keep existing order endpoints
Route::get('/orders/confirm', [OrderController::class, 'confirm']);
Route::get('/orders/{id}', [OrderController::class, 'show']);
