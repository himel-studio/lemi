<?php

use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::get('/invitations/{token}', [InvitationController::class, 'showByToken'])
    ->middleware('throttle:invitations');

Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])
    ->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])
    ->middleware(['web', 'throttle:invitations']);

Route::get('/user', function (Request $request): JsonResponse {
    return (new UserResource($request->user()))
        ->response()
        ->setStatusCode(200);
})->middleware(['auth:sanctum', 'active']);

Route::middleware(['auth:sanctum', 'active', 'admin.2fa'])->group(function (): void {
    Route::get('/sessions', [SessionController::class, 'index']);
    Route::delete('/sessions', [SessionController::class, 'destroyOthers'])
        ->middleware('throttle:auth-sensitive');
    Route::delete('/sessions/{sessionId}', [SessionController::class, 'destroy'])
        ->middleware('throttle:auth-sensitive');

    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/{user}', [UserController::class, 'show']);
    Route::patch('/users/{user}', [UserController::class, 'update']);
    Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus']);

    Route::get('/users/{user}/sessions', [SessionController::class, 'userIndex']);
    Route::delete('/users/{user}/sessions', [SessionController::class, 'userDestroyAll']);
    Route::delete('/users/{user}/sessions/{sessionId}', [SessionController::class, 'userDestroy']);

    Route::get('/invitations', [InvitationController::class, 'index']);
    Route::post('/invitations', [InvitationController::class, 'store'])
        ->middleware('throttle:invitations');
    Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend'])
        ->whereNumber('invitation')
        ->middleware('throttle:invitations');
    Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])
        ->whereNumber('invitation');
});
