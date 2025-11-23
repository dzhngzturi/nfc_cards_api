<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\CardController;


// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

Route::get('/public/cards/{uid}', [CardController::class, 'scan']);




// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me',      [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    
    // profile
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);


    // Cards
    Route::get('/cards',            [CardController::class, 'index']);
    Route::post('/cards',           [CardController::class, 'store']);
    Route::get('/cards/{card}',     [CardController::class, 'show']);
    Route::put('/cards/{card}',     [CardController::class, 'update']);
    Route::delete('/cards/{card}',  [CardController::class, 'destroy']);
});
