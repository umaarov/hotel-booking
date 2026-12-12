<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\KeyValueStore;
use App\Http\Stats;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

class StatsTest extends TestCase
{
    public function test_a_counter_that_cannot_be_written_is_reported_and_does_not_stop_the_request(): void
    {
        Exceptions::fake();

        $unreachable = new class implements KeyValueStore
        {
            public function get(string $key): ?string
            {
                throw new RuntimeException('Redis is down.');
            }

            public function set(string $key, string $value, int $ttlSeconds): void
            {
                throw new RuntimeException('Redis is down.');
            }

            public function increment(string $key): void
            {
                throw new RuntimeException('Redis is down.');
            }
        };

        (new Stats($unreachable))->countDatabaseQuery();

        Exceptions::assertReported(RuntimeException::class);
    }
}
