<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\AvailabilityCache;
use App\Http\ClosureReads;
use App\Http\ClosureUnitOfWork;
use App\Http\CountingReservationStore;
use App\Http\KeyValueStore;
use App\Http\ReadAnswer;
use App\Http\ReadFrom;
use App\Http\Reads;
use App\Http\ReadYourWrites;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Payments\Internal\InMemoryCardCompany;
use App\Modules\Reservations\BookingSaga;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\HotelWork;
use App\Modules\Reservations\Internal\InMemoryIdempotencyStore;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Reservations\Internal\InMemorySagaLog;
use App\Modules\Rooms\Internal\InMemoryFrontDesk;
use App\Modules\Rooms\Internal\InMemoryRoomCatalog;
use App\Modules\Rooms\Room;
use App\Modules\Rooms\RoomCatalog;
use Closure;
use Tests\Fakes\ArrayKeyValueStore;
use Tests\TestCase;

class ApiTest extends TestCase
{
    private const SEARCH = '/rooms/availability?checkIn=2026-11-12&checkOut=2026-11-14';

    private const BOTH_FREE = '{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R7","type":"Standard"},{"number":"R8","type":"Deluxe"}],"next":null}';

    private const ONLY_R8 = '{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R8","type":"Deluxe"}],"next":null}';

    private const MAYA = [
        'guestName' => 'Maya',
        'guestEmail' => 'maya@example.com',
        'room' => 'R7',
        'checkIn' => '2026-11-12',
        'checkOut' => '2026-11-14',
    ];

    private const OMAR = [
        'guestName' => 'Omar',
        'guestEmail' => 'omar@example.com',
        'room' => 'R7',
        'checkIn' => '2026-11-13',
        'checkOut' => '2026-11-15',
    ];

    private InMemoryReservationStore $reservations;

    private InMemoryCardCompany $card;

    private Closure $whileCharging;

    private BookingService $replica;

    private array $rooms;

    private int $now = 1_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();

        $rooms = $this->rooms = [new Room('R7', 'Standard'), new Room('R8', 'Deluxe')];
        $keyValues = new ArrayKeyValueStore;
        $this->reservations = new InMemoryReservationStore;
        $store = new CountingReservationStore($this->reservations, new Stats($keyValues));
        $service = new BookingService($rooms, $store, new InMemoryFrontDesk, new EmailNotificationSender);
        $work = new HotelWork($service, new InMemoryIdempotencyStore, new InMemorySagaLog);
        $hotel = fn (Closure $step): mixed => $step($work);
        $this->card = new InMemoryCardCompany;
        $this->replica = $service;

