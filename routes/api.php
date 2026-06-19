<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmailController;
use App\Http\Controllers\Api\SmtpProviderController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // Auth
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login',    [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {

        // Auth management
        Route::post('auth/logout',               [AuthController::class, 'logout']);
        Route::get('auth/tokens',                [AuthController::class, 'tokens']);
        Route::delete('auth/tokens/{id}',        [AuthController::class, 'revokeToken']);

        // Dashboard
        Route::get('dashboard/stats',            [DashboardController::class, 'stats']);

        // Emails
        Route::post('emails', [EmailController::class, 'send'])->middleware('throttle:email-send');
        Route::get('emails',                     [EmailController::class, 'index']);
        Route::get('emails/{uuid}',              [EmailController::class, 'show']);
        Route::post('emails/{uuid}/cancel',      [EmailController::class, 'cancel']);
        Route::get('emails/{uuid}/logs',         [EmailController::class, 'logs']);

        // SMTP Providers
        Route::get('providers',                  [SmtpProviderController::class, 'index']);
        Route::post('providers',                 [SmtpProviderController::class, 'store']);
        Route::get('providers/{smtpProvider}',   [SmtpProviderController::class, 'show']);
        Route::put('providers/{smtpProvider}',   [SmtpProviderController::class, 'update']);
        Route::delete('providers/{smtpProvider}',[SmtpProviderController::class, 'destroy']);
        Route::post('providers/{smtpProvider}/test', [SmtpProviderController::class, 'test']);

        // Webhooks
        Route::get('webhooks',                   [WebhookController::class, 'index']);
        Route::post('webhooks',                  [WebhookController::class, 'store']);
        Route::get('webhooks/{webhook}',         [WebhookController::class, 'show']);
        Route::put('webhooks/{webhook}',         [WebhookController::class, 'update']);
        Route::delete('webhooks/{webhook}',      [WebhookController::class, 'destroy']);
        Route::post('webhooks/{webhook}/rotate-secret', [WebhookController::class, 'rotateSecret']);
    });
});
