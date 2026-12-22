<?php

use App\Http\Controllers\AgentQueueController;
use App\Http\Controllers\PortalController;
use App\Models\Workspace;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $user = $request->user();
    $workspaces = $user?->hasVerifiedEmail()
        ? Workspace::whereIn('id', StaffAccess::activeMemberships()->where('user_id', $user->id)->select('workspace_id'))
            ->orderBy('name')->paginate(25, ['slug', 'name'])
        : [];

    return view('welcome', ['workspaces' => $workspaces]);
})->middleware('cache.headers:private;no_store')->name('home');

Route::prefix('portal/{site:slug}')
    ->name('portal.')
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('/tickets/new', [PortalController::class, 'create'])->name('create');
        Route::post('/tickets', [PortalController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/tickets/{ref}', [PortalController::class, 'show'])->where('ref', '[0-9A-HJKMNP-TV-Z]{26}')->name('show');
    });

Route::prefix('w/{ws:slug}/tickets')
    ->name('agent.')
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function () {
        Route::get('/', [AgentQueueController::class, 'index'])->name('index');
        Route::get('/{id}', [AgentQueueController::class, 'show'])->whereNumber('id')->name('show');
        Route::patch('/{id}/assign', [AgentQueueController::class, 'assign'])->whereNumber('id')->name('assign');
    });
