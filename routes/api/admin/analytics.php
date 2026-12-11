<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Analytics\AdminAnalyticsController;

Route::get('/analytics/overview', [AdminAnalyticsController::class, 'overview'])->middleware('permission:analytics.view');

Route::get('/analytics/cards', [AdminAnalyticsController::class, 'cards'])->middleware('permission:analytics.view');

Route::get('/analytics/cards/{uid}/stats', [
  AdminAnalyticsController::class,
  'cardStats',
])->middleware('permission:analytics.view');
