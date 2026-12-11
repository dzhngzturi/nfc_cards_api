<?php

use Illuminate\Support\Facades\Route;

require __DIR__ . '/api/public.php';

Route::middleware(['auth:sanctum', 'account.active'])
    ->group(__DIR__ . '/api/authenticated.php');

Route::middleware(['auth:sanctum', 'account.active', 'admin'])
    ->prefix('admin')
    ->group(function () {
        require __DIR__ . '/api/admin/catalog.php';
        require __DIR__ . '/api/admin/site.php';
        require __DIR__ . '/api/admin/analytics.php';
        require __DIR__ . '/api/admin/cards.php';
        require __DIR__ . '/api/admin/staff.php';
        require __DIR__ . '/api/admin/users.php';
        require __DIR__ . '/api/admin/inquiries.php';
        require __DIR__ . '/api/admin/payments.php';
        require __DIR__ . '/api/admin/orders.php';
        require __DIR__ . '/api/admin/subscriptions.php';
        require __DIR__ . '/api/admin/notifications.php';
    });
