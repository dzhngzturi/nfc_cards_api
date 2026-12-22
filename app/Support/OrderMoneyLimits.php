<?php

namespace App\Support;

final class OrderMoneyLimits
{
    // Maximum value of MariaDB/MySQL UNSIGNED INT monetary columns.
    public const MAX_CENTS = 4_294_967_295;
}
