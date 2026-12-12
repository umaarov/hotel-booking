<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

interface Broker
{
    public function prepare(): void;

    public function publish(Note $note): void;

    public function read(): array;

    public function acknowledge(Delivery $delivery): void;

    public function reconnect(): void;
}
