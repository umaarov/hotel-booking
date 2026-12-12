<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

final class Backoff
{
    private const FIRST_CEILING_MS = 100;

    private const LARGEST_CEILING_MS = 3200;

    private readonly Closure $pause;

    private readonly Closure $sleep;

    private readonly Closure $clock;

    public function __construct(?Closure $pause = null, ?Closure $sleep = null, ?Closure $clock = null)
    {
        $this->pause = $pause ?? fn (int $ceiling): int => random_int(0, $ceiling);
        $this->sleep = $sleep ?? fn (int $milliseconds) => usleep($milliseconds * 1000);
        $this->clock = $clock ?? fn (): float => hrtime(true) / 1_000_000;
    }

    public function run(Closure $attempt, int $deadlineMs): mixed
    {
        $start = ($this->clock)();
        $ceiling = self::FIRST_CEILING_MS;

        while (true) {
            try {
                return $attempt();
            } catch (TemporaryFailure $failure) {
                $wait = ($this->pause)($ceiling);

                if (($this->clock)() - $start + $wait > $deadlineMs) {
                    throw $failure;
                }

                ($this->sleep)($wait);
                $ceiling = min($ceiling * 2, self::LARGEST_CEILING_MS);
            }
        }
    }
}