        $this->app->instance(KeyValueStore::class, $keyValues);
        $this->app->instance(RoomCatalog::class, new InMemoryRoomCatalog($rooms));
        $this->app->instance(UnitOfWork::class, new ClosureUnitOfWork(fn (Closure $step): mixed => $step($service, $work->keys)));
        $this->app->instance(BookingSaga::class, new BookingSaga(
            $hotel,
            $this->card,
            fn (string $chargeRequestId) => ($this->whileCharging)(),
            fn () => $this->app->make(AvailabilityCache::class)->invalidate(),
        ));
        $this->app->instance(Reads::class, new ClosureReads(fn (ReadFrom $wanted, Closure $step): ReadAnswer => new ReadAnswer(
            $step($wanted === ReadFrom::Replica ? $this->replica : $service),
            $wanted,
        )));
        $this->app->instance(ReadYourWrites::class, new ReadYourWrites(fn (): int => $this->now, 5));
        $this->whileCharging = function (): void {};
    }

    private function leaveTheReplicaBehind(): void
    {
        $this->replica = new BookingService($this->rooms, new InMemoryReservationStore, new InMemoryFrontDesk, new EmailNotificationSender);
    }

    public function test_search_answers_200_with_the_free_rooms(): void
    {
        $response = $this->get(self::SEARCH);

        $response->assertOk();
        $this->assertSame(
            '{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R7","type":"Standard"},{"number":"R8","type":"Deluxe"}],"next":null}',
            $response->getContent(),
        );
    }

    public function test_booking_answers_201_and_then_409_for_a_shared_night(): void
    {
        $first = $this->postJson('/reservations', self::MAYA);

        $first->assertCreated();
        $this->assertSame('{"id":"R101","status":"Confirmed","notificationFailed":false}', $first->getContent());

        $this->postJson('/reservations', self::OMAR)
            ->assertStatus(409)
            ->assertJsonPath('title', 'Unavailable');
    }

    public function test_wrong_dates_answer_400_with_problem_details(): void
    {
        $response = $this->postJson('/reservations', [...self::MAYA, 'checkOut' => '2026-11-12']);

        $response->assertStatus(400)->assertHeader('Content-Type', 'application/problem+json');
        $this->assertSame(
            '{"title":"InvalidDates","status":400,"detail":"checkOut must be after checkIn."}',
            $response->getContent(),
        );
    }

    public function test_cancel_answers_204_and_then_404(): void
    {
        $this->postJson('/reservations', self::MAYA);

        $this->deleteJson('/reservations/R101')->assertNoContent();
        $this->deleteJson('/reservations/R101')
            ->assertNotFound()
            ->assertJsonPath('title', 'NotFound');
    }

    public function test_search_pages_with_limit_and_after(): void
    {
        $first = $this->get(self::SEARCH.'&limit=1');

        $first->assertOk();
        $this->assertSame(
            '{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R7","type":"Standard"}],"next":"R7"}',
            $first->getContent(),
        );

        $second = $this->get(self::SEARCH.'&limit=1&after=R7');

        $this->assertSame(
            '{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R8","type":"Deluxe"}],"next":null}',
            $second->getContent(),
        );
    }

    public function test_a_room_the_hotel_does_not_have_answers_400_unknown_room(): void
    {
        $this->postJson('/reservations', [...self::MAYA, 'room' => 'R99'])
            ->assertStatus(400)
            ->assertJsonPath('title', 'UnknownRoom');
    }

    public function test_a_body_with_a_missing_field_answers_400_invalid_request(): void
    {
        $this->postJson('/reservations', ['guestName' => 'Maya'])
            ->assertStatus(400)
            ->assertJsonPath('title', 'InvalidRequest');
    }

    public function test_the_second_search_is_answered_by_the_cache(): void
    {
        $first = $this->get(self::SEARCH);
        $second = $this->get(self::SEARCH);

        $this->assertSame(self::BOTH_FREE, $first->getContent());
        $this->assertSame(self::BOTH_FREE, $second->getContent());
        $this->assertSame(
            '{"searches":2,"databaseQueries":2,"cacheHits":1,"cacheMisses":1,"notificationsAccepted":0,"notificationsRejected":0,"notificationsCompleted":0,"notificationsQueued":0}',
            $this->get('/stats')->getContent(),
        );
    }

    public function test_a_booking_and_a_cancel_make_the_next_search_fresh(): void
    {
        $this->assertSame(self::BOTH_FREE, $this->get(self::SEARCH)->getContent());

        $this->postJson('/reservations', self::MAYA)->assertCreated();
        $this->assertSame(self::ONLY_R8, $this->get(self::SEARCH)->getContent());

        $this->deleteJson('/reservations/R101')->assertNoContent();
        $this->assertSame(self::BOTH_FREE, $this->get(self::SEARCH)->getContent());
    }

    public function test_the_same_key_twice_makes_one_booking_and_returns_the_same_id(): void
    {
        $first = $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-7f3a']);
        $second = $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-7f3a']);

        $first->assertCreated();
        $second->assertCreated();
        $this->assertSame('{"id":"R101","status":"Confirmed","notificationFailed":false}', $first->getContent());
        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame(1, $this->reservations->count());
    }

    public function test_the_same_key_with_a_different_request_is_refused(): void
    {
        $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-7f3a'])->assertCreated();

        $reused = $this->postJson('/reservations', [...self::MAYA, 'room' => 'R8'], ['Idempotency-Key' => 'k-7f3a']);

        $reused->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');
        $this->assertSame(
            '{"title":"IdempotencyKeyReused","status":422,"detail":"This key was used for a different request."}',
            $reused->getContent(),
        );
        $this->assertSame(1, $this->reservations->count());
    }

    public function test_two_different_keys_make_two_bookings(): void
    {
        $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-1'])->assertJsonPath('id', 'R101');
        $this->postJson('/reservations', [...self::MAYA, 'room' => 'R8'], ['Idempotency-Key' => 'k-2'])->assertJsonPath('id', 'R102');
    }

    public function test_a_refused_booking_does_not_keep_its_key(): void
    {
        $this->postJson('/reservations', self::MAYA)->assertCreated();
        $this->postJson('/reservations', self::OMAR, ['Idempotency-Key' => 'k-omar'])->assertStatus(409);
        $this->deleteJson('/reservations/R101')->assertNoContent();

        $this->postJson('/reservations', self::OMAR, ['Idempotency-Key' => 'k-omar'])->assertCreated();
    }

    public function test_a_booking_can_be_read_back(): void
    {
        $this->postJson('/reservations', self::MAYA)->assertCreated();

        $response = $this->get('/reservations/R101');

        $response->assertOk()->assertHeader('Hotel-Read-From', 'replica');
        $this->assertSame(
            '{"id":"R101","room":"R7","checkIn":"2026-11-12","checkOut":"2026-11-14","status":"Confirmed","specialRequest":null,"version":{}}',
            $response->getContent(),
        );
        $this->get('/reservations/R999')->assertNotFound()->assertJsonPath('detail', 'There is no reservation R999.');
    }

    public function test_a_guest_sees_her_own_booking_while_the_replica_is_behind(): void
    {
        $this->leaveTheReplicaBehind();
        $booked = $this->postJson('/reservations', self::MAYA);
        $wroteAt = $booked->getCookie('hotel-wrote-at', false)->getValue();

        $this->withUnencryptedCookie('hotel-wrote-at', $wroteAt)->get('/reservations/R101')
            ->assertOk()
            ->assertHeader('Hotel-Read-From', 'primary');
    }

    public function test_someone_who_has_not_written_reads_the_replica(): void
    {
        $this->leaveTheReplicaBehind();
        $this->postJson('/reservations', self::MAYA)->assertCreated();

        $this->get('/reservations/R101')->assertNotFound()->assertHeader('Hotel-Read-From', 'replica');
        $this->assertSame(self::BOTH_FREE, $this->get(self::SEARCH)->getContent());
    }

    public function test_her_reads_go_back_to_the_replica_when_the_window_ends(): void
    {
        $this->leaveTheReplicaBehind();
        $wroteAt = $this->postJson('/reservations', self::MAYA)->getCookie('hotel-wrote-at', false)->getValue();

        $this->now += 5000;

        $this->withUnencryptedCookie('hotel-wrote-at', $wroteAt)->get('/reservations/R101')
            ->assertNotFound()
            ->assertHeader('Hotel-Read-From', 'replica');
    }

    public function test_a_booking_takes_the_deposit(): void
    {
        $this->postJson('/reservations', self::MAYA)->assertCreated();

        $this->assertSame(26000, $this->card->balanceInCents('maya@example.com'));
    }

    public function test_a_declined_deposit_takes_nothing_and_lets_the_room_go(): void
    {
        $response = $this->postJson('/reservations', [...self::MAYA, 'guestName' => 'Ali', 'guestEmail' => 'ali@example.com']);

        $response->assertStatus(402);
        $this->assertSame(
            '{"title":"DepositDeclined","status":402,"detail":"The card company declined the deposit for this stay. Nothing was taken."}',
            $response->getContent(),
        );
        $this->assertSame(10000, $this->card->balanceInCents('ali@example.com'));
        $this->assertSame(self::BOTH_FREE, $this->get(self::SEARCH)->getContent());
        $this->get('/reservations/R101')->assertJsonPath('status', 'Cancelled');
    }

    public function test_a_repeat_while_the_booking_is_unfinished_is_told_to_wait(): void
    {
        $repeat = null;
        $this->whileCharging = function () use (&$repeat): void {
            $repeat = $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-slow']);
        };

        $first = $this->postJson('/reservations', self::MAYA, ['Idempotency-Key' => 'k-slow']);

        $first->assertCreated();
        $repeat->assertStatus(409)->assertHeader('Retry-After', '1')->assertJsonPath('title', 'BookingInProgress');
    }

    public function test_an_edit_based_on_the_stored_version_is_accepted_and_counted(): void
    {
        $this->postJson('/reservations', self::MAYA)->assertCreated();

        $response = $this->putJson('/reservations/R101/special-request', ['specialRequest' => 'late checkout', 'basedOn' => (object) []]);

        $response->assertOk();
        $this->assertSame('{"id":"R101","specialRequest":"late checkout","version":{"A":1}}', $response->getContent());
        $this->assertSame(
            '{"id":"R101","room":"R7","checkIn":"2026-11-12","checkOut":"2026-11-14","status":"Confirmed","specialRequest":"late checkout","version":{"A":1}}',
            $this->get('/reservations/R101')->getContent(),
        );
    }

    public function test_an_edit_based_on_an_older_version_is_refused(): void
    {
        $this->postJson('/reservations', self::MAYA);
        $this->putJson('/reservations/R101/special-request', ['specialRequest' => 'late checkout', 'basedOn' => (object) []]);

        $this->putJson('/reservations/R101/special-request', ['specialRequest' => 'early check-in', 'basedOn' => (object) []])
            ->assertStatus(409)
            ->assertJsonPath('title', 'VersionStale');
    }

    public function test_two_edits_that_never_saw_each_other_are_both_kept(): void
    {
        $this->postJson('/reservations', self::MAYA);
        $this->putJson('/reservations/R101/special-request', ['specialRequest' => 'late checkout', 'basedOn' => (object) []]);

        $this->putJson('/reservations/R101/special-request', ['specialRequest' => 'extra bed', 'basedOn' => ['B' => 1]])
            ->assertStatus(409)
            ->assertJsonPath('title', 'EditClash');

        $this->assertSame(
            [['reservationId' => 'R101', 'kept' => 'late checkout', 'other' => 'extra bed']],
            $this->reservations->clashes(),
        );
    }

    public function test_a_broken_special_request_body_is_refused(): void
    {
        $this->putJson('/reservations/R101/special-request', ['specialRequest' => ''])
            ->assertStatus(400)
            ->assertJsonPath('title', 'InvalidRequest');
    }

    public function test_the_contract_is_served(): void
    {
        $response = $this->get('/openapi.yaml');

        $response->assertOk()->assertHeader('Content-Type', 'application/yaml');
        $this->assertStringStartsWith('openapi: 3.1.0', $response->getContent());
    }
}
