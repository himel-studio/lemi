<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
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
        $sessions = $this->sessions->listForUser(
            $request->user(),
            $currentSessionId,
            $request->integer('per_page', 50),
        );

        return response()->json([
            'data' => SessionResource::collection($sessions)->resolve(),
        ]);
    }

    public function destroy(Request $request, string $sessionId): Response
    {
        Gate::authorize('sessions.revokeOwn');

        $revokedRawId = $this->sessions->revokeOne($request->user(), $sessionId);

        if ($revokedRawId !== null && $request->hasSession() && hash_equals($request->session()->getId(), $revokedRawId)) {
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

    public function userIndex(Request $request, int|string $userId): JsonResponse
    {
        $actor = $request->user();

        if (! $actor->isAdmin() && ! $actor->isStaff()) {
            abort(403);
        }

        $parsedId = $this->parseUserId($userId);

        if ($parsedId === null) {
            abort(404);
        }

        $target = $actor->isAdmin()
            ? User::query()->find($parsedId)
            : User::query()->whereKey($parsedId)->where('role', UserRole::User->value)->first();

        if ($target === null) {
            abort(404);
        }

        Gate::authorize('sessions.viewForUser', $target);

        $currentSessionId = $actor->is($target) && $request->hasSession()
            ? $request->session()->getId()
            : null;

        $sessions = $this->sessions->listForUser(
            $target,
            $currentSessionId,
            $request->integer('per_page', 50),
        );

        return response()->json([
            'data' => SessionResource::collection($sessions)->resolve(),
        ]);
    }

    public function userDestroy(Request $request, int|string $userId, string $sessionId): Response
    {
        $actor = $request->user();

        if (! $actor->isAdmin()) {
            abort(403);
        }

        $parsedId = $this->parseUserId($userId);

        if ($parsedId === null) {
            abort(404);
        }

        $target = User::query()->find($parsedId);

        if ($target === null) {
            abort(404);
        }

        Gate::authorize('sessions.revokeForUser', $target);

        $revokedRawId = $this->sessions->revokeOne($target, $sessionId);

        if ($revokedRawId !== null && $actor->is($target) && $request->hasSession() && hash_equals($request->session()->getId(), $revokedRawId)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function userDestroyAll(Request $request, int|string $userId): Response
    {
        $actor = $request->user();

        if (! $actor->isAdmin()) {
            abort(403);
        }

        $parsedId = $this->parseUserId($userId);

        if ($parsedId === null) {
            abort(404);
        }

        $target = User::query()->find($parsedId);

        if ($target === null) {
            abort(404);
        }

        Gate::authorize('sessions.revokeForUser', $target);

        $this->sessions->revokeAllForUser($target);

        if ($actor->is($target) && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function parseUserId(int|string $userId): ?int
    {
        if (is_int($userId)) {
            return $userId > 0 ? $userId : null;
        }

        if (! ctype_digit($userId)) {
            return null;
        }

        $parsed = (int) $userId;

        return $parsed > 0 ? $parsed : null;
    }
}
