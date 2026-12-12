<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

final class ClosureUnitOfWork implements UnitOfWork
{
    public function __construct(private readonly Closure $runner) {}

    public function run(Closure $work): mixed
    {
        return ($this->runner)($work);
    }
}
