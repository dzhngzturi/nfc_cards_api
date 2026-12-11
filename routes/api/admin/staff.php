<?php

use Illuminate\Support\Facades\Route;

Route::middleware('super_admin')->group(function () {
  Route::get('/staff', [\App\Http\Controllers\Api\AdminStaffController::class, 'index']);
  Route::post('/staff', [\App\Http\Controllers\Api\AdminStaffController::class, 'store']);
  Route::patch('/staff/{user}', [\App\Http\Controllers\Api\AdminStaffController::class, 'update']);
  Route::patch('/staff/{user}/permissions', [\App\Http\Controllers\Api\AdminStaffController::class, 'permissions']);
  Route::patch('/staff/{user}/status', [\App\Http\Controllers\Api\AdminStaffController::class, 'status']);
  Route::delete('/staff/{user}', [\App\Http\Controllers\Api\AdminStaffController::class, 'destroy']);
});
