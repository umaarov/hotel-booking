<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Broker;
use App\Modules\Notifications\Delivery;
use App\Modules\Notifications\EmailLog;
use App\Modules\Notifications\EmailService;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Notifications\Note;
use App\Modules\Notifications\Outbox;
use App\Modules\Notifications\OutboxRelay;
use Closure;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class OutboxTest extends TestCase
{
    private array $events = [];

    private array $published = [];

    private bool $sent = false;

    public function test_the_relay_publishes_a_note_before_it_marks_it_sent(): void
    {
        $this->assertTrue($this->relay()->publishNext());
        $this->assertFalse($this->relay()->publishNext());

        $this->assertSame(['publish 9001', 'mark 9001'], $this->events);
    }

    public function test_a_relay_that_dies_before_marking_publishes_the_note_again(): void
    {
        try {
            $this->relay(fn () => throw new RuntimeException('the relay dies here'))->publishNext();
        } catch (RuntimeException) {
            $this->assertFalse($this->sent);
        }

        $this->relay()->publishNext();

        $this->assertSame(['publish 9001', 'publish 9001', 'mark 9001'], $this->events);
    }

    public function test_a_note_handed_over_twice_sends_one_email(): void
    {
        $this->published = [new Delivery('1-0', $this->note()), new Delivery('2-0', $this->note())];
        $sender = new EmailNotificationSender;
        $said = [];

        $service = new EmailService($this->broker(), $this->emailLog(), $sender, fn (Closure $work): mixed => $work());
        $handled = $service->handleWaiting(function (string $line) use (&$said): void {
            $said[] = $line;
        });

        $this->assertSame(2, $handled);
        $this->assertSame(1, $sender->sent());
        $this->assertSame(['ack 1-0', 'ack 2-0'], $this->events);
        $this->assertSame('Note 9001 again: already handled, no second email.', $said[1]);
    }

    private function relay(?Closure $beforeMark = null): OutboxRelay
    {
        return new OutboxRelay(
            $this->outbox(),
            $this->broker(),
            fn (Closure $work): mixed => $work(),
            $beforeMark ?? function (): void {},
        );
    }

    private function note(): Note
    {
        return new Note(
            9001,
            'BookingConfirmed',
            'R101',
            '{"guestEmail":"maya@example.com","room":"R7","checkIn":"2026-11-12","checkOut":"2026-11-14"}',
        );
    }

    private function outbox(): Outbox
    {
        return new class(fn (): ?Note => $this->sent ? null : $this->note(), function (int $id): void {
            $this->sent = true;
            $this->events[] = "mark $id";
        }) implements Outbox
        {

            public function __construct(private readonly Closure $next, private readonly Closure $mark) {}

            public function lockNextUnsent(): ?Note
            {
                return ($this->next)();
            }

            public function markSent(int $noteId): void
            {
                ($this->mark)($noteId);
            }
        };
    }

    private function broker(): Broker
    {
        return new class(function (string $event): void {
            $this->events[] = $event;
        }, fn (): array => $this->published) implements Broker
        {

            public function __construct(private readonly Closure $record, private readonly Closure $waiting) {}

            public function prepare(): void {}

            public function publish(Note $note): void
            {
                ($this->record)("publish {$note->id}");
            }

            public function read(): array
            {
                return ($this->waiting)();
            }

            public function acknowledge(Delivery $delivery): void
            {
                ($this->record)("ack {$delivery->entryId}");
            }

            public function reconnect(): void {}
        };
    }

    private function emailLog(): EmailLog
    {
        return new class implements EmailLog
        {
            private array $handled = [];

            public function record(int $noteId, string $reservationId): bool
            {
                $first = ! isset($this->handled[$noteId]);
                $this->handled[$noteId] = true;

                return $first;
            }
        };
    }
}
