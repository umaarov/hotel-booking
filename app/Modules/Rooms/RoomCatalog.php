<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

interface RoomCatalog
{
    public function all(): array;
}
