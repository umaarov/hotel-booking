<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

final class ClosureReads implements Reads
{
    public function __construct(private readonly Closure $runner) {}

    public function run(ReadFrom $wanted, Closure $work): ReadAnswer
    {
        return ($this->runner)($wanted, $work);
    }
}
