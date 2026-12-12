<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Internal;

use App\Modules\Reservations\IdempotencyStore;
use App\Modules\Reservations\KeyClaim;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

final class PostgresIdempotencyStore implements IdempotencyStore
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function claim(string $key, string $requestHash): KeyClaim
    {
        if ($this->keys()->insertOrIgnore(['key' => $key, 'request_hash' => $requestHash]) === 1) {
            return KeyClaim::fresh();
        }

        $row = $this->keys()->where('key', $key)->first();

        if ($row === null) {
            return $this->claim($key, $requestHash);
        }

        return KeyClaim::takenBy($row->request_hash, $row->reservation_id);
    }

    public function complete(string $key, string $reservationId): void
    {
        $this->keys()->where('key', $key)->update(['reservation_id' => $reservationId]);
    }

    public function release(string $key): void
    {
        $this->keys()->where('key', $key)->delete();
    }

    public function releaseFor(string $reservationId): void
    {
        $this->keys()->where('reservation_id', $reservationId)->delete();
    }

    private function keys(): Builder
    {
        return $this->db->table('idempotency_keys');
    }
}
