<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Subscriptions\AdminSubscriptionController;

Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->middleware('permission:subscriptions.manage');
Route::get('/subscriptions/{profile}/renew-preview', [AdminSubscriptionController::class, 'preview'])->middleware('permission:subscriptions.manage');
Route::post('/subscriptions/{profile}/renew', [AdminSubscriptionController::class, 'renew'])->middleware('permission:subscriptions.manage')->middleware('permission:payments.confirm');
