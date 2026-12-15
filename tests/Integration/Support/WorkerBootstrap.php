<?php

use Illuminate\Contracts\Console\Kernel;
use Tests\Integration\Support\IntegrationDatabaseGuard;

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

function bootstrapIntegrationWorker()
{
    putenv('APP_ENV=testing');

    $_ENV['APP_ENV'] = 'testing';
    $_SERVER['APP_ENV'] = 'testing';

    $app = require dirname(__DIR__, 3) . '/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    IntegrationDatabaseGuard::ensureSafeDatabase();
    return $app;
}
