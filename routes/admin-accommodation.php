<?php

use App\Http\Controllers\Admin\AccommodationController;
use App\Support\StaffAudit;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/accommodation')->name('admin.accommodation.')->middleware(['auth', 'auth.session', StaffAudit::class])
    ->controller(AccommodationController::class)->group(function (): void {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('bookings/new', 'createBooking')->name('booking.create');
        Route::post('bookings', 'storeBooking')->name('booking.store');
        Route::get('bookings/{id}', 'booking')->whereNumber('id')->name('booking');
        Route::get('bookings/{id}/document/{document}', 'document')->whereNumber('id')->whereIn('document', ['invoice', 'receipt'])->name('document');
        Route::patch('bookings/{id}', 'bookingStatus')->whereNumber('id')->name('booking.status');
        Route::patch('bookings/{id}/stay', 'amendStay')->whereNumber('id')->name('booking.amend');
        Route::post('bookings/{id}/payment', 'recordPayment')->whereNumber('id')->name('payment');
        Route::post('bookings/{id}/payment/reconcile', 'reconcilePayment')->whereNumber('id')->name('payment.reconcile');
        Route::patch('requests/{id}', 'resolveRequest')->whereNumber('id')->name('request.resolve');
        Route::get('finance/export', 'export')->middleware('throttle:12,1')->name('export');
        Route::patch('orders/{id}', 'order')->whereNumber('id')->name('order');
        Route::post('inventory/{id}/block', 'block')->whereNumber('id')->name('block');
        Route::post('settings', 'settings')->name('settings.save');
        Route::post('staff', 'staff')->name('staff.save');
        Route::get('{section}', 'section')->name('section');
        Route::post('{section}', 'save')->name('save');
    });
