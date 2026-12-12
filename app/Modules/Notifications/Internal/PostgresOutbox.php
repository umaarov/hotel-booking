<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Note;
use App\Modules\Notifications\Outbox;
use Illuminate\Database\ConnectionInterface;

final class PostgresOutbox implements Outbox
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function lockNextUnsent(): ?Note
    {
        $row = $this->db->selectOne(
            'SELECT id, event, reservation_id, payload::text AS payload FROM outbox '
            .'WHERE NOT sent ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED',
        );

        return $row === null ? null : new Note((int) $row->id, $row->event, $row->reservation_id, $row->payload);
    }

    public function markSent(int $noteId): void
    {
        $this->db->table('outbox')->where('id', $noteId)->update(['sent' => true]);
    }
}
