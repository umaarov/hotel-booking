<?php

declare(strict_types=1);

use App\Http\Controllers\HotelController;
use Illuminate\Support\Facades\Route;

Route::get('/openapi.yaml', [HotelController::class, 'contract']);
Route::get('/stats', [HotelController::class, 'stats']);
Route::get('/rooms/availability', [HotelController::class, 'findFreeRooms']);
Route::post('/reservations', [HotelController::class, 'reserve']);
Route::delete('/reservations/{id}', [HotelController::class, 'cancel']);
