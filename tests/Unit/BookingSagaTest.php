<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Payments\Internal\InMemoryCardCompany;
use App\Modules\Reservations\BookingSaga;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\HotelWork;
use App\Modules\Reservations\Internal\InMemoryIdempotencyStore;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Reservations\Internal\InMemorySagaLog;
use App\Modules\Reservations\ReservationStatus;
use App\Modules\Reservations\SagaState;
use App\Modules\Rooms\Internal\InMemoryFrontDesk;
use App\Modules\Rooms\Room;
use Closure;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Fakes\FakeNotificationSender;

class BookingSagaTest extends TestCase
{
    private Room $r7;

    private Guest $maya;

    private InMemoryReservationStore $reservations;

    private InMemoryIdempotencyStore $keys;

    private InMemorySagaLog $runs;

    private InMemoryFrontDesk $frontDesk;

    private InMemoryCardCompany $card;

    private FakeNotificationSender $sender;

    protected function setUp(): void
    {
        $this->r7 = new Room('R7', 'Standard');
        $this->maya = new Guest('Maya', 'maya@example.com');
        $this->reservations = new InMemoryReservationStore;
        $this->keys = new InMemoryIdempotencyStore;
        $this->runs = new InMemorySagaLog;
        $this->frontDesk = new InMemoryFrontDesk;
        $this->card = new InMemoryCardCompany;
        $this->sender = new FakeNotificationSender;
    }

    public function test_a_booking_that_goes_well_ends_done_with_one_charge(): void
    {
        $answer = $this->saga()->book($this->maya, $this->r7, $this->stay());

        $this->assertSame('Accepted R101', (string) $answer);
        $this->assertSame(SagaState::Done, $this->runs->find('R101')->state);
        $this->assertSame(['charge c-R101'], $this->card->calls());
        $this->assertSame(26000, $this->card->balanceInCents('maya@example.com'));
        $this->assertSame(['R101'], $this->sender->sent);
    }

    public function test_a_declined_deposit_lets_the_room_go_and_frees_the_key(): void
    {
        $ali = new Guest('Ali', 'ali@example.com');

        $answer = $this->saga()->book($ali, $this->r7, $this->stay(), 'k-ali', 'hash');

        $this->assertSame('DepositDeclined', (string) $answer);
        $this->assertSame(SagaState::Compensated, $this->runs->find('R101')->state);
        $this->assertSame(ReservationStatus::Cancelled, $this->reservations->find('R101')->status());
        $this->assertTrue($this->keys->claim('k-ali', 'hash')->claimed);
        $this->assertSame([], $this->sender->sent);
    }

    public function test_a_room_that_goes_out_of_service_is_refunded_and_let_go(): void
    {
        $saga = $this->saga(afterCharge: fn () => $this->frontDesk->takeOutOfService('R7'));

        $answer = $saga->book($this->maya, $this->r7, $this->stay());

        $this->assertSame('RoomWithdrawn', (string) $answer);
        $this->assertSame(SagaState::Compensated, $this->runs->find('R101')->state);
        $this->assertSame(['charge c-R101', 'refund r-R101'], $this->card->calls());
        $this->assertSame(50000, $this->card->balanceInCents('maya@example.com'));
        $this->assertSame(ReservationStatus::Cancelled, $this->reservations->find('R101')->status());
    }

    public function test_a_refund_the_card_refuses_leaves_the_run_stuck_for_a_person(): void
    {
        $saga = $this->saga(afterCharge: function (): void {
            $this->frontDesk->takeOutOfService('R7');
            $this->card->closeCardOf('maya@example.com');
        });

        $saga->book($this->maya, $this->r7, $this->stay());

        $run = $this->runs->find('R101');
        $this->assertSame(SagaState::Stuck, $run->state);
        $this->assertSame('refund r-R101 refused: the card is closed', $run->note);
    }

    public function test_a_run_resumed_after_a_crash_charges_the_card_once(): void
    {
        $dying = $this->saga(afterCharge: fn () => throw new RuntimeException('the app dies here'));

        try {
            $dying->book($this->maya, $this->r7, $this->stay());
            $this->fail('The first app should have died.');
        } catch (RuntimeException) {
            $this->assertSame(SagaState::RoomReserved, $this->runs->find('R101')->state);
            $this->assertSame(ReservationStatus::Pending, $this->reservations->find('R101')->status());
        }

        $resumed = $this->saga()->resumeUnfinished();

        $this->assertSame([['R101', SagaState::RoomReserved, SagaState::Done]], $resumed);
        $this->assertSame(26000, $this->card->balanceInCents('maya@example.com'));
    }

    private function saga(?Closure $afterCharge = null): BookingSaga
    {
        $work = new HotelWork(
            new BookingService([$this->r7], $this->reservations, $this->frontDesk, $this->sender),
            $this->keys,
            $this->runs,
        );

        return new BookingSaga(fn (Closure $step): mixed => $step($work), $this->card, $afterCharge);
    }

    private function stay(): DateRange
    {
        return DateRange::between('2026-11-12', '2026-11-14');
    }
}
