<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\AvailabilityCache;
use App\Http\ClosureReads;
use App\Http\ClosureUnitOfWork;
use App\Http\CountingReservationStore;
use App\Http\KeyValueStore;
use App\Http\ReadAnswer;
use App\Http\ReadFrom;
use App\Http\Reads;
use App\Http\ReadYourWrites;
use App\Http\RedisKeyValueStore;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Broker;
use App\Modules\Notifications\EmailService;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Notifications\Internal\OutboxNotificationSender;
use App\Modules\Notifications\Internal\PostgresEmailLog;
use App\Modules\Notifications\Internal\PostgresOutbox;
use App\Modules\Notifications\Internal\RedisStreamBroker;
use App\Modules\Notifications\OutboxRelay;
use App\Modules\Payments\Internal\PostgresCardCompany;
use App\Modules\Reservations\BookingSaga;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\HotelWork;
use App\Modules\Reservations\Internal\PostgresIdempotencyStore;
use App\Modules\Reservations\Internal\PostgresReservationStore;
use App\Modules\Reservations\Internal\PostgresSagaLog;
use App\Modules\Rooms\Internal\PostgresFrontDesk;
use App\Modules\Rooms\Internal\PostgresRoomCatalog;
use App\Modules\Rooms\RoomCatalog;
use App\Support\Crash;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use PDOException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            RoomCatalog::class,
            fn (): RoomCatalog => new PostgresRoomCatalog(DB::connection()),
        );

        $this->app->singleton(
            KeyValueStore::class,
            fn (): KeyValueStore => new RedisKeyValueStore(Redis::connection()),
        );

        $this->registerBooking();
        $this->registerReads();
        $this->registerMessaging();
    }

    private function registerBooking(): void
    {
        $this->app->singleton(BookingSaga::class, fn (Application $app): BookingSaga => new BookingSaga(
            fn (Closure $work): mixed => $this->hotelTransaction($app, $work),
            new PostgresCardCompany(DB::connection('payments')),
            function (string $chargeRequestId): void {
                if (config('hotel.crash_after_charge')) {
                    Crash::now("HOTEL_CRASH_AFTER_CHARGE: {$chargeRequestId} is charged and the run still says room_reserved - stopping now.");
                }
            },
            fn () => rescue(fn () => $app->make(AvailabilityCache::class)->invalidate()),
        ));

        $this->app->singleton(UnitOfWork::class, fn (Application $app): UnitOfWork => new ClosureUnitOfWork(
            fn (Closure $work): mixed => $this->hotelTransaction(
                $app,
                fn (HotelWork $hotel): mixed => $work($hotel->service, $hotel->keys),
            ),
        ));
    }

    private function registerReads(): void
    {
        $this->app->singleton(
            ReadYourWrites::class,
            fn (): ReadYourWrites => new ReadYourWrites(
                fn (): int => (int) (microtime(true) * 1000),
                (int) config('hotel.read_your_writes_seconds'),
            ),
        );

        $this->app->singleton(Reads::class, fn (Application $app): Reads => new ClosureReads(
            function (ReadFrom $wanted, Closure $work) use ($app): ReadAnswer {
                if ($wanted === ReadFrom::Replica) {
                    try {
                        return new ReadAnswer($work($this->bookingService($app, DB::connection('replica'))[0]), ReadFrom::Replica);
                    } catch (PDOException $failure) {
                        report($failure);
                    }
                }

                return new ReadAnswer($work($this->bookingService($app, DB::connection())[0]), ReadFrom::Primary);
            },
        ));
    }

    private function registerMessaging(): void
    {
        $this->app->singleton(Broker::class, fn (): Broker => new RedisStreamBroker(Redis::connection('broker')));

        $this->app->singleton(OutboxRelay::class, fn (Application $app): OutboxRelay => new OutboxRelay(
            new PostgresOutbox(DB::connection()),
            $app->make(Broker::class),
            fn (Closure $work): mixed => DB::transaction($work),
            function (int $noteId): void {
                if (config('hotel.crash_before_mark')) {
                    Crash::now("HOTEL_CRASH_BEFORE_MARK: note {$noteId} is published and not marked sent - stopping now.");
                }
            },
        ));

        $this->app->singleton(EmailService::class, fn (Application $app): EmailService => new EmailService(
            $app->make(Broker::class),
            new PostgresEmailLog(DB::connection()),
            new EmailNotificationSender((float) config('hotel.email_seconds')),
            fn (Closure $work): mixed => DB::transaction($work),
        ));
    }

    private function hotelTransaction(Application $app, Closure $work): mixed
    {
        return DB::transaction(function () use ($app, $work): mixed {
            $db = DB::connection();
            [$service, $store] = $this->bookingService($app, $db);
            $done = $work(new HotelWork($service, new PostgresIdempotencyStore($db), new PostgresSagaLog($db)));
            $store->saveChanges();

            return $done;
        });
    }

    private function bookingService(Application $app, ConnectionInterface $db): array
    {
        $rooms = $app->make(RoomCatalog::class)->all();
        $store = new PostgresReservationStore($db, $rooms);

        return [
            new BookingService(
                $rooms,
                new CountingReservationStore($store, $app->make(Stats::class)),
                new PostgresFrontDesk($db),
                new OutboxNotificationSender($db),
                $this->slowStep(),
            ),
            $store,
        ];
    }

    private function slowStep(): ?Closure
    {
        $seconds = (float) config('hotel.slow_step');

        return $seconds > 0 ? fn () => usleep((int) ($seconds * 1_000_000)) : null;
    }
}
