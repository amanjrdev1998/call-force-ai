<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Public: login + Stripe webhook (Stripe cannot send a Sanctum token).
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/webhooks/stripe', [PaymentController::class, 'webhook']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/2fa/enable', [TwoFactorController::class, 'enable']);
    Route::post('/auth/2fa/verify', [TwoFactorController::class, 'verify']);
    Route::post('/auth/2fa/disable', [TwoFactorController::class, 'disable']);

    // Everyone with an account can see the dashboard.
    Route::get('/dashboard', DashboardController::class);

    // Organizations
    Route::get('/organizations/export', [OrganizationController::class, 'export'])
        ->middleware('permission:organizations.view');
    Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])
        ->middleware('permission:organizations.view');
    Route::get('/organizations', [OrganizationController::class, 'index'])
        ->middleware('permission:organizations.view');
    Route::post('/organizations', [OrganizationController::class, 'store'])
        ->middleware('permission:organizations.create');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])
        ->middleware('permission:organizations.update');
    Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])
        ->middleware('permission:organizations.delete');
    Route::post('/organizations/{organization}/activate', [OrganizationController::class, 'activate'])
        ->middleware('permission:organizations.update');
    Route::post('/organizations/{organization}/deactivate', [OrganizationController::class, 'deactivate'])
        ->middleware('permission:organizations.update');
    Route::post('/organizations/bulk', [OrganizationController::class, 'bulk'])
        ->middleware('permission:organizations.update');

    // Agents
    Route::get('/agents', [AgentController::class, 'index'])->middleware('permission:agents.view');
    Route::get('/agents/{agent}', [AgentController::class, 'show'])->middleware('permission:agents.view');
    Route::post('/agents', [AgentController::class, 'store'])->middleware('permission:agents.manage');
    Route::put('/agents/{agent}', [AgentController::class, 'update'])->middleware('permission:agents.manage');
    Route::delete('/agents/{agent}', [AgentController::class, 'destroy'])->middleware('permission:agents.manage');

    // Packages + purchase history
    Route::get('/packages', [PackageController::class, 'index'])->middleware('permission:packages.view');
    Route::get('/packages/{package}', [PackageController::class, 'show'])->middleware('permission:packages.view');
    Route::get('/packages/{package}/purchases', [PackageController::class, 'purchases'])->middleware('permission:payments.view');
    Route::post('/packages', [PackageController::class, 'store'])->middleware('permission:packages.manage');
    Route::put('/packages/{package}', [PackageController::class, 'update'])->middleware('permission:packages.manage');
    Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->middleware('permission:packages.manage');

    // Payments / Stripe checkout
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:payments.view');
    Route::post('/packages/{package}/checkout', [PaymentController::class, 'checkout'])->middleware('permission:payments.view');
    Route::post('/payments/{payment}/simulate-success', [PaymentController::class, 'simulateSuccess'])->middleware('permission:payments.view');
    Route::get('/settings/gateway', [PaymentController::class, 'gatewaySettings'])->middleware('permission:settings.manage');
    Route::put('/settings/gateway', [PaymentController::class, 'updateGatewaySettings'])->middleware('permission:settings.manage');

    // Finance
    Route::get('/finance', [FinanceController::class, 'index'])->middleware('permission:finance.view');
    Route::get('/finance/totals', [FinanceController::class, 'totals'])->middleware('permission:finance.view');
    Route::get('/finance/export', [FinanceController::class, 'export'])->middleware('permission:finance.export');

    // Campaigns
    Route::get('/campaigns', [CampaignController::class, 'index'])->middleware('permission:campaigns.view');
    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->middleware('permission:campaigns.view');
    Route::get('/campaigns/{campaign}/progress', [CampaignController::class, 'progress'])->middleware('permission:campaigns.view');
    Route::get('/campaigns/{campaign}/report', [CampaignController::class, 'report'])->middleware('permission:campaigns.view');
    Route::post('/campaigns', [CampaignController::class, 'store'])->middleware('permission:campaigns.manage');
    Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->middleware('permission:campaigns.manage');
    Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume'])->middleware('permission:campaigns.manage');
    Route::post('/campaigns/{campaign}/stop', [CampaignController::class, 'stop'])->middleware('permission:campaigns.manage');

    // Audit log (Super Admin only, via permission)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:settings.manage');
});
