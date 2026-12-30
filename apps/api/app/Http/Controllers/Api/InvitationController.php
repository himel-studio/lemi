<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptInvitationRequest;
use App\Http\Requests\PreviewInvitationRequest;
use App\Http\Requests\StoreInvitationRequest;
use App\Http\Resources\UserInvitationResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use App\Support\SecurityConfigValidator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    private const int MAX_EMAIL_SENDS_PER_HOUR = 5;

    private const int EMAIL_BUDGET_DECAY_SECONDS = 3600;

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', UserInvitation::class);

        $query = UserInvitation::query()->with('inviter');

        $status = $request->query('status');

        if ($status === 'pending') {
            $query->pending();
        } elseif ($status === 'accepted') {
            $query->whereNotNull('accepted_at');
        } elseif ($status === 'revoked') {
            $query->whereNotNull('revoked_at');
        } elseif ($status === 'expired') {
            $query
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '<=', now());
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $invitations = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return UserInvitationResource::collection($invitations);
    }

    public function store(StoreInvitationRequest $request): JsonResponse
    {
        Gate::authorize('create', UserInvitation::class);
        SecurityConfigValidator::frontendUrl();

        $validated = $request->validated();
        $canonicalEmail = Str::lower(trim($validated['email']));
        $deliveryKey = $this->deliveryBudgetKey($request->user(), $canonicalEmail);

        if (RateLimiter::tooManyAttempts($deliveryKey, self::MAX_EMAIL_SENDS_PER_HOUR)) {
            return response()->json([
                'message' => 'Too Many Attempts.',
            ], 429);
        }

        $rawToken = Str::random(64);
        $expiresAt = now()->addHours((int) config('auth.invitation_expires_hours', 72));

        try {
            $invitation = DB::transaction(function () use ($validated, $canonicalEmail, $rawToken, $expiresAt, $request): UserInvitation {
                if (User::query()->whereRaw('LOWER(email) = ?', [$canonicalEmail])->exists()) {
                    throw ValidationException::withMessages([
                        'email' => ['A user with this email address already exists.'],
                    ]);
                }

                $now = now();

                UserInvitation::query()
                    ->whereRaw('LOWER(email) = ?', [$canonicalEmail])
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '<=', $now)
                    ->update(['pending_email' => null]);

                UserInvitation::query()
                    ->whereRaw('LOWER(email) = ?', [$canonicalEmail])
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', $now)
                    ->update([
                        'revoked_at' => $now,
                        'pending_email' => null,
                    ]);

                return UserInvitation::query()->create([
                    'name' => $validated['name'] ?? null,
                    'email' => $canonicalEmail,
                    'pending_email' => $canonicalEmail,
                    'role' => $validated['role'],
                    'token_hash' => hash('sha256', $rawToken),
                    'invited_by' => $request->user()->getKey(),
                    'expires_at' => $expiresAt,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'A pending invitation already exists for this email address.',
            ], 409);
        }

        RateLimiter::hit($deliveryKey, self::EMAIL_BUDGET_DECAY_SECONDS);

        Notification::route('mail', $invitation->email)
            ->notify(new UserInvitationNotification($invitation, $rawToken));

        return (new UserInvitationResource($invitation->load('inviter')))
            ->response()
            ->setStatusCode(201);
    }

    public function resend(Request $request, int|string $invitationId): JsonResponse
    {
        Gate::authorize('create', UserInvitation::class);
        SecurityConfigValidator::frontendUrl();

        $parsedId = $this->parseInvitationId($invitationId);

        if ($parsedId === null) {
            abort(404);
        }

        $rawToken = Str::random(64);
        $expiresAt = now()->addHours((int) config('auth.invitation_expires_hours', 72));
        $deliveryKey = null;

        try {
            $result = DB::transaction(function () use ($parsedId, $rawToken, $expiresAt, $request, &$deliveryKey): UserInvitation|JsonResponse {
                $lockedInvitation = UserInvitation::query()
                    ->whereKey($parsedId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedInvitation === null) {
                    abort(404);
                }

                Gate::authorize('resend', $lockedInvitation);

                if ($lockedInvitation->accepted_at !== null || $lockedInvitation->revoked_at !== null) {
                    throw ValidationException::withMessages([
                        'invitation' => ['Only pending or expired invitations can be resent.'],
                    ]);
                }

                $email = Str::lower(trim($lockedInvitation->email));
                $deliveryKey = $this->deliveryBudgetKey($request->user(), $email);

                if (RateLimiter::tooManyAttempts($deliveryKey, self::MAX_EMAIL_SENDS_PER_HOUR)) {
                    return response()->json([
                        'message' => 'Too Many Attempts.',
                    ], 429);
                }

                $emailExists = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->exists();

                if ($emailExists) {
                    throw ValidationException::withMessages([
                        'email' => ['A user with this email address already exists.'],
                    ]);
                }

                $now = now();

                UserInvitation::query()
                    ->whereKeyNot($lockedInvitation->getKey())
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '<=', $now)
                    ->update(['pending_email' => null]);

                UserInvitation::query()
                    ->whereKeyNot($lockedInvitation->getKey())
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', $now)
                    ->update([
                        'revoked_at' => $now,
                        'pending_email' => null,
                    ]);

                $lockedInvitation->forceFill([
                    'token_hash' => hash('sha256', $rawToken),
                    'expires_at' => $expiresAt,
                    'invited_by' => $request->user()->getKey(),
                    'pending_email' => $email,
                ])->save();

                return $lockedInvitation->refresh()->load('inviter');
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'A pending invitation already exists for this email address.',
            ], 409);
        }

        if ($result instanceof JsonResponse) {
            return $result;
        }

        if (is_string($deliveryKey)) {
            RateLimiter::hit($deliveryKey, self::EMAIL_BUDGET_DECAY_SECONDS);
        }

        Notification::route('mail', $result->email)
            ->notify(new UserInvitationNotification($result, $rawToken));

        return (new UserInvitationResource($result))
            ->response()
            ->setStatusCode(200);
    }

    public function destroy(int|string $invitationId): Response
    {
        Gate::authorize('create', UserInvitation::class);

        $parsedId = $this->parseInvitationId($invitationId);

        if ($parsedId === null) {
            abort(404);
        }

        DB::transaction(function () use ($parsedId): void {
            $lockedInvitation = UserInvitation::query()
                ->whereKey($parsedId)
                ->lockForUpdate()
                ->first();

            if ($lockedInvitation === null) {
                abort(404);
            }

            Gate::authorize('delete', $lockedInvitation);

            if ($lockedInvitation->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'invitation' => ['Accepted invitations cannot be revoked.'],
                ]);
            }

            if ($lockedInvitation->revoked_at === null) {
                $lockedInvitation->markRevoked();
            } elseif ($lockedInvitation->pending_email !== null) {
                $lockedInvitation->forceFill([
                    'pending_email' => null,
                ])->save();
            }
        });

        return response()->noContent();
    }

    public function preview(PreviewInvitationRequest $request): JsonResponse
    {
        $token = $request->validated('token');
        $tokenHash = hash('sha256', $token);
        $invitation = UserInvitation::query()
            ->where('token_hash', $tokenHash)
            ->first();

        if ($invitation === null || ! hash_equals($invitation->token_hash, $tokenHash)) {
            return response()->json([
                'message' => 'Invitation not found.',
            ], 404);
        }

        if ($errorResponse = $this->inactiveInvitationResponse($invitation)) {
            return $errorResponse;
        }

        return response()->json([
            'name' => $invitation->name,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'expires_at' => $invitation->expires_at->toJSON(),
        ], 200);
    }

    public function accept(AcceptInvitationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $tokenHash = hash('sha256', $validated['token']);

        try {
            $result = DB::transaction(function () use ($tokenHash, $validated): User|JsonResponse {
                $lockedInvitation = UserInvitation::query()
                    ->where('token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();

                if ($lockedInvitation === null || ! hash_equals($lockedInvitation->token_hash, $tokenHash)) {
                    return response()->json([
                        'message' => 'Invitation not found.',
                    ], 404);
                }

                if ($errorResponse = $this->inactiveInvitationResponse($lockedInvitation)) {
                    return $errorResponse;
                }

                $issuer = $lockedInvitation->invited_by !== null
                    ? User::query()->whereKey($lockedInvitation->invited_by)->lockForUpdate()->first()
                    : null;

                if ($issuer === null || ! $issuer->is_active || ! $issuer->isAdmin() || ! $issuer->hasTwoFactorEnabled()) {
                    $lockedInvitation->markRevoked();

                    return response()->json([
                        'message' => 'This invitation is no longer valid.',
                    ], 410);
                }

                $email = Str::lower(trim($lockedInvitation->email));

                if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    throw ValidationException::withMessages([
                        'email' => ['A user with this email address already exists.'],
                    ]);
                }

                $user = new User;
                $user->forceFill([
                    'name' => $validated['name'],
                    'email' => $email,
                    'password' => Hash::make($validated['password']),
                    'role' => $lockedInvitation->role,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();

                $lockedInvitation->markAccepted();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => ['A user with this email address already exists.'],
            ]);
        }

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $user = $result->refresh();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->put('auth.session_version', (int) $user->auth_version);
            $request->session()->put('auth.two_factor_verified', false);
        }

        return (new UserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    private function deliveryBudgetKey(User $actor, string $canonicalEmail): string
    {
        return 'invite-send:'.$actor->getKey().':'.sha1($canonicalEmail);
    }

    private function parseInvitationId(int|string $invitationId): ?int
    {
        if (is_int($invitationId)) {
            return $invitationId > 0 ? $invitationId : null;
        }

        if (! ctype_digit($invitationId)) {
            return null;
        }

        $parsed = (int) $invitationId;

        return $parsed > 0 ? $parsed : null;
    }

    private function inactiveInvitationResponse(UserInvitation $invitation): ?JsonResponse
    {
        if ($invitation->accepted_at !== null) {
            return response()->json([
                'message' => 'This invitation has already been accepted.',
            ], 410);
        }

        if ($invitation->revoked_at !== null) {
            return response()->json([
                'message' => 'This invitation has been revoked.',
            ], 410);
        }

        if (! $invitation->expires_at->isFuture()) {
            return response()->json([
                'message' => 'This invitation has expired.',
            ], 410);
        }

        return null;
    }
}
