<?php

declare(strict_types=1);

const HEAD_START_SECONDS = 0.5;
const REASONS = [201 => 'Created', 400 => 'Bad Request', 409 => 'Conflict', 500 => 'Server Error'];

$mayaBase = 'http://127.0.0.1:5080';
$omarBase = $argv[1] ?? $mayaBase;

$booking = function (string $base, string $name): CurlHandle {
    $request = curl_init($base.'/reservations');
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'guestName' => $name,
            'guestEmail' => strtolower($name).'@example.com',
            'room' => 'R7',
            'checkIn' => '2026-11-12',
            'checkOut' => '2026-11-14',
        ]),
    ]);

    return $request;
};

$warmUp = curl_init($mayaBase.'/stats');
curl_setopt($warmUp, CURLOPT_RETURNTRANSFER, true);

if (curl_exec($warmUp) === false) {
    fwrite(STDERR, "No app answers at {$mayaBase}. ".curl_error($warmUp).PHP_EOL);
    exit(1);
}

echo 'Two bookings for R7, 2026-11-12 to 2026-11-14, sent at the same moment.'.PHP_EOL;

if ($omarBase !== $mayaBase) {
    echo "Maya -> {$mayaBase}  Omar -> {$omarBase}".PHP_EOL;
}

$maya = $booking($mayaBase, 'Maya');
$omar = $booking($omarBase, 'Omar');
$multi = curl_multi_init();
curl_multi_add_handle($multi, $maya);
$started = microtime(true);
$omarSent = false;

do {
    if (! $omarSent && microtime(true) - $started >= HEAD_START_SECONDS) {
        curl_multi_add_handle($multi, $omar);
        $omarSent = true;
    }

    curl_multi_exec($multi, $running);

    if (curl_multi_select($multi, 0.02) === -1) {
        usleep(5000);
    }
} while (! $omarSent || $running > 0);

echo PHP_EOL;
$accepted = 0;

foreach (['Maya' => $maya, 'Omar' => $omar] as $name => $request) {
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    $body = substr((string) curl_multi_getcontent($request), 0, 160);
    $accepted += $status === 201 ? 1 : 0;
    echo "{$name} -> {$status} ".(REASONS[$status] ?? '')." {$body}".PHP_EOL;
}

echo PHP_EOL."Accepted bookings for R7 on 12-14 Nov: {$accepted}".PHP_EOL;
echo match (true) {
    $accepted > 1 => 'DOUBLE BOOKED: the room has two confirmed reservations for the same nights.',
    $accepted === 1 => 'CORRECT: one booking was accepted and one was refused.',
    default => 'UNEXPECTED: neither booking was accepted.',
}.PHP_EOL;
