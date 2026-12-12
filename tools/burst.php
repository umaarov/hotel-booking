<?php

declare(strict_types=1);

const BASE = 'http://127.0.0.1:5080';
const BOOKINGS = 30;

function call(string $path, ?array $body = null): array
{
    $handle = curl_init(BASE.$path);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);

    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $answer = curl_exec($handle);

    if ($answer === false) {
        fwrite(STDERR, 'Request failed: '.curl_error($handle).PHP_EOL);
        exit(1);
    }

    return [curl_getinfo($handle, CURLINFO_HTTP_CODE), $answer, curl_getinfo($handle, CURLINFO_TOTAL_TIME)];
}

echo 'Sending '.BOOKINGS.' bookings, one after another...'.PHP_EOL.PHP_EOL;

$accepted = 0;
$refused = 0;
$slowest = 0.0;
$started = microtime(true);

for ($index = 0; $index < BOOKINGS; $index++) {
    $night = 1 + intdiv($index, 2);
    $room = $index % 2 === 0 ? 'R7' : 'R8';

    [$status, , $seconds] = call('/reservations', [
        'guestName' => "Guest{$night}{$room}",
        'guestEmail' => "guest{$night}{$room}@example.com",
        'room' => $room,
        'checkIn' => sprintf('2026-12-%02d', $night),
        'checkOut' => sprintf('2026-12-%02d', $night + 1),
    ]);

    $slowest = max($slowest, $seconds);
    $status === 201 ? $accepted++ : $refused++;
}

printf("Accepted: %d\nRefused: %d\nSlowest booking: %.0f ms\nTotal: %.1f s\n\n", $accepted, $refused, $slowest * 1000, microtime(true) - $started);
echo 'GET /stats'.PHP_EOL.call('/stats')[1].PHP_EOL;
