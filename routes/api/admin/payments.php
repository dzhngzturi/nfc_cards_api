<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Orders\PaymentSettingsController;

Route::get('/payment-settings', [PaymentSettingsController::class, 'index'])->middleware('super_admin');

Route::put('/payment-settings', [PaymentSettingsController::class, 'update'])->middleware('super_admin');
