<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

interface FrontDesk
{
    public function inService(Room $room): bool;
}
