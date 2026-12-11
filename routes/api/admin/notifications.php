<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\Subscriptions\AdminSubscriptionNotificationController;

Route::get('/subscription-notifications', [
  AdminSubscriptionNotificationController::class,
  'index',
])->middleware('permission:notifications.manage');

Route::get('/subscription-notifications/unread-count', [
  AdminSubscriptionNotificationController::class,
  'unreadCount',
])->middleware('permission:notifications.manage');

Route::patch('/subscription-notifications/read-all', [
  AdminSubscriptionNotificationController::class,
  'markAllAsRead',
])->middleware('permission:notifications.manage');

Route::patch('/subscription-notifications/{notification}/read', [
  AdminSubscriptionNotificationController::class,
  'markAsRead',
])->whereNumber('notification')->middleware('permission:notifications.manage');
