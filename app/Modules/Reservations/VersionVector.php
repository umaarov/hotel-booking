<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final class VersionVector
{
    public const THIS_MACHINE = 'A';

    public static function compare(array $basedOn, array $stored): Comparison
    {
        $behind = false;
        $ahead = false;

        foreach (array_keys($basedOn + $stored) as $machine) {
            $behind = $behind || ($basedOn[$machine] ?? 0) < ($stored[$machine] ?? 0);
            $ahead = $ahead || ($basedOn[$machine] ?? 0) > ($stored[$machine] ?? 0);
        }

        return match (true) {
            $behind && $ahead => Comparison::Clash,
            $behind => Comparison::Older,
            $ahead => Comparison::Newer,
            default => Comparison::Same,
        };
    }

    public static function advance(array $basedOn, array $stored): array
    {
        $merged = [];

        foreach (array_keys($basedOn + $stored) as $machine) {
            $merged[$machine] = max($basedOn[$machine] ?? 0, $stored[$machine] ?? 0);
        }

        $merged[self::THIS_MACHINE] = ($merged[self::THIS_MACHINE] ?? 0) + 1;
        ksort($merged);

        return $merged;
    }
}
