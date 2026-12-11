<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Inquiries\AdminInquiryController;

Route::get('/inquiries', [AdminInquiryController::class, 'index'])->middleware('permission:inquiries.manage');

Route::get('/inquiries/{inquiry}', [AdminInquiryController::class, 'show'])->middleware('permission:inquiries.manage');

Route::patch('/inquiries/{inquiry}', [AdminInquiryController::class, 'update'])->middleware('permission:inquiries.manage');

Route::delete('/inquiries/{id}', [AdminInquiryController::class, 'destroy'])->middleware('permission:inquiries.manage');
