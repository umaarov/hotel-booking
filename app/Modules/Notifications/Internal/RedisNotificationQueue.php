<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationCounts;
use App\Modules\Notifications\NotificationQueue;
use DateTimeImmutable;
use Illuminate\Redis\Connections\Connection;

final class RedisNotificationQueue implements NotificationQueue
{
    private const QUEUE = 'notifications:queue';

    private const ACCEPTED = 'notifications:accepted';

    private const REJECTED = 'notifications:rejected';

    private const COMPLETED = 'notifications:completed';

    private const OFFER_UNLESS_FULL = <<<'LUA'
        if redis.call('llen', KEYS[1]) >= tonumber(ARGV[1]) then
            redis.call('incr', KEYS[3])
            return 0
        end
        redis.call('rpush', KEYS[1], ARGV[2])
        redis.call('incr', KEYS[2])
        return 1
        LUA;

    public function __construct(
        private readonly Connection $redis,
        private readonly int $capacity,
    ) {}

    public function offer(Confirmation $confirmation): void
    {
        $job = json_encode([
            'reservationId' => $confirmation->reservationId,
            'guestEmail' => $confirmation->guestEmail,
            'roomNumber' => $confirmation->roomNumber,
            'checkIn' => $confirmation->checkIn->format('Y-m-d'),
            'checkOut' => $confirmation->checkOut->format('Y-m-d'),
        ], JSON_THROW_ON_ERROR);

        $this->redis->command('eval', [
            self::OFFER_UNLESS_FULL, 3, self::QUEUE, self::ACCEPTED, self::REJECTED, $this->capacity, $job,
        ]);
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

    public function complete(): void
    {
        $this->redis->command('incr', [self::COMPLETED]);
    }

    public function counts(): NotificationCounts
    {
        return new NotificationCounts(
            (int) $this->redis->command('get', [self::ACCEPTED]),
            (int) $this->redis->command('get', [self::REJECTED]),
            (int) $this->redis->command('get', [self::COMPLETED]),
            (int) $this->redis->command('llen', [self::QUEUE]),
        );
    }
}
