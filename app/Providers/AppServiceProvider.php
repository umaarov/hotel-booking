<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\ClosureUnitOfWork;
use App\Http\CountingReservationStore;
use App\Http\KeyValueStore;
use App\Http\RedisKeyValueStore;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\Internal\PostgresReservationStore;
use App\Modules\Rooms\Internal\PostgresRoomCatalog;
use App\Modules\Rooms\RoomCatalog;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;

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

        $this->app->singleton(UnitOfWork::class, fn (Application $app): UnitOfWork => new ClosureUnitOfWork(
            fn (Closure $work): mixed => DB::transaction(function () use ($app, $work): mixed {
                $rooms = $app->make(RoomCatalog::class)->all();
                $store = new PostgresReservationStore(DB::connection(), $rooms);

                $counted = new CountingReservationStore($store, $app->make(Stats::class));
                $email = new EmailNotificationSender((float) config('hotel.email_seconds'));
                $service = new BookingService($rooms, $counted, $email, $this->slowStep());
                $result = $work($service);
                $store->saveChanges();

                return $result;
            }),
        ));
    }

    private function slowStep(): ?Closure
    {
        $seconds = (float) config('hotel.slow_step');

        return $seconds > 0 ? fn () => usleep((int) ($seconds * 1_000_000)) : null;
    }
}
