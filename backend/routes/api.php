<?php

use App\Http\Controllers\Api\V1\AgentFinanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BatterySwapController;
use App\Http\Controllers\Api\V1\ChargingController;
use App\Http\Controllers\Api\V1\IoTController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('/register/customer', [AuthController::class, 'registerCustomer'])->middleware('throttle:10,1');
        Route::post('/register/agent', [AuthController::class, 'registerAgent'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:5,1');
        Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    Route::prefix('agent')->middleware(['auth:sanctum', 'user.type:agent'])->group(function (): void {
        Route::get('/finance/summary', [AgentFinanceController::class, 'summary']);
        Route::post('/finance/withdrawals', [AgentFinanceController::class, 'requestWithdrawal']);
    });

    Route::prefix('charging')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/quote', [ChargingController::class, 'quote']);
        Route::post('/initiate', [ChargingController::class, 'initiate']);
        Route::get('/sessions/{session:uuid}', [ChargingController::class, 'show']);
    });

    Route::prefix('swaps')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/initiate', [BatterySwapController::class, 'initiate']);
        Route::post('/{swap:uuid}/recharge/start', [BatterySwapController::class, 'startRecharge'])
            ->middleware('user.type:agent');
        Route::post('/recharges/{recharge:uuid}/complete', [BatterySwapController::class, 'completeRecharge'])
            ->middleware('user.type:agent');
    });

    Route::prefix('payments')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/initiate', [PaymentController::class, 'initiate']);
        Route::get('/{payment:uuid}/status', [PaymentController::class, 'status']);
    });

    Route::post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:120,1');

    Route::prefix('iot')->middleware(['device.auth', 'throttle:120,1'])->group(function (): void {
        Route::post('/heartbeat', [IoTController::class, 'heartbeat']);
        Route::post('/telemetry', [IoTController::class, 'telemetry']);
        Route::post('/commands/{command:uuid}/ack', [IoTController::class, 'acknowledgeCommand']);
        Route::post('/events', [IoTController::class, 'recordEvent']);
    });
});
