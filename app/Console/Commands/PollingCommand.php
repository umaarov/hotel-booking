<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\Broker;
use Closure;
use Illuminate\Console\Command;
use PDOException;
use Predis\Connection\ConnectionException;
use Throwable;

abstract class PollingCommand extends Command
{
    private const IDLE_MICROSECONDS = 200_000;

    protected function poll(string $name, Broker $broker, Closure $pass): int
    {
        $stopping = false;
        $failing = false;

        $this->trap(fn (): array => [SIGTERM, SIGINT], function () use (&$stopping): void {
            $stopping = true;
        });

        while (! $stopping) {
            try {
                $handled = $pass();
            } catch (Throwable $failure) {
                if (! $failing) {
                    $this->line("{$name}: {$this->describe($failure)} - trying again every second.");
                    $failing = true;
                }

                rescue(fn () => $broker->reconnect(), report: false);
                sleep(1);

                continue;
            }

            if ($failing) {
                $this->line("{$name}: working again.");
                $failing = false;
            }

            if (! $handled) {
                usleep(self::IDLE_MICROSECONDS);
            }
        }

        $this->line("{$name}: stopped after the current work.");

        return self::SUCCESS;
    }

    private function describe(Throwable $failure): string
    {
        return match (true) {
            $failure instanceof ConnectionException, str_contains($failure->getMessage(), '[tcp://') => 'the broker did not answer',
            $failure instanceof PDOException => 'the hotel database did not answer',
            default => mb_substr($failure->getMessage(), 0, 200),
        };
    }
}
