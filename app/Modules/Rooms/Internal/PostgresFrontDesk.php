<?php

declare(strict_types=1);

namespace App\Modules\Rooms\Internal;

use App\Modules\Rooms\FrontDesk;
use App\Modules\Rooms\Room;
use Illuminate\Database\ConnectionInterface;

final class PostgresFrontDesk implements FrontDesk
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function inService(Room $room): bool
    {
        return $this->db->table('rooms')->where('number', $room->number)->where('in_service', true)->exists();
    }
}
