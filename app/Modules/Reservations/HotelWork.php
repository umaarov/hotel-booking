<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final readonly class HotelWork
{
    public function __construct(
        public BookingService $service,
        public IdempotencyStore $keys,
        public SagaLog $runs,
    ) {}
}
