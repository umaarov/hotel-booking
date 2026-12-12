<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Broker;
use App\Modules\Notifications\Delivery;
use App\Modules\Notifications\Note;
use Illuminate\Redis\Connections\Connection;
use RuntimeException;

final class RedisStreamBroker implements Broker
{
    private const STREAM = 'notes';

    private const GROUP = 'email';

    private const CONSUMER = 'hotel';

    public function __construct(private readonly Connection $redis) {}

    public function prepare(): void
    {
        try {
            $this->run(['XGROUP', 'CREATE', self::STREAM, self::GROUP, '0', 'MKSTREAM']);
        } catch (RuntimeException $failure) {
            if (! str_contains($failure->getMessage(), 'BUSYGROUP')) {
                throw $failure;
            }
        }
    }

    public function publish(Note $note): void
    {
        $this->run([
            'XADD', self::STREAM, '*',
            'note', (string) $note->id,
            'event', $note->event,
            'reservation', $note->reservationId,
            'payload', $note->payload,
        ]);
    }

    public function read(): array
    {
        foreach (['0', '>'] as $start) {
            $answer = $this->run(['XREADGROUP', 'GROUP', self::GROUP, self::CONSUMER, 'COUNT', '10', 'STREAMS', self::STREAM, $start]);
            $deliveries = [];

            foreach ($answer ?? [] as [, $entries]) {
                foreach ($entries as [$entryId, $pairs]) {
                    if (! is_array($pairs) || $pairs === []) {
                        continue;
                    }

                    $fields = array_column(array_chunk($pairs, 2), 1, 0);
                    $deliveries[] = new Delivery($entryId, new Note(
                        (int) $fields['note'],
                        $fields['event'],
                        $fields['reservation'],
                        $fields['payload'],
                    ));
                }
            }

            if ($deliveries !== []) {
                return $deliveries;
            }
        }

        return [];
    }

    public function acknowledge(Delivery $delivery): void
    {
        $this->run(['XACK', self::STREAM, self::GROUP, $delivery->entryId]);
    }

    public function reconnect(): void
    {
        $this->redis->client()->disconnect();
    }

    private function run(array $command): mixed
    {
        $failed = false;
        $answer = $this->redis->client()->executeRaw($command, $failed);

        if ($failed) {
            throw new RuntimeException((string) $answer);
        }

        return $answer;
    }
}
