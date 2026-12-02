<?php

use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'timestamp' => now()->toIso8601String(),
        ]);
    });

    Route::post('/webhooks/payments/{gateway}', [PaymentWebhookController::class, 'handle']);

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    Route::middleware(['auth:sanctum', 'role:super_admin,finance,support'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index']);
    });

    Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
        Route::get('/admin-users', [AdminUserController::class, 'index']);
        Route::post('/admin-users', [AdminUserController::class, 'store']);
        Route::put('/admin-users/{adminUser}', [AdminUserController::class, 'update']);
        Route::patch('/admin-users/{adminUser}', [AdminUserController::class, 'update']);
        Route::delete('/admin-users/{adminUser}', [AdminUserController::class, 'destroy']);

        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        Route::get('/settings', [SettingController::class, 'index']);
        Route::put('/settings', [SettingController::class, 'update']);

        Route::post('/organizations/bulk-action', [OrganizationController::class, 'bulkAction']);
        Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy']);

        Route::post('/packages', [PackageController::class, 'store']);
        Route::put('/packages/{package}', [PackageController::class, 'update']);
        Route::patch('/packages/{package}', [PackageController::class, 'update']);
        Route::patch('/packages/{package}/status', [PackageController::class, 'updateStatus']);
        Route::delete('/packages/{package}', [PackageController::class, 'destroy']);

        Route::post('/payments/checkout', [PaymentController::class, 'checkout']);
        Route::post('/payments/{payment}/verify-client', [PaymentController::class, 'verifyClient']);
        Route::post('/payments/{payment}/demo-complete', [PaymentController::class, 'demoComplete']);

        Route::post('/campaigns', [CampaignController::class, 'store']);
        Route::post('/campaigns/{campaign}/start', [CampaignController::class, 'start']);
        Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause']);
        Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume']);
        Route::post('/campaigns/{campaign}/stop', [CampaignController::class, 'stop']);
    });

    Route::middleware(['auth:sanctum', 'role:super_admin,support'])->group(function () {
        Route::get('/organizations/export', [OrganizationController::class, 'export']);
        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store']);
        Route::get('/organizations/{organization}', [OrganizationController::class, 'show']);
        Route::put('/organizations/{organization}', [OrganizationController::class, 'update']);
        Route::patch('/organizations/{organization}', [OrganizationController::class, 'update']);
        Route::patch('/organizations/{organization}/status', [OrganizationController::class, 'updateStatus']);

        Route::get('/agents', [AgentController::class, 'index']);
        Route::post('/agents', [AgentController::class, 'store']);
        Route::get('/agents/{agent}', [AgentController::class, 'show']);
        Route::put('/agents/{agent}', [AgentController::class, 'update']);
        Route::patch('/agents/{agent}', [AgentController::class, 'update']);
        Route::patch('/agents/{agent}/status', [AgentController::class, 'updateStatus']);
        Route::delete('/agents/{agent}', [AgentController::class, 'destroy']);

        Route::get('/campaigns', [CampaignController::class, 'index']);
        Route::get('/campaigns/{campaign}', [CampaignController::class, 'show']);
        Route::get('/campaigns/{campaign}/contacts', [CampaignController::class, 'contacts']);
        Route::get('/campaigns/{campaign}/export', [CampaignController::class, 'export']);
    });

    Route::middleware(['auth:sanctum', 'role:super_admin,finance'])->group(function () {
        Route::get('/packages', [PackageController::class, 'index']);
        Route::get('/packages/{package}', [PackageController::class, 'show']);

        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/gateway-status', [PaymentController::class, 'gatewayStatus']);
        Route::get('/wallet-transactions', [PaymentController::class, 'walletTransactions']);

        Route::get('/finance/ledger', [FinanceController::class, 'ledger']);
        Route::get('/finance/organizations', [FinanceController::class, 'organizations']);
        Route::get('/finance/filters', [FinanceController::class, 'filters']);
        Route::get('/finance/export', [FinanceController::class, 'export']);
    });
});
