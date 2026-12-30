<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptInvitationRequest;
use App\Http\Requests\StoreInvitationRequest;
use App\Http\Resources\UserInvitationResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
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

        $validated = $request->validated();
        $rawToken = Str::random(64);
        $expiresAt = now()->addHours((int) config('auth.invitation_expires_hours', 72));

        $invitation = DB::transaction(function () use ($validated, $rawToken, $expiresAt, $request): UserInvitation {
            UserInvitation::query()
                ->whereRaw('LOWER(email) = ?', [$validated['email']])
                ->pending()
                ->update(['revoked_at' => now()]);

            return UserInvitation::query()->create([
                'name' => $validated['name'] ?? null,
                'email' => $validated['email'],
                'role' => $validated['role'],
                'token_hash' => hash('sha256', $rawToken),
                'invited_by' => $request->user()->getKey(),
                'expires_at' => $expiresAt,
            ]);
        });

        Notification::route('mail', $invitation->email)
            ->notify(new UserInvitationNotification($invitation, $rawToken));

        return (new UserInvitationResource($invitation->load('inviter')))
            ->response()
            ->setStatusCode(201);
    }

    public function resend(UserInvitation $invitation): JsonResponse
    {
        Gate::authorize('resend', $invitation);

        $rawToken = Str::random(64);
        $expiresAt = now()->addHours((int) config('auth.invitation_expires_hours', 72));

        $updatedInvitation = DB::transaction(function () use ($invitation, $rawToken, $expiresAt): UserInvitation {
            $lockedInvitation = UserInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvitation->accepted_at !== null || $lockedInvitation->revoked_at !== null) {
                throw ValidationException::withMessages([
                    'invitation' => ['Only pending or expired invitations can be resent.'],
                ]);
            }

            $email = Str::lower(trim($lockedInvitation->email));

            $emailExists = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->exists();

            if ($emailExists) {
                throw ValidationException::withMessages([
                    'email' => ['A user with this email address already exists.'],
                ]);
            }

            UserInvitation::query()
                ->whereKeyNot($lockedInvitation->getKey())
                ->whereRaw('LOWER(email) = ?', [$email])
                ->pending()
                ->update(['revoked_at' => now()]);

            $lockedInvitation->forceFill([
                'token_hash' => hash('sha256', $rawToken),
                'expires_at' => $expiresAt,
            ])->save();

            return $lockedInvitation->refresh()->load('inviter');
        });

        Notification::route('mail', $updatedInvitation->email)
            ->notify(new UserInvitationNotification($updatedInvitation, $rawToken));

        return (new UserInvitationResource($updatedInvitation))
            ->response()
            ->setStatusCode(200);
    }

    public function destroy(UserInvitation $invitation): Response
    {
        Gate::authorize('delete', $invitation);

        DB::transaction(function () use ($invitation): void {
            $lockedInvitation = UserInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvitation->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'invitation' => ['Accepted invitations cannot be revoked.'],
                ]);
            }

            if ($lockedInvitation->revoked_at === null) {
                $lockedInvitation->forceFill([
                    'revoked_at' => now(),
                ])->save();
            }
        });

        return response()->noContent();
    }

    public function showByToken(string $token): JsonResponse
    {
        $invitation = $this->findByRawToken($token);

        if ($invitation === null) {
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

    public function accept(AcceptInvitationRequest $request, string $token): JsonResponse
    {
        $invitation = $this->findByRawToken($token);

        if ($invitation === null) {
            return response()->json([
                'message' => 'Invitation not found.',
            ], 404);
        }

        if ($errorResponse = $this->inactiveInvitationResponse($invitation)) {
            return $errorResponse;
        }

        $validated = $request->validated();

        try {
            $user = DB::transaction(function () use ($invitation, $validated): User {
                $lockedInvitation = UserInvitation::query()
                    ->whereKey($invitation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedInvitation->isPending()) {
                    throw ValidationException::withMessages([
                        'token' => ['This invitation is no longer valid.'],
                    ]);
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
                    'password' => $validated['password'],
                    'role' => $lockedInvitation->role,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();

                $lockedInvitation->forceFill([
                    'accepted_at' => now(),
                ])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => ['A user with this email address already exists.'],
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('web')->login($user);

        return (new UserResource($user->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    private function findByRawToken(string $token): ?UserInvitation
    {
        return UserInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();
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
