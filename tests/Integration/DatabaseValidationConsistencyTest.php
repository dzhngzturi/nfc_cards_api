<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

class DatabaseValidationConsistencyTest extends IntegrationTestCase
{
    public function test_database_column_lengths_match_api_validation(): void
    {
        // IntegrationTestCase checks the isolated database and account before
        // applying any pending migrations. Never migrate the application DB here.
        $this->ensureSafeDatabase();
        $this->artisan('migrate')->assertExitCode(0);

        foreach (
            [
                ['orders', 'shipping_address', 500],
                ['categories', 'image_url', 2048],
            ] as [$table, $column, $length]
        ) {
            $definition = DB::selectOne(
                'SELECT CHARACTER_MAXIMUM_LENGTH AS max_length, IS_NULLABLE AS is_nullable
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?',
                [$table, $column]
            );

            $this->assertNotNull($definition);
            $this->assertSame($length, (int) $definition->max_length);
            $this->assertSame('YES', $definition->is_nullable);
        }
    }
}
