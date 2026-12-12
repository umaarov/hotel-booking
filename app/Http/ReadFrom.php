<?php

declare(strict_types=1);

namespace App\Http;

enum ReadFrom: string
{
    case Replica = 'replica';
    case Primary = 'primary';
}
