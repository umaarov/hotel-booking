<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

enum SagaState: string
{
    case RoomReserved = 'room_reserved';
    case Charged = 'charged';
    case Done = 'done';
    case Compensating = 'compensating';
    case Compensated = 'compensated';
    case Stuck = 'stuck';

    public static function unfinished(): array
    {
        return [self::RoomReserved, self::Charged, self::Compensating];
    }
}
