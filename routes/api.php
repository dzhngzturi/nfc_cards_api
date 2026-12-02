<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\CardController;
use App\Http\Controllers\Api\PublicLeadController;
use App\Http\Controllers\Api\AdminCardController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\PublicCardEventController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\AdminAnalyticsController;
use App\Http\Controllers\Api\PublicInquiryController;
use App\Http\Controllers\Api\AdminInquiryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\ContactLeadController;
use App\Http\Controllers\Api\PublicSiteController;
use App\Http\Controllers\Api\AdminSiteSectionController;
use App\Http\Controllers\Api\AdminSiteMediaController;
use App\Http\Controllers\Api\AdminOrderController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\AdminCategoryController;
use App\Http\Controllers\Api\AdminProductController;
use App\Http\Controllers\Api\AdminProductVariantController;
use App\Http\Controllers\Api\PaymentSettingsController;
use App\Http\Controllers\Api\AdminSubscriptionController;
use App\Http\Controllers\Api\AdminSubscriptionNotificationController;
use App\Http\Controllers\Api\SubscriptionController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
| Достъпни без потребителски акаунт.
*/

// Authentication — само вход
Route::post('/login', [AuthController::class, 'login'])
  ->middleware('throttle:10,1');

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

/*
|--------------------------------------------------------------------------
| AUTHENTICATED USER ROUTES
|--------------------------------------------------------------------------
| Клиентът управлява информацията си.
| Не може да създава, активира или изтрива NFC карти.
*/

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {

  /*
    |--------------------------------------------------------------------------
    | AUTH
    |--------------------------------------------------------------------------
    */

  Route::get('/me', [AuthController::class, 'me']);
  Route::post('/logout', [AuthController::class, 'logout']);

  /*
    |--------------------------------------------------------------------------
    | PROFILE
    |--------------------------------------------------------------------------
    | Един клиент — един основен дигитален профил.
    */

  Route::get('/profile', [ProfileController::class, 'show']);
  Route::put('/profile', [ProfileController::class, 'update']);

  // Avatar
  Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar']);
  Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar']);

  // Cover
  Route::post('/profile/cover', [ProfileController::class, 'uploadCover']);
  Route::delete('/profile/cover', [ProfileController::class, 'deleteCover']);

  /*
    |--------------------------------------------------------------------------
    | USER UPLOADS
    |--------------------------------------------------------------------------
    */

  Route::post('/uploads', [UploadController::class, 'store'])
    ->middleware('throttle:10,1');

  /*
    |--------------------------------------------------------------------------
    | USER CARDS — READ ONLY
    |--------------------------------------------------------------------------
    | Само преглед на собствените NFC/QR карти.
    | Създаването и управлението са в /admin/cards.
    */

  Route::get('/cards', [CardController::class, 'index']);
  Route::get('/cards/{card}', [CardController::class, 'show']);

  /*
    |--------------------------------------------------------------------------
    | USER DASHBOARD
    |--------------------------------------------------------------------------
    */

  Route::get('/dashboard/overview', [DashboardController::class, 'overview']);

  Route::get('/dashboard/subscription', [SubscriptionController::class, 'show']);

  Route::get('/dashboard/cards', [DashboardController::class, 'cards']);

  Route::get('/dashboard/cards/{uid}/stats', [
    DashboardController::class,
    'cardStats',
  ]);

  /*
    |--------------------------------------------------------------------------
    | USER LEADS
    |--------------------------------------------------------------------------
    | Контакти, получени чрез NFC/QR визитките.
    */

  Route::get('/dashboard/leads', [ContactLeadController::class, 'index']);

  Route::get('/dashboard/leads/{lead}', [ContactLeadController::class, 'show']);

  Route::delete('/dashboard/leads/{lead}', [ContactLeadController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| ADMIN ROUTES
|--------------------------------------------------------------------------
| Само администратор.
| Управление на клиенти, карти, CMS и статистики.
*/

Route::middleware(['auth:sanctum', 'account.active', 'admin'])
  ->prefix('admin')
  ->group(function () {

    /*
|--------------------------------------------------------------------------
| ADMIN CATEGORIES
|--------------------------------------------------------------------------
| Управление на продуктовите категории.
*/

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

    /*
        |--------------------------------------------------------------------------
        | CMS SECTIONS
        |--------------------------------------------------------------------------
        */

    Route::get('/site/sections', [AdminSiteSectionController::class, 'index'])->middleware('permission:site.manage');

    Route::get('/site/sections/trashed', [AdminSiteSectionController::class, 'trashed'])->middleware('permission:site.manage');

    Route::post('/site/sections/reorder', [AdminSiteSectionController::class, 'reorder'])->middleware('permission:site.manage');

    Route::post('/site/sections/{siteSection}/duplicate', [
      AdminSiteSectionController::class,
      'duplicate',
    ])->middleware('permission:site.manage');

    Route::post('/site/sections/{id}/restore', [
      AdminSiteSectionController::class,
      'restore',
    ])->whereNumber('id')->middleware('permission:site.manage');

    Route::get('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'show'])->middleware('permission:site.manage');

    Route::post('/site/sections', [AdminSiteSectionController::class, 'store'])->middleware('permission:site.manage');

    Route::put('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'update'])->middleware('permission:site.manage');

    Route::patch('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'update'])->middleware('permission:site.manage');

    Route::delete('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'destroy'])->middleware('permission:site.manage');

    /*
        |--------------------------------------------------------------------------
        | CMS MEDIA
        |--------------------------------------------------------------------------
        */

    Route::post('/site/media', [AdminSiteMediaController::class, 'store'])
      ->middleware('throttle:10,1')->middleware('permission:site.manage');

    /*
        |--------------------------------------------------------------------------
        | ADMIN ANALYTICS
        |--------------------------------------------------------------------------
        */

    Route::get('/analytics/overview', [AdminAnalyticsController::class, 'overview'])->middleware('permission:analytics.view');

    Route::get('/analytics/cards', [AdminAnalyticsController::class, 'cards'])->middleware('permission:analytics.view');

    Route::get('/analytics/cards/{uid}/stats', [
      AdminAnalyticsController::class,
      'cardStats',
    ])->middleware('permission:analytics.view');

    /*
        |--------------------------------------------------------------------------
        | ADMIN CARDS
        |--------------------------------------------------------------------------
        | Само администраторът издава и управлява NFC/QR карти.
        */

    Route::get('/cards', [AdminCardController::class, 'index'])->middleware('permission:cards.manage');

    Route::post('/cards', [AdminCardController::class, 'store'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

    Route::put('/cards/{card}', [AdminCardController::class, 'update'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

    Route::post('/cards/{card}/activate-subscription', [AdminCardController::class, 'activateSubscription'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

    Route::delete('/cards/{card}', [AdminCardController::class, 'destroy'])->middleware('permission:cards.manage');

    /*
        |--------------------------------------------------------------------------
        | ADMIN USERS
        |--------------------------------------------------------------------------
        | Само администраторът създава клиентски акаунти.
        */

    Route::middleware('super_admin')->group(function () {
      Route::get('/staff', [\App\Http\Controllers\Api\AdminStaffController::class, 'index']);
      Route::post('/staff', [\App\Http\Controllers\Api\AdminStaffController::class, 'store']);
      Route::patch('/staff/{user}', [\App\Http\Controllers\Api\AdminStaffController::class, 'update']);
      Route::patch('/staff/{user}/permissions', [\App\Http\Controllers\Api\AdminStaffController::class, 'permissions']);
      Route::patch('/staff/{user}/status', [\App\Http\Controllers\Api\AdminStaffController::class, 'status']);
      Route::delete('/staff/{user}', [\App\Http\Controllers\Api\AdminStaffController::class, 'destroy']);
    });

    Route::get('/users', [AdminUserController::class, 'index'])->middleware('permission:users.manage');

    Route::post('/users', [AdminUserController::class, 'store'])->middleware('permission:users.manage');

    Route::put('/users/{user}', [AdminUserController::class, 'update'])->middleware('permission:users.manage');

    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->middleware('permission:users.manage');

    /*
        |--------------------------------------------------------------------------
        | ADMIN INQUIRIES
        |--------------------------------------------------------------------------
        */

    Route::get('/inquiries', [AdminInquiryController::class, 'index'])->middleware('permission:inquiries.manage');

    Route::get('/inquiries/{inquiry}', [AdminInquiryController::class, 'show'])->middleware('permission:inquiries.manage');

    Route::patch('/inquiries/{inquiry}', [AdminInquiryController::class, 'update'])->middleware('permission:inquiries.manage');

    Route::delete('/inquiries/{id}', [AdminInquiryController::class, 'destroy'])->middleware('permission:inquiries.manage');


    /*
      |--------------------------------------------------------------------------
      | ADMIN ORDERS
      |--------------------------------------------------------------------------
      | Само администраторът управлява поръчките.
      */
    // ADMIN PAYMENT SETTINGS
    Route::get('/payment-settings', [PaymentSettingsController::class, 'index'])->middleware('super_admin');

    Route::put('/payment-settings', [PaymentSettingsController::class, 'update'])->middleware('super_admin');

    Route::get('/orders', [AdminOrderController::class, 'index'])->middleware('permission:orders.manage');

    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])
      ->whereNumber('order')->middleware('permission:orders.manage');

    Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])
      ->whereNumber('order')->middleware('permission:orders.manage');

    Route::post('/orders/{order}/confirm-manually', [AdminOrderController::class, 'confirmManually'])
      ->whereNumber('order')->middleware('permission:orders.manage');

    Route::post('/orders/{order}/mark-paid', [AdminOrderController::class, 'markAsPaid'])->whereNumber('order')->middleware('permission:orders.manage')->middleware('permission:payments.confirm');

    Route::post('/orders/{order}/resend-confirmation', [AdminOrderController::class, 'resendConfirmation',])
      ->middleware('throttle:5,1')->whereNumber('order')->middleware('permission:orders.manage');


    /*
      |--------------------------------------------------------------------------
      | ADMIN SUBSCRIPTIONS
      |--------------------------------------------------------------------------
      */
    Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->middleware('permission:subscriptions.manage');
    Route::get('/subscriptions/{profile}/renew-preview', [AdminSubscriptionController::class, 'preview'])->middleware('permission:subscriptions.manage');
    Route::post('/subscriptions/{profile}/renew', [AdminSubscriptionController::class, 'renew'])->middleware('permission:subscriptions.manage')->middleware('permission:payments.confirm');

    /*
|--------------------------------------------------------------------------
| ADMIN SUBSCRIPTION NOTIFICATIONS
|--------------------------------------------------------------------------
*/

    Route::get('/subscription-notifications', [
      AdminSubscriptionNotificationController::class,
      'index',
    ])->middleware('permission:notifications.manage');

    Route::get('/subscription-notifications/unread-count', [
      AdminSubscriptionNotificationController::class,
      'unreadCount',
    ])->middleware('permission:notifications.manage');

    Route::patch('/subscription-notifications/read-all', [
      AdminSubscriptionNotificationController::class,
      'markAllAsRead',
    ])->middleware('permission:notifications.manage');

    Route::patch('/subscription-notifications/{notification}/read', [
      AdminSubscriptionNotificationController::class,
      'markAsRead',
    ])->whereNumber('notification')->middleware('permission:notifications.manage');
  });
