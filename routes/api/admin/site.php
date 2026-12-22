<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Site\AdminSiteSectionController;
use App\Http\Controllers\Api\Admin\Site\AdminSiteMediaController;
use App\Http\Middleware\MediaUploadPermissionMiddleware;

Route::get('/site/sections', [AdminSiteSectionController::class, 'index'])->middleware('permission:site.manage');

Route::get('/site/sections/trashed', [AdminSiteSectionController::class, 'trashed'])->middleware('permission:site.manage');

Route::post('/site/sections/reorder', [AdminSiteSectionController::class, 'reorder'])->middleware('permission:site.manage');

Route::post('/site/sections/{siteSection}/duplicate', [
  AdminSiteSectionController::class,
  'duplicate',
])->middleware('permission:site.manage');

Route::post('/site/sections/{id}/restore', [
  AdminSiteSectionController::class,
  'restore',
])->whereNumber('id')->middleware('permission:site.manage');

Route::get('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'show'])->middleware('permission:site.manage');

Route::post('/site/sections', [AdminSiteSectionController::class, 'store'])->middleware('permission:site.manage');

Route::put('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'update'])->middleware('permission:site.manage');

Route::patch('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'update'])->middleware('permission:site.manage');

Route::delete('/site/sections/{siteSection}', [AdminSiteSectionController::class, 'destroy'])->middleware('permission:site.manage');

/*
    |--------------------------------------------------------------------------
    | CMS MEDIA
    |--------------------------------------------------------------------------
    */

Route::post('/site/media', [AdminSiteMediaController::class, 'store'])
  ->middleware(['throttle:10,1', MediaUploadPermissionMiddleware::class]);
