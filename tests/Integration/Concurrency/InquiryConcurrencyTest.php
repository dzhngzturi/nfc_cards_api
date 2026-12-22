<?php

declare(strict_types=1);

namespace Tests\Integration\Concurrency;

use App\Models\Inquiry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Integration\IntegrationTestCase;
use Tests\Integration\Support\ConcurrentProcessRunner;

final class InquiryConcurrencyTest extends IntegrationTestCase
{
    public function test_simultaneous_requests_from_same_ip_create_only_one_inquiry(): void
    {
        $ip = '2001:db8:' . implode(':', str_split(bin2hex(random_bytes(12)), 4));
        $suffix = Str::uuid()->toString();
        $prefix = 'inquiry-test-' . $suffix . '-';
        $barrier = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . 'ready';
        $payload = [
            'full_name' => 'Concurrent Inquiry',
            'email' => $suffix . '@example.com',
            'phone' => '0888123456',
            'message' => 'Test concurrent inquiries.',
        ];

        config([
            'cache.stores.database.connection' => null,
            'cache.stores.database.lock_connection' => null,
            'cache.stores.database.lock_table' => 'cache_locks',
            'cache.prefix' => $prefix,
        ]);

        $runner = new ConcurrentProcessRunner();

        try {
            $worker = $runner->start([
                PHP_BINARY,
                base_path('tests/Integration/Support/InquiryWorker.php'),
                json_encode($payload, JSON_THROW_ON_ERROR),
                $ip,
                $barrier,
                $prefix,
            ]);

            // Pause the first request after its cooldown check, before INSERT.
            $runner->waitUntil(
                fn(): bool => preg_match(
                    '/^INSERT_READY\r?$/m',
                    $worker->getErrorOutput()
                ) === 1
            );

            $this->assertSame(0, Inquiry::query()->where('ip', $ip)->count());

            // A second HTTP request overlaps the first, which has not saved yet.
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/api/public/inquiries', $payload)
                ->assertStatus(429)
                ->assertJsonPath('ok', false);

            $this->assertTrue(touch($barrier));

            $result = $runner->result($worker);
            $this->assertSame(201, $result['status']);
            $this->assertSame(1, Inquiry::query()->where('ip', $ip)->count());
        } finally {
            $runner->stopAll();

            if (is_file($barrier)) {
                unlink($barrier);
            }

            Inquiry::query()->where('ip', $ip)->delete();
            /** @var \Illuminate\Cache\DatabaseStore $store */
            $store = Cache::store('database')->getStore();

            $store->lock(
                'public-inquiry:' . hash('sha256', $ip),
                120
            )->forceRelease();
        }
    }
}
