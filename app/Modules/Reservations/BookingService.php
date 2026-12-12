<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationSender;
use App\Modules\Rooms\Room;
use Closure;
use Throwable;

final class BookingService
{
    public function __construct(
        private readonly array $rooms,
        private readonly ReservationStore $store,
        private readonly NotificationSender $notifications,
        private readonly ?Closure $slowStep = null,
    ) {}

    public function findFreeRooms(DateRange $stay): array
    {
        return array_values(array_filter(
            $this->rooms,
            fn (Room $room): bool => ! $this->store->hasOverlap($room, $stay),
        ));
    }

    public function reserve(Guest $guest, Room $room, DateRange $stay): BookingResult
    {
        if (! $stay->isValid()) {
            return new BookingResult('InvalidDates');
        }
        if ($this->store->hasOverlap($room, $stay)) {
            return new BookingResult('Unavailable');
        }

        if ($this->slowStep !== null) {
            ($this->slowStep)();
        }

        $reservation = new Reservation($this->store->nextReservationId(), $guest, $room, $stay);

        try {
            $this->store->save($reservation);
        } catch (OverlapRejected) {
            return new BookingResult('Unavailable');
        }

        try {
            $this->notifications->sendConfirmation(new Confirmation(
                $reservation->id,
                $guest->email,
                $room->number,
                $stay->checkIn,
                $stay->checkOut,
            ));
        } catch (Throwable) {
            return new BookingResult('Accepted', $reservation->id, notificationFailed: true);
        }

        return new BookingResult('Accepted', $reservation->id);
    }

    public function cancel(string $reservationId): bool
    {
        return $this->store->find($reservationId)?->cancel() ?? false;
    }
}
