<?php

use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::prefix('portal/{site:slug}')
    ->name('portal.')
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('/tickets/new', [PortalController::class, 'create'])->name('create');
        Route::post('/tickets', [PortalController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/tickets/{ref}', [PortalController::class, 'show'])->where('ref', '[0-9A-HJKMNP-TV-Z]{26}')->name('show');
    });
