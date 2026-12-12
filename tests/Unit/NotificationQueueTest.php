<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Notifications\Internal\InMemoryNotificationQueue;
use App\Modules\Notifications\Internal\QueuedNotificationSender;
use App\Modules\Notifications\NotificationWorker;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Rooms\Room;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class NotificationQueueTest extends TestCase
{
    public function test_a_booking_does_not_wait_for_a_slow_confirmation(): void
    {
        $queue = new InMemoryNotificationQueue;
        $email = new EmailNotificationSender(1);
        $started = microtime(true);

        $result = $this->book($queue);

        $this->assertSame('Accepted', $result);
        $this->assertLessThan(0.1, microtime(true) - $started);
        $this->assertSame(0, $email->sent());
        $this->assertSame(1, $queue->size());
    }

    public function test_the_worker_sends_what_is_waiting(): void
    {
        $queue = new InMemoryNotificationQueue;
        $email = new EmailNotificationSender;
        $worker = new NotificationWorker($queue, $email);
        $this->book($queue);

        $this->assertSame('R101', $worker->sendNext()?->reservationId);
        $this->assertNull($worker->sendNext());
        $this->assertSame(1, $email->sent());
        $this->assertSame(0, $queue->size());
    }

    private function book(InMemoryNotificationQueue $queue): string
    {
        $room = new Room('R7', 'Standard');
        $service = new BookingService(
            [$room],
            new InMemoryReservationStore,
            new QueuedNotificationSender($queue, fn (Closure $push) => $push()),
        );

        return $service->reserve(
            new Guest('Maya', 'maya@example.com'),
            $room,
            new DateRange(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02')),
        )->outcome;
    }
}
