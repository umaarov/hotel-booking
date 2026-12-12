<?php

declare(strict_types=1);

const SEARCHES = 1000;
const BASE_URL = 'http://127.0.0.1:5080';

$checkIn = $argv[1] ?? '2026-11-12';
$checkOut = $argv[2] ?? '2026-11-14';

$client = curl_init();
curl_setopt($client, CURLOPT_RETURNTRANSFER, true);

$get = function (string $path) use ($client): string {
    curl_setopt($client, CURLOPT_URL, BASE_URL.$path);
    $body = curl_exec($client);
    $status = curl_getinfo($client, CURLINFO_RESPONSE_CODE);

    if (! is_string($body) || $status !== 200) {
        fwrite(STDERR, "GET {$path} failed with status {$status}. ".curl_error($client).PHP_EOL);
        exit(1);
    }

    return $body;
};

$counts = fn (): array => json_decode($get('/stats'), true, flags: JSON_THROW_ON_ERROR);
$search = '/rooms/availability?'.http_build_query(['checkIn' => $checkIn, 'checkOut' => $checkOut]);

$before = $counts();
$times = [];
$started = hrtime(true);

for ($i = 0; $i < SEARCHES; $i++) {
    $start = hrtime(true);
    $get($search);
    $times[] = (hrtime(true) - $start) / 1e6;
}

$total = (hrtime(true) - $started) / 1e9;
$after = $counts();

sort($times);
$p95 = $times[(int) ceil(0.95 * SEARCHES) - 1];
$difference = [];

foreach ($after as $name => $value) {
    $difference[$name] = $value - $before[$name];
}

echo SEARCHES." searches for {$checkIn} to {$checkOut}".PHP_EOL;
printf('Average: %.1f ms'.PHP_EOL, array_sum($times) / SEARCHES);
printf('p95: %.1f ms'.PHP_EOL, $p95);
printf('Total: %.1f s'.PHP_EOL, $total);
echo 'GET /stats difference: '.json_encode($difference).PHP_EOL;
