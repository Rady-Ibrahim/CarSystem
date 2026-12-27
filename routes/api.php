<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\FavouriteController;
use App\Http\Controllers\Api\V1\ListingController;
use App\Http\Controllers\Api\V1\ListingImageController;
use App\Http\Controllers\Api\V1\MyListingController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReportController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    $db = true;

    try {
        DB::select('SELECT 1');
    } catch (\Throwable) {
        $db = false;
    }

    return response()->json([
        'data' => [
            'status' => $db ? 'ok' : 'degraded',
            'db' => $db,
        ],
    ], $db ? 200 : 503);
});

Route::middleware('throttle:lookups')->group(function (): void {
    Route::get('/app/config', [ConfigController::class, 'config']);
    Route::get('/lookups/governorates', [ConfigController::class, 'governorates']);
    Route::get('/lookups/governorates/{governorate}/areas', [ConfigController::class, 'areas']);
    Route::get('/lookups/brands', [ConfigController::class, 'brands']);
    Route::get('/lookups/brands/{brand}/models', [ConfigController::class, 'models']);
    Route::get('/lookups/options', [ConfigController::class, 'options']);
});

Route::middleware('throttle:api')->group(function (): void {
    Route::post('/auth/otp/request', [AuthController::class, 'requestOtp']);
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp']);

    Route::get('/listings', [ListingController::class, 'index']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);

    Route::post('/events', [EventController::class, 'store'])->middleware('throttle:events');
});

Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/users/me', [AuthController::class, 'updateMe']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/account/delete/request', [AuthController::class, 'requestDeleteOtp']);
    Route::delete('/auth/account', [AuthController::class, 'deleteAccount'])->middleware('throttle:account-delete');

    Route::post('/listings/{listing}/contact', [ContactController::class, 'store']);
    Route::post('/listings/{listing}/favourite', [FavouriteController::class, 'store']);
    Route::delete('/listings/{listing}/favourite', [FavouriteController::class, 'destroy']);
    Route::get('/favourites', [FavouriteController::class, 'index']);
    Route::post('/listings/{listing}/reports', [ReportController::class, 'store']);

    Route::get('/my/listings', [MyListingController::class, 'index']);
    Route::post('/my/listings', [MyListingController::class, 'store']);
    Route::get('/my/listings/{listing}', [MyListingController::class, 'show']);
    Route::patch('/my/listings/{listing}', [MyListingController::class, 'update']);
    Route::delete('/my/listings/{listing}', [MyListingController::class, 'destroy']);
    Route::post('/my/listings/{listing}/submit', [MyListingController::class, 'submit']);
    Route::post('/my/listings/{listing}/withdraw', [MyListingController::class, 'withdraw']);
    Route::post('/my/listings/{listing}/sold', [MyListingController::class, 'sold']);
    Route::post('/my/listings/{listing}/renew', [MyListingController::class, 'renew']);

    Route::post('/my/listings/{listing}/images', [ListingImageController::class, 'upload'])->middleware('throttle:image-upload');
    Route::patch('/my/listings/{listing}/images/reorder', [ListingImageController::class, 'reorder']);
    Route::put('/my/listings/{listing}/images/{image}/primary', [ListingImageController::class, 'primary']);
    Route::delete('/my/listings/{listing}/images/{image}', [ListingImageController::class, 'destroy']);
    Route::post('/my/listings/{listing}/images/{image}/retry', [ListingImageController::class, 'retry']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read']);

    Route::post('/devices', [DeviceController::class, 'store']);
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy']);
});
