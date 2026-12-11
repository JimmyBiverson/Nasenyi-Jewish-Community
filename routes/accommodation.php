<?php

use App\Http\Controllers\AccommodationController;
use Illuminate\Support\Facades\Route;

Route::prefix('accommodation')->name('accommodation.')->controller(AccommodationController::class)->group(function (): void {
    Route::get('/', 'home')->name('home');
    Route::get('rooms', 'rooms')->name('rooms');
    Route::get('rooms/{slug}', 'room')->name('room');
    Route::get('packages/{slug}', 'package')->name('package');
    Route::get('{page}', 'page')->whereIn('page', ['airport-transfers', 'kosher-meals', 'packages', 'gallery', 'policies', 'faqs', 'contact'])->name('page');
    Route::get('booking', 'booking')->name('booking');
    Route::post('booking', 'advance')->middleware('throttle:20,1')->name('advance');
    Route::get('booking/payment', 'review')->name('review');
    Route::post('booking/payment', 'reserve')->middleware('throttle:8,1')->name('reserve');
    Route::get('booking/confirmation', 'confirmation')->middleware('signed:relative')->name('confirmation');
    Route::post('booking/pay', 'pay')->middleware(['signed:relative', 'throttle:8,1'])->name('pay');
    Route::get('booking/document/{document}', 'document')->whereIn('document', ['invoice', 'receipt', 'calendar'])->middleware('signed:relative')->name('document');
    Route::get('booking/callback', 'callback')->middleware('throttle:120,1')->name('callback');
    Route::get('booking/ipn', 'ipn')->middleware('throttle:120,1')->name('ipn');
    Route::get('manage-booking', 'manage')->name('manage');
    Route::post('manage-booking', 'lookup')->middleware('throttle:5,1')->name('lookup');
    Route::post('manage-booking/request', 'requestChange')->middleware(['signed:relative', 'throttle:6,1'])->name('request');
    Route::post('manage-booking/add-on/quote', 'previewAddOn')->middleware(['signed:relative', 'throttle:12,1'])->name('addon.quote');
    Route::post('manage-booking/add-on', 'addOn')->middleware(['signed:relative', 'throttle:6,1'])->name('addon');
});
