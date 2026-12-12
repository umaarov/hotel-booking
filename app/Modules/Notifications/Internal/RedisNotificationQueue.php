<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationQueue;
use DateTimeImmutable;
use Illuminate\Redis\Connections\Connection;

final class RedisNotificationQueue implements NotificationQueue
{
    private const QUEUE = 'notifications:queue';

    public function __construct(private readonly Connection $redis) {}

    public function offer(Confirmation $confirmation): void
    {
        $this->redis->command('rpush', [self::QUEUE, json_encode([
            'reservationId' => $confirmation->reservationId,
            'guestEmail' => $confirmation->guestEmail,
            'roomNumber' => $confirmation->roomNumber,
            'checkIn' => $confirmation->checkIn->format('Y-m-d'),
            'checkOut' => $confirmation->checkOut->format('Y-m-d'),
        ], JSON_THROW_ON_ERROR)]);
    }

    public function take(): ?Confirmation
    {
        $payload = $this->redis->command('lpop', [self::QUEUE]);

        if (! is_string($payload)) {
            return null;
        }

        $job = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

        return new Confirmation(
            $job['reservationId'],
            $job['guestEmail'],
            $job['roomNumber'],
            new DateTimeImmutable($job['checkIn']),
            new DateTimeImmutable($job['checkOut']),
        );
    }

    public function size(): int
    {
        return (int) $this->redis->command('llen', [self::QUEUE]);
    }
}
