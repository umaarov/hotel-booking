<?php

declare(strict_types=1);

namespace App\Modules\Rooms\Internal;

use App\Modules\Rooms\Room;
use App\Modules\Rooms\RoomCatalog;
use Illuminate\Database\ConnectionInterface;

final class PostgresRoomCatalog implements RoomCatalog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function all(): array
    {
        return $this->db->table('rooms')
            ->orderBy('number')
            ->get(['number', 'type'])
            ->map(fn (object $row): Room => new Room($row->number, $row->type))
            ->all();
    }
}
