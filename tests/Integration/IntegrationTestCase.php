<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureSafeDatabase();
    }

    protected function ensureSafeDatabase(): void
    {
        \Tests\Integration\Support\IntegrationDatabaseGuard::ensureSafeDatabase();
    }
}
