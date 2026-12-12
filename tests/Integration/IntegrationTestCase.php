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
        if (! app()->environment('testing')) {
            throw new RuntimeException(
                'Integration tests require the testing environment.'
            );
        }

        if (config('database.default') !== 'mysql') {
            throw new RuntimeException(
                'Integration tests require the MySQL connection.'
            );
        }

        $connection = DB::connection();

        if ($connection->getDatabaseName() !== 'nfc_cards_api_testing') {
            throw new RuntimeException(
                'Unsafe database configuration.'
            );
        }

        if ($connection->getConfig('username') !== 'turitech_testing') {
            throw new RuntimeException(
                'Integration tests require the dedicated testing user.'
            );
        }

        $database = $connection
            ->selectOne('SELECT DATABASE() AS db')
            ->db;

        if ($database !== 'nfc_cards_api_testing') {
            throw new RuntimeException(
                'Integration tests must use nfc_cards_api_testing.'
            );
        }

        $account = $connection
            ->selectOne('SELECT CURRENT_USER() AS account')
            ->account;

        if ($account !== 'turitech_testing@localhost') {
            throw new RuntimeException(
                'Unsafe database account.'
            );
        }
    }
}
