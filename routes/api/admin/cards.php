<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Cards\AdminCardController;

Route::get('/cards', [AdminCardController::class, 'index'])->middleware('permission:cards.manage');

Route::get('/cards/owner-options', [AdminCardController::class, 'ownerOptions'])
    ->middleware('permission:cards.manage')
    ->middleware('permission:subscriptions.manage');

Route::post('/cards', [AdminCardController::class, 'store'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

Route::put('/cards/{card}', [AdminCardController::class, 'update'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

Route::post('/cards/{card}/activate-subscription', [AdminCardController::class, 'activateSubscription'])->middleware('permission:cards.manage')->middleware('permission:subscriptions.manage');

Route::delete('/cards/{card}', [AdminCardController::class, 'destroy'])->middleware('permission:cards.manage');
