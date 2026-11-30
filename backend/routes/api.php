<?php

use App\Http\Controllers\Api\V1\AgentFinanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BatterySwapController;
use App\Http\Controllers\Api\V1\ChargingController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\IoTController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use Illuminate\Support\Facades\Route;

// ─── Health Check ─────────────────────────────────────────────────────────────
Route::get('/v1/health', function () {
    return response()->json([
        'status'    => 'ok',
        'service'   => 'SmartCharge Tanzania API',
        'timestamp' => now()->toIso8601String(),
        'version'   => 'v1',
    ]);
})->middleware('throttle:60,1');

Route::prefix('v1')->group(function (): void {

    // ─── Auth ────────────────────────────────────────────────────────────────
    Route::prefix('auth')->group(function (): void {
        Route::post('/register/customer', [AuthController::class, 'registerCustomer'])->middleware('throttle:10,1');
        Route::post('/register/agent',    [AuthController::class, 'registerAgent'])->middleware('throttle:10,1');
        Route::post('/login',             [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/otp/send',          [AuthController::class, 'sendOtp'])->middleware('throttle:5,1');
        Route::post('/otp/verify',        [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
        Route::post('/password/reset',    [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me',              [AuthController::class, 'me']);
            Route::put('/me',              [AuthController::class, 'updateProfile']);
            Route::post('/logout',         [AuthController::class, 'logout']);
            Route::post('/fcm-token',      [NotificationController::class, 'registerToken']);
        });
    });

    // ─── Customer ────────────────────────────────────────────────────────────
    Route::prefix('customer')
        ->middleware(['auth:sanctum', 'user.type:customer'])
        ->group(function (): void {
            Route::get('/sessions',             [CustomerController::class, 'chargingHistory']);
            Route::get('/sessions/{session:uuid}/receipt', [CustomerController::class, 'receipt']);
            Route::get('/stations/nearby',      [CustomerController::class, 'nearbyStations']);
            Route::get('/notifications',             [NotificationController::class, 'index']);
            Route::post('/notifications/{id}/read',  [NotificationController::class, 'markRead']);
            Route::post('/notifications/read-all',   [NotificationController::class, 'markAllRead']);
        });

    // ─── Agent ───────────────────────────────────────────────────────────────
    Route::prefix('agent')
        ->middleware(['auth:sanctum', 'user.type:agent'])
        ->group(function (): void {
            // Finance / wallet
            Route::get('/finance/summary',      [AgentFinanceController::class, 'summary']);
            Route::get('/finance/wallet',       [AgentFinanceController::class, 'summary']); // alias for Flutter
            Route::get('/finance/transactions', [AgentFinanceController::class, 'transactions']);
            Route::post('/finance/withdrawals', [AgentFinanceController::class, 'requestWithdrawal']);
            Route::get('/finance/withdrawals',  [AgentFinanceController::class, 'withdrawalHistory']);

            // Charging sessions
            Route::get('/sessions',             [AgentFinanceController::class, 'chargingSessions']);
            Route::get('/devices',              [AgentFinanceController::class, 'devices']);

            // Notifications
            Route::get('/notifications',             [NotificationController::class, 'index']);
            Route::post('/notifications/{id}/read',  [NotificationController::class, 'markRead']);
            Route::post('/notifications/read-all',   [NotificationController::class, 'markAllRead']);
        });

    // ─── Charging ────────────────────────────────────────────────────────────
    Route::prefix('charging')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/quote',                   [ChargingController::class, 'quote']);
        Route::post('/initiate',               [ChargingController::class, 'initiate']);
        Route::get('/sessions/{session:uuid}', [ChargingController::class, 'show']);
    });

    // ─── Battery Swaps ───────────────────────────────────────────────────────
    Route::prefix('swaps')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/initiate',                                  [BatterySwapController::class, 'initiate']);
        Route::post('/{swap:uuid}/recharge/start',               [BatterySwapController::class, 'startRecharge'])
            ->middleware('user.type:agent');
        Route::post('/recharges/{recharge:uuid}/complete',       [BatterySwapController::class, 'completeRecharge'])
            ->middleware('user.type:agent');
    });

    // ─── Payments ────────────────────────────────────────────────────────────
    Route::prefix('payments')->middleware('auth:sanctum')->group(function (): void {
        Route::post('/initiate',               [PaymentController::class, 'initiate']);
        Route::get('/{payment:uuid}/status',   [PaymentController::class, 'status']);
    });

    Route::post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:120,1');

    // ─── Subscriptions ───────────────────────────────────────────────────────
    Route::prefix('subscriptions')->middleware('auth:sanctum')->group(function (): void {
        Route::get('/plans',      [SubscriptionController::class, 'plans']);
        Route::post('/subscribe', [SubscriptionController::class, 'subscribe']);
        Route::get('/current',    [SubscriptionController::class, 'current']);
        Route::post('/cancel',    [SubscriptionController::class, 'cancel']);
    });

    // ─── IoT (Agent Box) ─────────────────────────────────────────────────────
    Route::prefix('iot')->middleware(['device.auth', 'throttle:120,1'])->group(function (): void {
        Route::post('/heartbeat',                          [IoTController::class, 'heartbeat']);
        Route::post('/telemetry',                          [IoTController::class, 'telemetry']);
        Route::post('/commands/{command:uuid}/ack',        [IoTController::class, 'acknowledgeCommand']);
        Route::post('/events',                             [IoTController::class, 'recordEvent']);
    });
});
