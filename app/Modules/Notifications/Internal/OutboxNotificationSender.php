<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationSender;
use Illuminate\Database\ConnectionInterface;

final class OutboxNotificationSender implements NotificationSender
{
    private const CONFIRMED = 'BookingConfirmed';

    public function __construct(private readonly ConnectionInterface $db) {}

    public function sendConfirmation(Confirmation $confirmation): void
    {
        $this->db->table('outbox')->insert([
            'event' => self::CONFIRMED,
            'reservation_id' => $confirmation->reservationId,
            'payload' => json_encode([
                'reservationId' => $confirmation->reservationId,
                'guestEmail' => $confirmation->guestEmail,
                'room' => $confirmation->roomNumber,
                'checkIn' => $confirmation->checkIn->format('Y-m-d'),
                'checkOut' => $confirmation->checkOut->format('Y-m-d'),
            ], JSON_THROW_ON_ERROR),
        ]);
    }
}
