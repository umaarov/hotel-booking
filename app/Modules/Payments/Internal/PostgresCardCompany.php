<?php

declare(strict_types=1);

namespace App\Modules\Payments\Internal;

use App\Modules\Payments\CardCompany;
use App\Modules\Payments\ChargeStatus;
use App\Modules\Payments\RefundStatus;
use Illuminate\Database\ConnectionInterface;
use PDOException;

final class PostgresCardCompany implements CardCompany
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function charge(string $requestId, string $reservationId, string $guestEmail, int $amountInCents): ChargeStatus
    {
        $amount = $this->amount($amountInCents);

        try {
            return $this->db->transaction(function () use ($requestId, $reservationId, $guestEmail, $amount): ChargeStatus {
                if (! $this->claim($requestId, $reservationId, $guestEmail, 'charge', $amount)) {
                    return $this->kindOf($requestId) === 'charge' ? ChargeStatus::Charged : ChargeStatus::Declined;
                }

                $taken = $this->db->update(
                    'UPDATE accounts SET balance = balance - ? WHERE guest_email = ? AND NOT closed AND balance >= ?',
                    [$amount, $guestEmail, $amount],
                );

                if ($taken === 0) {
                    $this->db->table('charges')->where('request_id', $requestId)->update(['kind' => 'declined', 'amount' => 0]);

                    return ChargeStatus::Declined;
                }

                return ChargeStatus::Charged;
            });
        } catch (PDOException $failure) {
            $this->rethrowUnlessUnreachable($failure);

            return ChargeStatus::Unavailable;
        }
    }

    public function refund(
        string $requestId,
        string $chargeRequestId,
        string $reservationId,
        string $guestEmail,
        int $amountInCents,
    ): RefundStatus {
        $amount = $this->amount($amountInCents);

        try {
            return $this->db->transaction(function () use ($requestId, $chargeRequestId, $reservationId, $guestEmail, $amount): RefundStatus {
                if ($this->claim($chargeRequestId, $reservationId, $guestEmail, 'void', '0')) {
                    return RefundStatus::Refunded;
                }

                if ($this->kindOf($chargeRequestId) !== 'charge') {
                    return RefundStatus::Refunded;
                }

                if (! $this->claim($requestId, $reservationId, $guestEmail, 'refund', $amount)) {
                    return RefundStatus::Refunded;
                }

                $given = $this->db->update(
                    'UPDATE accounts SET balance = balance + ? WHERE guest_email = ? AND NOT closed',
                    [$amount, $guestEmail],
                );

                if ($given === 0) {
                    throw new CardClosed;
                }

                return RefundStatus::Refunded;
            });
        } catch (PDOException $failure) {
            $this->rethrowUnlessUnreachable($failure);

            return RefundStatus::Unavailable;
        } catch (CardClosed) {
            return RefundStatus::Refused;
        }
    }

    private function claim(string $requestId, string $reservationId, string $guestEmail, string $kind, string $amount): bool
    {
        return $this->db->table('charges')->insertOrIgnore([
            'request_id' => $requestId,
            'reservation_id' => $reservationId,
            'guest_email' => $guestEmail,
            'kind' => $kind,
            'amount' => $amount,
        ]) === 1;
    }

    private function kindOf(string $requestId): string
    {
        return $this->db->table('charges')->where('request_id', $requestId)->value('kind');
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function rethrowUnlessUnreachable(PDOException $failure): void
    {
        $state = (string) ($failure->errorInfo[0] ?? '');

        if ($state !== '' && ! str_starts_with($state, '08') && ! str_starts_with($state, '57')) {
            throw $failure;
        }

        report($failure);
    }
}
