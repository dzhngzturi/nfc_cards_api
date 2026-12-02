<?php

use Illuminate\Support\Facades\Route;
use App\Mail\SubscriptionExpirationMail;

Route::get('/', function () {
    return view('welcome');
});

if (app()->environment('local')) {
    Route::get('/preview/subscription-email', function () {
        return new SubscriptionExpirationMail(
            customerName: 'Иван Иванов',
            daysRemaining: 30,
            expirationDate: '24.12.2026 г.'
        );
    });
}
