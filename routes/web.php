<?php

use App\Http\Controllers\AppointmentReceiptController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\QueueDisplayController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicSiteController::class, 'home'])->name('home');
Route::get('/specialties/{specialty:slug}', [PublicSiteController::class, 'specialty'])->name('specialties.show');
Route::get('/doctors/{doctor:slug}', [PublicSiteController::class, 'doctor'])->name('doctors.show');
Route::get('/news/{newsPost:slug}', [PublicSiteController::class, 'news'])->name('news.show');
Route::get('/privacy', [PublicSiteController::class, 'privacy'])->name('privacy');
Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');
Route::get('/queue-display', [QueueDisplayController::class, 'show'])->name('queue.display');

Route::get('/api/doctors/{doctor}/slots', [PublicSiteController::class, 'slots'])->name('api.doctors.slots');

Route::post('/book/clinic', [BookingController::class, 'storeClinic'])
    ->middleware('throttle:10,1')
    ->name('book.clinic');

Route::post('/book/lab', [BookingController::class, 'storeLab'])
    ->middleware('throttle:10,1')
    ->name('book.lab');

Route::get('/admin/appointments/{appointment}/receipt', [AppointmentReceiptController::class, 'show'])
    ->middleware(\Filament\Http\Middleware\Authenticate::class)
    ->name('appointments.receipt');
