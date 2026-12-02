<?php

use App\Http\Controllers\Admin\AgentBoxController;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ComplianceController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\StationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.dashboard'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::middleware(['auth', 'user.type:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/agents', [AgentController::class, 'index'])->name('agents.index');
    Route::get('/agents/{agent:uuid}', [AgentController::class, 'show'])->name('agents.show');
    Route::post('/agents/{agent:uuid}/approve', [AgentController::class, 'approve'])->name('agents.approve');
    Route::post('/agents/{agent:uuid}/reject', [AgentController::class, 'reject'])->name('agents.reject');
    Route::post('/agents/{agent:uuid}/suspend', [AgentController::class, 'suspend'])->name('agents.suspend');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');

    Route::get('/devices', [AgentBoxController::class, 'index'])->name('devices.index');
    Route::post('/devices', [AgentBoxController::class, 'store'])->name('devices.store');
    Route::get('/devices/{agentBox:uuid}', [AgentBoxController::class, 'show'])->name('devices.show');
    Route::post('/devices/{agentBox:uuid}/assign', [AgentBoxController::class, 'assign'])->name('devices.assign');
    Route::post('/devices/{agentBox:uuid}/commands', [AgentBoxController::class, 'dispatchCommand'])->name('devices.commands');

    Route::get('/stations', [StationController::class, 'index'])->name('stations.index');
    Route::post('/stations', [StationController::class, 'store'])->name('stations.store');
    Route::post('/stations/{station:uuid}/approve-compliance', [StationController::class, 'approveCompliance'])->name('stations.approve-compliance');
    Route::post('/stations/{station:uuid}/ports', [StationController::class, 'addPort'])->name('stations.ports.store');

    Route::get('/compliance', [ComplianceController::class, 'index'])->name('compliance.index');
    Route::post('/compliance/reports', [ComplianceController::class, 'generateReport'])->name('compliance.reports.generate');
    Route::get('/compliance/reports/{export:uuid}/download', [ComplianceController::class, 'downloadReport'])->name('compliance.reports.download');

    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finance/payments', [FinanceController::class, 'payments'])->name('finance.payments');
    Route::post('/settlements/{payoutRequest:uuid}/approve', [SettlementController::class, 'approve'])->name('settlements.approve');
    Route::post('/settlements/{payoutRequest:uuid}/reject', [SettlementController::class, 'reject'])->name('settlements.reject');
});
