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

Route::post('/invitations/preview', [InvitationController::class, 'preview'])
    ->middleware('throttle:invitations-preview');

Route::post('/invitations/accept', [InvitationController::class, 'accept'])
    ->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])
    ->middleware(['web', 'throttle:invitations-accept']);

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

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('throttle:directory-search');
    Route::get('/users/{userId}', [UserController::class, 'show'])
        ->whereNumber('userId');
    Route::patch('/users/{userId}', [UserController::class, 'update'])
        ->whereNumber('userId')
        ->middleware('throttle:auth-sensitive');
    Route::patch('/users/{userId}/status', [UserController::class, 'toggleStatus'])
        ->whereNumber('userId')
        ->middleware('throttle:auth-sensitive');

    Route::get('/users/{userId}/sessions', [SessionController::class, 'userIndex'])
        ->whereNumber('userId');
    Route::delete('/users/{userId}/sessions', [SessionController::class, 'userDestroyAll'])
        ->whereNumber('userId')
        ->middleware('throttle:auth-sensitive');
    Route::delete('/users/{userId}/sessions/{sessionId}', [SessionController::class, 'userDestroy'])
        ->whereNumber('userId')
        ->middleware('throttle:auth-sensitive');

    Route::get('/invitations', [InvitationController::class, 'index']);
    Route::post('/invitations', [InvitationController::class, 'store'])
        ->middleware('throttle:invitations-admin');
    Route::post('/invitations/{invitationId}/resend', [InvitationController::class, 'resend'])
        ->whereNumber('invitationId')
        ->middleware('throttle:invitations-admin');
    Route::delete('/invitations/{invitationId}', [InvitationController::class, 'destroy'])
        ->whereNumber('invitationId')
        ->middleware('throttle:auth-sensitive');
});
