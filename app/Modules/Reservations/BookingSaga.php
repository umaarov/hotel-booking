<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Modules\Payments\CardCompany;
use App\Modules\Payments\ChargeStatus;
use App\Modules\Payments\RefundStatus;
use App\Modules\Rooms\Room;
use Closure;

final class BookingSaga
{
    private const DEPOSIT_PER_NIGHT_IN_CENTS = 12000;

    private readonly Closure $afterCharge;

    private readonly Closure $roomsChanged;

    public function __construct(
        private readonly Closure $hotel,
        private readonly CardCompany $card,
        ?Closure $afterCharge = null,
        ?Closure $roomsChanged = null,
    ) {
        $this->afterCharge = $afterCharge ?? function (): void {};
        $this->roomsChanged = $roomsChanged ?? function (): void {};
    }

    public function book(Guest $guest, Room $room, DateRange $stay, ?string $key = null, string $requestHash = ''): SagaAnswer
    {
        $started = $this->inHotel(fn (HotelWork $work): SagaRun|SagaAnswer => $this->hold($work, $guest, $room, $stay, $key, $requestHash));

        if ($started instanceof SagaAnswer) {
            return $started;
        }

        ($this->roomsChanged)();
        $this->drive($started);

        return $this->inHotel(fn (HotelWork $work): SagaAnswer => SagaAnswer::of(
            $work->runs->find($started->reservationId),
            $started->reservationId,
        ));
    }

    public function resumeUnfinished(): array
    {
        $resumed = [];

        foreach ($this->inHotel(fn (HotelWork $work): array => $work->runs->unfinished()) as $run) {
            $this->drive($run);
            $after = $this->inHotel(fn (HotelWork $work): SagaRun => $work->runs->find($run->reservationId));
            $resumed[] = [$run->reservationId, $run->state, $after->state];
        }

        return $resumed;
    }

    private function hold(HotelWork $work, Guest $guest, Room $room, DateRange $stay, ?string $key, string $requestHash): SagaRun|SagaAnswer
    {
        if ($key !== null) {
            $claim = $work->keys->claim($key, $requestHash);

            if (! $claim->claimed) {
                return $claim->requestHash === $requestHash
                    ? SagaAnswer::of($work->runs->find($claim->reservationId), $claim->reservationId)
                    : SagaAnswer::keyReused();
            }
        }

        $held = $work->service->hold($guest, $room, $stay);

        if ($held->reservationId === null) {
            if ($key !== null) {
                $work->keys->release($key);
            }

            return SagaAnswer::refused($held->outcome);
        }

        $run = new SagaRun(
            $held->reservationId,
            SagaState::RoomReserved,
            $guest->email,
            $stay->nights() * self::DEPOSIT_PER_NIGHT_IN_CENTS,
            "c-{$held->reservationId}",
        );
        $work->runs->start($run);

        if ($key !== null) {
            $work->keys->complete($key, $held->reservationId);
        }

        return $run;
    }

    private function drive(SagaRun $run): void
    {
        try {
            if ($run->state === SagaState::RoomReserved) {
                $run = $this->charge($run);
            }

            if ($run->state === SagaState::Charged) {
                $run = $this->confirm($run);
            }

            if ($run->state === SagaState::Compensating) {
                $this->refund($run);
            }
        } catch (LostRace) {
            return;
        }
    }

    private function charge(SagaRun $run): SagaRun
    {
        $charged = $this->card->charge($run->chargeRequestId, $run->reservationId, $run->guestEmail, $run->amountInCents);

        if ($charged === ChargeStatus::Charged) {
            ($this->afterCharge)($run->chargeRequestId);
            $moved = $run->charged();
            $this->inHotel(fn (HotelWork $work) => $this->move($work, $moved, SagaState::RoomReserved));

            return $moved;
        }

        $decided = $charged === ChargeStatus::Declined
            ? $run->declined()
            : $run->owingARefund(SagaOutcome::DepositUnconfirmed);

        $this->inHotel(fn (HotelWork $work) => $this->decideNotBooked($work, $decided, SagaState::RoomReserved));
        ($this->roomsChanged)();

        return $decided;
    }

    private function confirm(SagaRun $run): SagaRun
    {
        $decided = $this->inHotel(function (HotelWork $work) use ($run): SagaRun {
            if ($work->service->canConfirm($run->reservationId)) {
                $booked = $run->done();
                $this->move($work, $booked, SagaState::Charged);
                $work->service->confirm($run->reservationId);

                return $booked;
            }

            $refused = $run->owingARefund(SagaOutcome::RoomWithdrawn);
            $this->decideNotBooked($work, $refused, SagaState::Charged);

            return $refused;
        });
        ($this->roomsChanged)();

        return $decided;
    }

    private function refund(SagaRun $run): void
    {
        $refundRequestId = $run->refundRequestId ?? "r-{$run->reservationId}";
        $refunded = $this->card->refund(
            $refundRequestId,
            $run->chargeRequestId,
            $run->reservationId,
            $run->guestEmail,
            $run->amountInCents,
        );

        $next = match ($refunded) {
            RefundStatus::Refunded => $run->compensated(),
            RefundStatus::Refused => $run->stuck("refund {$refundRequestId} refused: the card is closed"),
            RefundStatus::Unavailable => null,
        };

        if ($next !== null) {
            $this->inHotel(fn (HotelWork $work) => $this->move($work, $next, SagaState::Compensating));
        }
    }

    private function decideNotBooked(HotelWork $work, SagaRun $decided, SagaState $from): void
    {
        $this->move($work, $decided, $from);
        $work->service->release($decided->reservationId);
        $work->keys->releaseFor($decided->reservationId);
    }

    private function move(HotelWork $work, SagaRun $run, SagaState $from): void
    {
        if (! $work->runs->move($run, $from)) {
            throw new LostRace("{$run->reservationId} is no longer {$from->value}.");
        }
    }

    private function inHotel(Closure $work): mixed
    {
        return ($this->hotel)($work);
    }
}
