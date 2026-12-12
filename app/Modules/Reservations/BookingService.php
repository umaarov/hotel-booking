<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationSender;
use App\Modules\Rooms\FrontDesk;
use App\Modules\Rooms\Room;
use Closure;
use LogicException;

final class BookingService
{
    public function __construct(
        private readonly array $rooms,
        private readonly ReservationStore $store,
        private readonly FrontDesk $frontDesk,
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

    public function hold(Guest $guest, Room $room, DateRange $stay): BookingResult
    {
        if (! $stay->isValid()) {
            return new BookingResult('InvalidDates');
        }

        if (! $this->frontDesk->inService($room) || $this->store->hasOverlap($room, $stay)) {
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

        return new BookingResult('Held', $reservation->id);
    }

    public function canConfirm(string $reservationId): bool
    {
        $reservation = $this->store->find($reservationId);

        return $reservation !== null && $this->frontDesk->inService($reservation->room);
    }

    public function confirm(string $reservationId): void
    {
        $reservation = $this->store->find($reservationId);

        if ($reservation === null || ! $reservation->confirm()) {
            throw new LogicException("There is no held reservation {$reservationId} to confirm.");
        }

        $this->notifications->sendConfirmation(new Confirmation(
            $reservation->id,
            $reservation->guest->email,
            $reservation->room->number,
            $reservation->stay->checkIn,
            $reservation->stay->checkOut,
        ));
    }

    public function release(string $reservationId): void
    {
        $this->store->find($reservationId)?->release();
    }

    public function cancel(string $reservationId): bool
    {
        return $this->store->find($reservationId)?->cancel() ?? false;
    }

    public function findReservation(string $reservationId): ?Reservation
    {
        return $this->store->find($reservationId);
    }

    public function editSpecialRequest(string $reservationId, ?string $specialRequest, array $basedOn): SpecialRequestEdit
    {
        $current = $this->store->lockForEdit($reservationId);

        if ($current === null || $current->status() !== ReservationStatus::Confirmed) {
            return new SpecialRequestEdit(EditOutcome::NotFound);
        }

        $machine = VersionVector::THIS_MACHINE;

        if (($basedOn[$machine] ?? 0) > ($current->version[$machine] ?? 0)) {
            return new SpecialRequestEdit(EditOutcome::Ahead);
        }

        $comparison = VersionVector::compare($basedOn, $current->version);

        if ($comparison === Comparison::Same || $comparison === Comparison::Newer) {
            $version = VersionVector::advance($basedOn, $current->version);
            $this->store->writeSpecialRequest($reservationId, $specialRequest, $version);

            return new SpecialRequestEdit(EditOutcome::Applied, $specialRequest, $version);
        }

        if ($comparison === Comparison::Older) {
            return $current->specialRequest === $specialRequest
                ? new SpecialRequestEdit(EditOutcome::Applied, $current->specialRequest, $current->version)
                : new SpecialRequestEdit(EditOutcome::Stale);
        }

        $this->store->keepClash($current, $specialRequest, $basedOn);

        return new SpecialRequestEdit(EditOutcome::Clash);
    }
}
