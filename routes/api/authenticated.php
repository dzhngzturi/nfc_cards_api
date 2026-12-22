<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Profile\ProfileController;
use App\Http\Controllers\Api\Cards\CardController;
use App\Http\Controllers\Api\Dashboard\DashboardController;
use App\Http\Controllers\Api\Media\UploadController;
use App\Http\Controllers\Api\Cards\ContactLeadController;
use App\Http\Controllers\Api\Subscriptions\SubscriptionController;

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

// Compatibility endpoint: use the same scoped dashboard overview.
Route::get('/dashboard/cards', [DashboardController::class, 'overview']);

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
