<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

class DatabaseConnectionTest extends IntegrationTestCase
{
    public function test_integration_database_is_isolated(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            'mysql',
            config('database.default')
        );

        $this->assertSame(
            'nfc_cards_api_testing',
            DB::selectOne('SELECT DATABASE() AS db')->db
        );
    }
}
