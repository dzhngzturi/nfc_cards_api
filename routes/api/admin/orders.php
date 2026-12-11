<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Orders\AdminOrderController;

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
