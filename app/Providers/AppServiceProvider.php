<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\ClosureUnitOfWork;
use App\Http\UnitOfWork;
use App\Modules\Notifications\Internal\EmailNotificationSender;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\Internal\InMemoryReservationStore;
use App\Modules\Rooms\Internal\InMemoryRoomCatalog;
use App\Modules\Rooms\Room;
use App\Modules\Rooms\RoomCatalog;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RoomCatalog::class, fn (): RoomCatalog => new InMemoryRoomCatalog([
            new Room('R7', 'Standard'),
            new Room('R8', 'Deluxe'),
        ]));

        $this->app->singleton(UnitOfWork::class, function (Application $app): UnitOfWork {
            $service = new BookingService(
                $app->make(RoomCatalog::class)->all(),
                new InMemoryReservationStore,
                new EmailNotificationSender,
            );

            return new ClosureUnitOfWork(fn (Closure $work): mixed => $work($service));
        });
    }
}
