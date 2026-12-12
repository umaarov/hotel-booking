<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Payments\Internal\InMemoryCardCompany;
use App\Modules\Reservations\BookingSaga;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\HotelWork;
use App\Modules\Reservations\Internal\InMemoryIdempotencyStore;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Reservations\Internal\InMemorySagaLog;
use App\Modules\Reservations\SagaAnswer;
use App\Modules\Rooms\Internal\InMemoryFrontDesk;
use App\Modules\Rooms\Internal\InMemoryRoomCatalog;
use App\Modules\Rooms\Room;
use App\Modules\Rooms\RoomCatalog;
use Closure;
use Fiber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hotel:demo {--race : Two guests book the same room at the same moment}')]
#[Description('Run the in-memory hotel booking demo (version 1)')]
class HotelDemo extends Command
{
    private Room $r7;

    private Room $r8;

    private RoomCatalog $catalog;

    private Guest $maya;

    private Guest $omar;

    private Guest $nora;

    public function handle(): int
    {
        $this->r7 = new Room('R7', 'Standard');
        $this->r8 = new Room('R8', 'Deluxe');
        $this->catalog = new InMemoryRoomCatalog([$this->r7, $this->r8]);
        $this->maya = new Guest('Maya', 'maya@example.com');
        $this->omar = new Guest('Omar', 'omar@example.com');
        $this->nora = new Guest('Nora', 'nora@example.com');

        $this->option('race') ? $this->runRace() : $this->runDemo();

        return self::SUCCESS;
    }

    private function runDemo(): void
    {
        $store = new InMemoryReservationStore;
        $email = new EmailNotificationSender;
        $service = new BookingService($this->catalog->all(), $store, new InMemoryFrontDesk, $email);
        $saga = $this->sagaFor($service);

        $this->line('Free rooms 12-14 Nov: '.$this->names($service->findFreeRooms($this->nov(12, 14))));
        $this->line('Maya books R7 12-14 Nov: '.$saga->book($this->maya, $this->r7, $this->nov(12, 14)));
        $this->line('Omar books R7 13-15 Nov: '.$saga->book($this->omar, $this->r7, $this->nov(13, 15)));
        $this->line('Nora books R7 14-16 Nov: '.$saga->book($this->nora, $this->r7, $this->nov(14, 16)));
        $this->line('Omar books R8 15-15 Nov: '.$saga->book($this->omar, $this->r8, $this->nov(15, 15)));
        $this->line('Free rooms 12-14 Nov: '.$this->names($service->findFreeRooms($this->nov(12, 14))));
        $this->line('Maya cancels R101: '.($service->cancel('R101') ? 'True' : 'False'));
        $this->line('Free rooms 12-14 Nov: '.$this->names($service->findFreeRooms($this->nov(12, 14))));
        $this->line('Confirmation emails sent: '.$email->sent());
    }

    private function runRace(): void
    {
        $store = new InMemoryReservationStore;
        $saga = $this->sagaFor(new BookingService(
            $this->catalog->all(),
            $store,
            new InMemoryFrontDesk,
            new EmailNotificationSender,
            fn () => Fiber::suspend(),
        ));
        $stay = $this->nov(12, 14);

        $this->line('Maya and Omar both book R7 for 12-14 Nov at the same moment...');

        $mayaRequest = new Fiber(fn (): SagaAnswer => $saga->book($this->maya, $this->r7, $stay));
        $omarRequest = new Fiber(fn (): SagaAnswer => $saga->book($this->omar, $this->r7, $stay));

        $mayaRequest->start();
        $omarRequest->start();
        $mayaRequest->resume();
        $omarRequest->resume();

        $this->line('Maya: '.$mayaRequest->getReturn());
        $this->line('Omar: '.$omarRequest->getReturn());

        $confirmed = $store->countConfirmed($this->r7, $stay);
        $this->line('Confirmed reservations for R7 on 12-14 Nov: '.$confirmed);
        $this->line($confirmed > 1
            ? 'Double booking! Both requests checked before either one saved.'
            : 'Only one guest has R7.');
    }

    private function sagaFor(BookingService $service): BookingSaga
    {
        $work = new HotelWork($service, new InMemoryIdempotencyStore, new InMemorySagaLog);

        return new BookingSaga(fn (Closure $step): mixed => $step($work), new InMemoryCardCompany);
    }

    private function nov(int $checkIn, int $checkOut): DateRange
    {
        return DateRange::between(sprintf('2026-11-%02d', $checkIn), sprintf('2026-11-%02d', $checkOut));
    }

    private function names(array $rooms): string
    {
        return implode(', ', array_map(fn (Room $room): string => $room->number, $rooms));
    }
}
