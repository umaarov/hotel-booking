<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Internal\SmsNotificationSender;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Reservations\OverlapRejected;
use App\Modules\Reservations\Reservation;
use App\Modules\Reservations\ReservationStatus;
use App\Modules\Rooms\Room;
use Fiber;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\FakeNotificationSender;

class BookingServiceTest extends TestCase
{
    private Room $r7;

    private Room $r8;

    private Guest $maya;

    private Guest $omar;

    private Guest $nora;

    private InMemoryReservationStore $store;

    private FakeNotificationSender $sender;

    private BookingService $service;

    protected function setUp(): void
    {
        $this->r7 = new Room('R7', 'Standard');
        $this->r8 = new Room('R8', 'Deluxe');
        $this->maya = new Guest('Maya', 'maya@example.com');
        $this->omar = new Guest('Omar', 'omar@example.com');
        $this->nora = new Guest('Nora', 'nora@example.com');
        $this->store = new InMemoryReservationStore;
        $this->sender = new FakeNotificationSender;
        $this->service = new BookingService([$this->r7, $this->r8], $this->store, $this->sender);
    }

    private function nov(int $checkIn, int $checkOut): DateRange
    {
        return DateRange::between(sprintf('2026-11-%02d', $checkIn), sprintf('2026-11-%02d', $checkOut));
    }

    public function test_an_empty_hotel_has_both_rooms_free(): void
    {
        $free = $this->service->findFreeRooms($this->nov(12, 14));

        $this->assertSame(['R7', 'R8'], array_map(fn (Room $r): string => $r->number, $free));
    }

    public function test_a_free_room_can_be_booked(): void
    {
        $result = $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $this->assertSame('Accepted R101', (string) $result);
        $this->assertSame(['R101'], $this->sender->sent);
    }

    public function test_an_overlapping_booking_is_unavailable_and_saves_nothing(): void
    {
        $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $result = $this->service->reserve($this->omar, $this->r7, $this->nov(13, 15));

        $this->assertSame('Unavailable', (string) $result);
        $this->assertSame(1, $this->store->count());
        $this->assertSame(['R101'], $this->sender->sent);
    }

    public function test_invalid_dates_are_refused_and_save_nothing(): void
    {
        $result = $this->service->reserve($this->omar, $this->r8, $this->nov(15, 15));

        $this->assertSame('InvalidDates', (string) $result);
        $this->assertSame(0, $this->store->count());
    }

    public function test_r8_examples_from_the_requirements(): void
    {
        $this->service->reserve($this->maya, $this->r8, $this->nov(20, 22));

        $this->assertSame('Accepted R102', (string) $this->service->reserve($this->omar, $this->r8, $this->nov(22, 24)));
        $this->assertSame('Unavailable', (string) $this->service->reserve($this->omar, $this->r8, $this->nov(21, 23)));
    }

    public function test_a_cancelled_booking_is_kept_and_no_longer_blocks_the_room(): void
    {
        $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $this->assertTrue($this->service->cancel('R101'));

        $this->assertSame(ReservationStatus::Cancelled, $this->store->find('R101')->status());
        $this->assertCount(2, $this->service->findFreeRooms($this->nov(12, 14)));
        $this->assertFalse($this->service->cancel('R101'), 'a second cancel changes nothing');
        $this->assertFalse($this->service->cancel('R999'), 'an unknown id cannot be cancelled');
    }

    public function test_a_booking_can_be_looked_up_by_its_id(): void
    {
        $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $found = $this->store->find('R101');

        $this->assertNotNull($found);
        $this->assertSame('Maya', $found->guest->name);
        $this->assertSame('R7', $found->room->number);
        $this->assertSame('2026-11-12', $found->stay->checkIn->format('Y-m-d'));
        $this->assertSame('2026-11-14', $found->stay->checkOut->format('Y-m-d'));
        $this->assertSame(ReservationStatus::Confirmed, $found->status());
        $this->assertNull($this->store->find('R999'));
    }

    public function test_nora_can_arrive_on_the_day_maya_leaves(): void
    {
        $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $result = $this->service->reserve($this->nora, $this->r7, $this->nov(14, 16));

        $this->assertSame('Accepted R102', (string) $result);
    }

    public function test_one_confirmation_per_accepted_booking(): void
    {
        $this->service->reserve($this->maya, $this->r7, $this->nov(12, 14));
        $this->service->reserve($this->omar, $this->r7, $this->nov(13, 15));
        $this->service->reserve($this->nora, $this->r7, $this->nov(14, 16));

        $this->assertSame(['R101', 'R102'], $this->sender->sent);
    }

    public function test_a_failed_confirmation_keeps_the_booking(): void
    {
        $store = new InMemoryReservationStore;
        $service = new BookingService([$this->r7, $this->r8], $store, new FakeNotificationSender(fail: true));

        $result = $service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $this->assertSame('Accepted R101', (string) $result);
        $this->assertTrue($result->notificationFailed);
        $this->assertSame(1, $store->count());
    }

    public function test_sms_confirmations_need_no_change_to_booking_service(): void
    {
        $sms = new SmsNotificationSender;
        $service = new BookingService([$this->r7, $this->r8], new InMemoryReservationStore, $sms);

        $service->reserve($this->maya, $this->r7, $this->nov(12, 14));

        $this->assertSame(1, $sms->sent());
    }

    public function test_two_bookings_at_the_same_moment_give_the_room_to_one_guest(): void
    {
        $service = new BookingService([$this->r7], $this->store, $this->sender, fn () => Fiber::suspend());
        $stay = DateRange::between('2026-11-12', '2026-11-14');

        $maya = new Fiber(fn () => $service->reserve($this->maya, $this->r7, $stay));
        $omar = new Fiber(fn () => $service->reserve($this->omar, $this->r7, $stay));
        $maya->start();
        $omar->start();
        $maya->resume();
        $omar->resume();

        $this->assertSame('Accepted', $maya->getReturn()->outcome);
        $this->assertSame('Unavailable', $omar->getReturn()->outcome);
        $this->assertSame(1, $this->store->countConfirmed($this->r7, $stay));
    }

    public function test_the_store_refuses_an_overlapping_save_even_without_the_pre_check(): void
    {
        $this->store->save(new Reservation('R101', $this->maya, $this->r7, DateRange::between('2026-11-12', '2026-11-14')));

        $this->expectException(OverlapRejected::class);

        $this->store->save(new Reservation('R102', $this->omar, $this->r7, DateRange::between('2026-11-13', '2026-11-15')));
    }
}
