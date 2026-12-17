<?php

use App\Http\Controllers\Web\ReceiptController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Authorises the admin panel's private-channel subscriptions with the web session (the apps use the same
// channels through /api/v1/broadcasting/auth with a bearer token). Same channel rules: routes/channels.php.
Route::post('/broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware(['web', 'auth'])->name('admin.broadcasting.auth');

// Printable receipt (opened from the admin order page; needs the admin's web session).
Route::get('/receipts/{order}', [ReceiptController::class, 'show'])
    ->middleware('auth')->whereNumber('order')->name('receipts.show');
