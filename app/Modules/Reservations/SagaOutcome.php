<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

enum SagaOutcome: string
{
    case Booked = 'Booked';
    case DepositDeclined = 'DepositDeclined';
    case RoomWithdrawn = 'RoomWithdrawn';
    case DepositUnconfirmed = 'DepositUnconfirmed';
}
