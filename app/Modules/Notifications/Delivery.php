<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

final readonly class Delivery
{
    public function __construct(
        public string $entryId,
        public Note $note,
    ) {}
}
