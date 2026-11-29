<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CartQuoteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Middleware\EnsureSession;
use App\Http\Middleware\RequireCustomer;
use App\Http\Middleware\RequireIdempotencyKey;
use Illuminate\Support\Facades\Route;

Route::get('/products', [ProductController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::post('/cart/quote', [CartQuoteController::class, 'store']);

Route::post('/auth/register', [AuthController::class, 'register'])->middleware(EnsureSession::class);
Route::post('/auth/login', [AuthController::class, 'login'])->middleware(EnsureSession::class);
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware(EnsureSession::class);
Route::get('/auth/me', [AuthController::class, 'me']);

Route::middleware(RequireCustomer::class)->group(function (): void {
    Route::post('/orders', [CheckoutController::class, 'store'])->middleware(RequireIdempotencyKey::class);
    // A non-ULID id is a 404 from the router itself, with no query.
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereUlid('order');
    Route::get('/me/orders', [OrderController::class, 'index']);
});
