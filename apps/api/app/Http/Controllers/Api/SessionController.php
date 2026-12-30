<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SessionResource;
use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionManager $sessions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sessions.viewOwn');

        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
        $sessions = $this->sessions->listForUser($request->user(), $currentSessionId);

        return response()->json([
            'data' => SessionResource::collection($sessions)->resolve(),
        ]);
    }

    public function destroy(Request $request, string $sessionId): Response
    {
        Gate::authorize('sessions.revokeOwn');

        $this->sessions->revokeOne($request->user(), $sessionId);

        if ($request->hasSession() && hash_equals($request->session()->getId(), $sessionId)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function destroyOthers(Request $request): Response
    {
        Gate::authorize('sessions.revokeOwn');

        if ($request->hasSession()) {
            $this->sessions->revokeOthers($request->user(), $request->session()->getId());
        }

        return response()->noContent();
    }

    public function userIndex(Request $request, User $user): JsonResponse
    {
        Gate::authorize('sessions.viewForUser', $user);

        $currentSessionId = $request->user()->is($user) && $request->hasSession()
            ? $request->session()->getId()
            : null;

        $sessions = $this->sessions->listForUser($user, $currentSessionId);

        return response()->json([
            'data' => SessionResource::collection($sessions)->resolve(),
        ]);
    }

    public function userDestroy(Request $request, User $user, string $sessionId): Response
    {
        Gate::authorize('sessions.revokeForUser', $user);

        $this->sessions->revokeOne($user, $sessionId);

        if ($request->user()->is($user) && $request->hasSession() && hash_equals($request->session()->getId(), $sessionId)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function userDestroyAll(Request $request, User $user): Response
    {
        Gate::authorize('sessions.revokeForUser', $user);

        $this->sessions->revokeAllForUser($user);

        if ($request->user()->is($user) && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
