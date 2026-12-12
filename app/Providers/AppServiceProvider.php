<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\ClosureUnitOfWork;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\Internal\PostgresReservationStore;
use App\Modules\Rooms\Internal\PostgresRoomCatalog;
use App\Modules\Rooms\RoomCatalog;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            RoomCatalog::class,
            fn (): RoomCatalog => new PostgresRoomCatalog(DB::connection()),
        );

        $this->app->singleton(UnitOfWork::class, fn (Application $app): UnitOfWork => new ClosureUnitOfWork(
            fn (Closure $work): mixed => DB::transaction(function () use ($app, $work): mixed {
                $rooms = $app->make(RoomCatalog::class)->all();
                $store = new PostgresReservationStore(DB::connection(), $rooms);

                $result = $work(new BookingService($rooms, $store, new EmailNotificationSender));
                $store->saveChanges();

                return $result;
            }),
        ));
    }
}
