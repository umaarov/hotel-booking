<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final readonly class SpecialRequestEdit
{
    public function __construct(
        public EditOutcome $outcome,
        public ?string $specialRequest = null,
        public array $version = [],
    ) {}
}
