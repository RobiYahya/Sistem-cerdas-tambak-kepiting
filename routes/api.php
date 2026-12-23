<?php

use App\Http\Controllers\Api\IoTApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AquaCrab IoT Edge / ESP32 & MQTT Bridge API Routes
|--------------------------------------------------------------------------
| Seluruh endpoint di bawah memvalidasi token perangkat (Header X-API-Token,
| atau Authorization: Bearer <token>).
*/
Route::prefix('iot/{kodeUnit}')->middleware('throttle:120,1')->group(function () {
    Route::post('/telemetry', [IoTApiController::class, 'ingestTelemetry'])->name('api.iot.telemetry');
    Route::post('/heartbeat', [IoTApiController::class, 'heartbeat'])->name('api.iot.heartbeat');
    Route::post('/actuator/ack', [IoTApiController::class, 'ackActuator'])->name('api.iot.actuator-ack');
    Route::get('/sync', [IoTApiController::class, 'syncConfig'])->name('api.iot.sync');
});
