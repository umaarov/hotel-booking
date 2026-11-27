<?php

declare(strict_types=1);

namespace App\Modules\Rooms\Internal;

use App\Modules\Rooms\RoomCatalog;

final class InMemoryRoomCatalog implements RoomCatalog
{
    public function __construct(private readonly array $rooms) {}

    public function all(): array
    {
        return $this->rooms;
    }
}
