<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

interface Reads
{
    public function run(ReadFrom $wanted, Closure $work): ReadAnswer;
}
