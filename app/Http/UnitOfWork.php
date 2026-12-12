<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

interface UnitOfWork
{
    public function run(Closure $work): mixed;
}
