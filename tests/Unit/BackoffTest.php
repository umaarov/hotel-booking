<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Backoff;
use App\Support\TemporaryFailure;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BackoffTest extends TestCase
{
    private array $waits = [];

    private int $attempts = 0;

    public function test_it_stops_when_the_next_wait_would_pass_the_deadline(): void
    {
        try {
            $this->backoff()->run(function (): void {
                $this->attempts++;
                throw new TemporaryFailure('503');
            }, 1000);
            $this->fail('The last failure should reach the caller.');
        } catch (TemporaryFailure) {
            $this->assertSame(4, $this->attempts);
            $this->assertSame([100, 200, 400], $this->waits);
        }
    }

    public function test_it_returns_the_first_answer_that_works(): void
    {
        $answer = $this->backoff()->run(function (): string {
            if (++$this->attempts < 3) {
                throw new TemporaryFailure('timeout');
            }

            return 'booked';
        }, 1000);

        $this->assertSame('booked', $answer);
        $this->assertSame([100, 200], $this->waits);
    }

    public function test_a_failure_that_is_not_temporary_is_not_retried(): void
    {
        try {
            $this->backoff()->run(function (): void {
                $this->attempts++;
                throw new InvalidArgumentException('422');
            }, 1000);
            $this->fail('The failure should reach the caller.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, $this->attempts);
        }
    }

    private function backoff(): Backoff
    {
        $elapsed = 0;

        return new Backoff(
            fn (int $ceiling): int => $ceiling,
            function (int $milliseconds) use (&$elapsed): void {
                $this->waits[] = $milliseconds;
                $elapsed += $milliseconds;
            },
            function () use (&$elapsed): int {
                return $elapsed;
            },
        );
    }
}
