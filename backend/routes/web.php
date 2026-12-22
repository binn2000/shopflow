<?php

use App\Http\Controllers\Web\LanguageController;
use App\Http\Controllers\Web\ReceiptController;
use App\Http\Controllers\Web\Storefront\CartController;
use App\Http\Controllers\Web\Storefront\ShopController;
use App\Http\Middleware\Storefront;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return config('storefront.store_id') ? redirect()->route('shop.home') : view('welcome');
});

// Public shop (TASK-038, ADR-036); 404 until STOREFRONT_STORE_ID names a store.
Route::prefix('shop')->name('shop.')->middleware(Storefront::class)->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('home');
    Route::get('/products/{product}', [ShopController::class, 'show'])->whereNumber('product')->name('product');
    Route::get('/products/{product}/image', [ShopController::class, 'image'])->whereNumber('product')->name('image');
    Route::get('/cart', [CartController::class, 'show'])->name('cart');
    Route::post('/cart', [CartController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
    Route::patch('/cart/{variant}', [CartController::class, 'update'])->whereNumber('variant')->name('cart.update');
    Route::post('/orders', [CartController::class, 'order'])->middleware('throttle:5,1')->name('order.place');
    Route::get('/orders/{uuid}', [CartController::class, 'confirmation'])->whereUuid('uuid')->name('order');
});

// Admin panel language switch (works before sign-in too).
Route::get('/language/{locale}', LanguageController::class)->name('language');

// Authorises the admin panel's private-channel subscriptions with the web session (the apps use the same
// channels through /api/v1/broadcasting/auth with a bearer token). Same channel rules: routes/channels.php.
Route::post('/broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware(['web', 'auth'])->name('admin.broadcasting.auth');

// Printable receipt (opened from the admin order page; needs the admin's web session).
Route::get('/receipts/{order}', [ReceiptController::class, 'show'])
    ->middleware('auth')->whereNumber('order')->name('receipts.show');
