<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Users\AdminUserController;

Route::get('/users', [AdminUserController::class, 'index'])->middleware('permission:users.manage');

Route::post('/users', [AdminUserController::class, 'store'])->middleware('permission:users.manage');

Route::put('/users/{user}', [AdminUserController::class, 'update'])->middleware('permission:users.manage');

Route::patch('/users/{user}/status', [AdminUserController::class, 'status'])->middleware('permission:users.manage');

Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->middleware('permission:users.manage');
