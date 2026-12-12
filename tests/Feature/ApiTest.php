<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\ClosureUnitOfWork;
use App\Http\CountingReservationStore;
use App\Http\KeyValueStore;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Notifications\Internal\InMemoryNotificationQueue;
use App\Modules\Notifications\NotificationQueue;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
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

    protected function setUp(): void
    {
        parent::setUp();

        $rooms = [new Room('R7', 'Standard'), new Room('R8', 'Deluxe')];
        $keyValues = new ArrayKeyValueStore;
        $store = new CountingReservationStore(new InMemoryReservationStore, new Stats($keyValues));
        $service = new BookingService($rooms, $store, new EmailNotificationSender);

        $this->app->instance(KeyValueStore::class, $keyValues);
        $this->app->instance(NotificationQueue::class, new InMemoryNotificationQueue);
        $this->app->instance(RoomCatalog::class, new InMemoryRoomCatalog($rooms));
        $this->app->instance(UnitOfWork::class, new ClosureUnitOfWork(fn (Closure $work): mixed => $work($service)));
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

    public function test_the_contract_is_served(): void
    {
        $response = $this->get('/openapi.yaml');

        $response->assertOk()->assertHeader('Content-Type', 'application/yaml');
        $this->assertStringStartsWith('openapi: 3.1.0', $response->getContent());
    }
}
