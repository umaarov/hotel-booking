<?php

declare(strict_types=1);

namespace App\Modules\Rooms\Internal;

use App\Modules\Rooms\FrontDesk;
use App\Modules\Rooms\Room;

final class InMemoryFrontDesk implements FrontDesk
{
    private array $outOfService = [];

    public function takeOutOfService(string $number): void
    {
        $this->outOfService[$number] = true;
    }

    public function inService(Room $room): bool
    {
        return ! isset($this->outOfService[$room->number]);
    }
}
