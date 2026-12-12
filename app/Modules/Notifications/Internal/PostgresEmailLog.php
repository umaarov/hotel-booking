<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\EmailLog;
use Illuminate\Database\ConnectionInterface;

final class PostgresEmailLog implements EmailLog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function record(int $noteId, string $reservationId): bool
    {
        return $this->db->table('emails')->insertOrIgnore([
            'note_id' => $noteId,
            'reservation_id' => $reservationId,
        ]) === 1;
    }
}
