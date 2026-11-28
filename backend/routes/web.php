<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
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
    Route::post('/agents/{agent:uuid}/approve', [AgentController::class, 'approve'])->name('agents.approve');
    Route::post('/agents/{agent:uuid}/reject', [AgentController::class, 'reject'])->name('agents.reject');
    Route::post('/agents/{agent:uuid}/suspend', [AgentController::class, 'suspend'])->name('agents.suspend');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
});
