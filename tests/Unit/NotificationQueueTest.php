<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Notifications\Internal\InMemoryNotificationQueue;
use App\Modules\Notifications\Internal\QueuedNotificationSender;
use App\Modules\Notifications\NotificationCounts;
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
        $this->assertSame(1, $queue->counts()->queued);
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
        $this->assertEquals(new NotificationCounts(1, 0, 1, 0), $queue->counts());
    }

    public function test_a_burst_larger_than_the_limit_is_refused_and_counted(): void
    {
        $queue = new InMemoryNotificationQueue(10);

        for ($number = 0; $number < 30; $number++) {
            $queue->offer($this->confirmation($number));
        }

        $this->assertEquals(new NotificationCounts(10, 20, 0, 10), $queue->counts());
    }

    public function test_draining_the_queue_finishes_everything_it_accepted(): void
    {
        $queue = new InMemoryNotificationQueue(10);
        $email = new EmailNotificationSender(0.001);
        $worker = new NotificationWorker($queue, $email);

        for ($number = 0; $number < 30; $number++) {
            $queue->offer($this->confirmation($number));
        }

        while ($worker->sendNext() !== null) {
        }

        $this->assertEquals(new NotificationCounts(10, 20, 10, 0), $queue->counts());
        $this->assertSame(10, $email->sent());
    }

    public function test_a_full_queue_does_not_fail_the_booking(): void
    {
        $queue = new InMemoryNotificationQueue(0);

        $this->assertSame('Accepted', $this->book($queue));
        $this->assertEquals(new NotificationCounts(0, 1, 0, 0), $queue->counts());
    }

    private function confirmation(int $number): Confirmation
    {
        return new Confirmation(
            "R{$number}",
            'guest@example.com',
            'R7',
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-02'),
        );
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
