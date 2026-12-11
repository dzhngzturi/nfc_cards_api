<?php

use Illuminate\Support\Facades\Route;

Route::middleware('super_admin')->group(function () {
  Route::get('/staff', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'index']);
  Route::post('/staff', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'store']);
  Route::patch('/staff/{user}', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'update']);
  Route::patch('/staff/{user}/permissions', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'permissions']);
  Route::patch('/staff/{user}/status', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'status']);
  Route::delete('/staff/{user}', [\App\Http\Controllers\Api\Admin\Users\AdminStaffController::class, 'destroy']);
});
