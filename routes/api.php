<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Gateway\PaymentController;
use App\Http\Controllers\Gateway\CallbackController;
use App\Http\Controllers\Gateway\WebhookController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Payment Gateway Routes
Route::prefix('gateway')->group(function () {
    // Payment initialization (with rate limiting)
    Route::post('/pay/initialize', [PaymentController::class, 'initialize'])
        ->middleware(\App\Http\Middleware\TenantRateLimiter::class)
        ->name('gateway.initialize');
    
    // Payment callback (redirect from Paystack)
    Route::get('/pay/callback', [CallbackController::class, 'handle'])
        ->name('gateway.callback');
    
    // Webhook endpoint (Paystack notifications)
    Route::post('/webhook/paystack', [WebhookController::class, 'handle'])
        ->name('gateway.webhook');
});
