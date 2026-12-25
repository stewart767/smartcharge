<?php

use App\Http\Controllers\Api\V1\PartnerIntegrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SmartCharge Partner & External System Integration API Routes
|--------------------------------------------------------------------------
|
| Dedicated route file for authorized system-to-system integrations sharing
| Agent, Client (Customer), Station, and Charging Session information.
| Every endpoint requires a valid X-Api-Key header with explicit scopes,
| enforces per-client rate limiting, and logs every request for audit.
|
*/

Route::prefix('integrations')->group(function (): void {
    // Agent information sharing
    Route::middleware('api.client:agents:read')->group(function (): void {
        Route::get('/agents', [PartnerIntegrationController::class, 'agents']);
        Route::get('/agents/{agent:uuid}', [PartnerIntegrationController::class, 'showAgent']);
    });

    // Client (Customer) information sharing
    Route::middleware('api.client:clients:read')->group(function (): void {
        Route::get('/clients', [PartnerIntegrationController::class, 'clients']);
        Route::get('/clients/{customer:uuid}', [PartnerIntegrationController::class, 'showClient']);
    });

    // Station registry sharing
    Route::middleware('api.client:stations:read')->group(function (): void {
        Route::get('/stations', [PartnerIntegrationController::class, 'stations']);
    });

    // Charging session summary sharing
    Route::middleware('api.client:sessions:read')->group(function (): void {
        Route::get('/sessions', [PartnerIntegrationController::class, 'sessions']);
    });
});
