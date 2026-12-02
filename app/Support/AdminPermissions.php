<?php

namespace App\Support;

final class AdminPermissions
{
    public const ALL = [
        'users.manage',
        'cards.manage',
        'subscriptions.manage',
        'payments.confirm',
        'orders.manage',
        'products.manage',
        'categories.manage',
        'site.manage',
        'analytics.view',
        'inquiries.manage',
        'notifications.manage',
    ];
}
