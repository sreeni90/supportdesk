<?php

use App\Http\Controllers\AgentQueueController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\FirstResponseController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReplyDeliveryController;
use App\Http\Controllers\WorkspaceAdminController;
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
        Route::post('/tickets/{ref}/reply', [ConversationController::class, 'customer'])->where('ref', '[0-9A-HJKMNP-TV-Z]{26}')->middleware('throttle:10,1')->name('reply');
        Route::get('/tickets/{ref}', [PortalController::class, 'show'])->where('ref', '[0-9A-HJKMNP-TV-Z]{26}')->name('show');
    });

Route::prefix('w/{ws:slug}/tickets')
    ->name('agent.')
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function () {
        Route::get('/', [AgentQueueController::class, 'index'])->name('index');
        Route::get('/{id}', [AgentQueueController::class, 'show'])->whereNumber('id')->name('show');
        Route::post('/{id}/replies', [ConversationController::class, 'reply'])->whereNumber('id')->middleware('throttle:20,1')->name('reply');
        Route::post('/{id}/notes', [ConversationController::class, 'note'])->whereNumber('id')->middleware('throttle:20,1')->name('note');
        Route::patch('/{id}/state', [ConversationController::class, 'state'])->whereNumber('id')->name('state');
        Route::patch('/{id}/priority', [AgentQueueController::class, 'priority'])->whereNumber('id')->name('priority');
        Route::patch('/{id}/assign', [AgentQueueController::class, 'assign'])->whereNumber('id')->name('assign');
    });

Route::get('/files/{id}', AttachmentController::class)->whereNumber('id')
    ->middleware(['auth', 'verified'])->name('files.download');

Route::prefix('w/{ws:slug}/settings')->name('agent.')
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function () {
        Route::get('/first-response', [FirstResponseController::class, 'index'])->name('sla.index');
        Route::patch('/first-response/{department}', [FirstResponseController::class, 'update'])->whereNumber('department')->name('sla.update');
        Route::get('/deliveries', [ReplyDeliveryController::class, 'index'])->name('deliveries.index');
        Route::post('/deliveries/{delivery}/retry', [ReplyDeliveryController::class, 'retry'])
            ->whereNumber('delivery')->middleware('throttle:6,1')->name('deliveries.retry');
        Route::get('/', [WorkspaceAdminController::class, 'index'])->name('admin');
        Route::post('/departments', [WorkspaceAdminController::class, 'department'])->name('department');
        Route::post('/agents', [WorkspaceAdminController::class, 'agent'])->name('department.agent');
        Route::post('/templates', [WorkspaceAdminController::class, 'template'])->name('template.create');
        Route::patch('/templates/{template}', [WorkspaceAdminController::class, 'template'])->whereNumber('template')->name('template.update');
    });

Route::middleware(['auth', 'verified', 'cache.headers:private;no_store'])->group(function () {
    Route::get('/profile', fn (Request $request) => view('profile', ['user' => $request->user()]))->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/invitation', [MembershipController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');

    Route::prefix('w/{ws:slug}/settings')->group(function () {
        Route::get('/members', [MembershipController::class, 'index'])->name('workspace.members');
        Route::post('/invitations', [MembershipController::class, 'invite'])->middleware('throttle:10,1')->name('workspace.invite');
        Route::patch('/members/{member}', [MembershipController::class, 'member'])->whereNumber('member')->name('workspace.member');
        Route::post('/mail', [MembershipController::class, 'mail'])->middleware('throttle:3,1')->name('workspace.mail');
    });
});

Route::get('/invitation', function (Request $request) {
    if (! $request->user()?->hasVerifiedEmail()) {
        $request->session()->put('url.intended', route('invitation.page'));
    }

    return view('invitation');
})->middleware('cache.headers:private;no_store')->name('invitation.page');
