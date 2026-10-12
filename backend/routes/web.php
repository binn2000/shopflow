<?php

use App\Http\Controllers\Web\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Printable receipt (opened from the admin order page; needs the admin's web session).
Route::get('/receipts/{order}', [ReceiptController::class, 'show'])
    ->middleware('auth')->whereNumber('order')->name('receipts.show');
