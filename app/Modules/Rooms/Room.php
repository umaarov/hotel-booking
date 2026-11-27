<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

final readonly class Room
{
    public function __construct(
        public string $number,
        public string $type,
    ) {}

    public function equals(Room $other): bool
    {
        return $this->number === $other->number && $this->type === $other->type;
    }
}
