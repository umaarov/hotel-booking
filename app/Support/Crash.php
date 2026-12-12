<?php

declare(strict_types=1);

namespace App\Support;

final class Crash
{
    private const KILL = 9;

    public static function now(string $lastWords): void
    {
        error_log($lastWords);
        posix_kill(getmypid(), self::KILL);
    }
}
