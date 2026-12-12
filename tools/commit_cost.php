<?php

declare(strict_types=1);

const WARM_UP = 20;
const MEASURED = 200;

function connect(int $port, string $database): PDO
{
    return new PDO("pgsql:host=127.0.0.1;port={$port};dbname={$database}", 'hotel', 'hotel', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
}

function writeOneRow(PDO $db): void
{
    $db->exec('BEGIN');
    $db->exec('INSERT INTO cost_probe DEFAULT VALUES');
}

function oneAfterTheOther(PDO $hotel, PDO $payments, int $run): void
{
    foreach ([$hotel, $payments] as $db) {
        writeOneRow($db);
        $db->exec('COMMIT');
    }
}

function twoPhase(PDO $hotel, PDO $payments, int $run): void
{
    writeOneRow($hotel);
    writeOneRow($payments);
    $hotel->exec("PREPARE TRANSACTION 'probe-hotel-{$run}'");
    $payments->exec("PREPARE TRANSACTION 'probe-payments-{$run}'");
    $hotel->exec("INSERT INTO cost_decisions (run) VALUES ({$run})");
    $hotel->exec("COMMIT PREPARED 'probe-hotel-{$run}'");
    $payments->exec("COMMIT PREPARED 'probe-payments-{$run}'");
}

function measure(Closure $job, PDO $hotel, PDO $payments, int &$run): array
{
    $times = [];

    for ($i = 0; $i < WARM_UP + MEASURED; $i++) {
        $start = hrtime(true);
        $job($hotel, $payments, ++$run);

        if ($i >= WARM_UP) {
            $times[] = (hrtime(true) - $start) / 1_000_000;
        }
    }

    sort($times);

    return [$times[intdiv(MEASURED, 2)], $times[(int) ceil(MEASURED * 0.95) - 1]];
}

$hotel = connect((int) (getenv('DB_PORT') ?: 5432), 'hotel');
$payments = connect((int) (getenv('DB_PAYMENTS_PORT') ?: 5434), 'payments');

foreach ([$hotel, $payments] as $db) {
    $db->exec('CREATE TABLE IF NOT EXISTS cost_probe (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY)');
}

$hotel->exec('CREATE TABLE IF NOT EXISTS cost_decisions (run bigint PRIMARY KEY)');

$run = 0;

foreach ([1, 2, 3] as $round) {
    [$median, $p95] = measure(oneAfterTheOther(...), $hotel, $payments, $run);
    printf("run %d  one after the other  median %.2f ms  p95 %.2f ms\n", $round, $median, $p95);
    [$median, $p95] = measure(twoPhase(...), $hotel, $payments, $run);
    printf("run %d  two-phase commit     median %.2f ms  p95 %.2f ms\n", $round, $median, $p95);
}

$hotel->exec('DROP TABLE cost_decisions');

foreach ([$hotel, $payments] as $db) {
    $db->exec('DROP TABLE cost_probe');
}
