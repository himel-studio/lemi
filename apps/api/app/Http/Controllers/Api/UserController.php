<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ToggleUserStatusRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\SessionManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(
        private readonly SessionManager $sessions,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = User::query();

        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $escaped = addcslashes(Str::lower($search), '\\%_');
            $pattern = '%'.$escaped.'%';
            $query->where(function ($builder) use ($pattern): void {
                $builder
                    ->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        $role = $request->query('role');

        if (is_string($role) && UserRole::tryFrom($role) !== null) {
            $query->where('role', $role);
        }

        $status = $request->query('status');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 50);
        $page = min(max($request->integer('page', 1), 1), 100);

        $users = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        return UserResource::collection($users);
    }

    public function show(Request $request, int|string $userId): JsonResponse
    {
        $actor = $request->user();
        $parsedId = $this->parseUserId($userId);

        if (! $actor->isAdmin() && ! $actor->isStaff()) {
            if ($parsedId === null || (string) $actor->getKey() !== (string) $parsedId) {
                abort(403);
            }
        }

        if ($parsedId === null) {
            abort(404);
        }

        $user = User::query()->find($parsedId);

        if ($user === null) {
            abort(404);
        }

        Gate::authorize('view', $user);

        return (new UserResource($user))
            ->response()
            ->setStatusCode(200);
    }

    public function update(UpdateUserRequest $request, int|string $userId): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        $parsedId = $this->parseUserId($userId);

        if ($parsedId === null) {
            abort(404);
        }

        $validated = $request->validated();

        try {
            $updatedUser = DB::transaction(function () use ($request, $parsedId, $validated): User {
                $actor = User::query()
                    ->whereKey($request->user()->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $actor->is_active || ! $actor->isAdmin()) {
                    abort(403);
                }

                $activeAdminIds = User::query()
                    ->where('role', UserRole::Admin->value)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->pluck('id');

                $lockedUser = User::query()
                    ->whereKey($parsedId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedUser === null) {
                    abort(404);
                }

                Gate::forUser($actor)->authorize('update', $lockedUser);

                if (array_key_exists('role', $validated)) {
                    Gate::forUser($actor)->authorize('updateRole', $lockedUser);
                }

                if (array_key_exists('email', $validated)) {
                    $candidateEmail = Str::lower(trim($validated['email']));
                    $emailTaken = User::query()
                        ->whereRaw('LOWER(email) = ?', [$candidateEmail])
                        ->whereKeyNot($lockedUser->getKey())
                        ->exists();

                    if ($emailTaken) {
                        throw ValidationException::withMessages([
                            'email' => ['The email has already been taken.'],
                        ]);
                    }
                }

                $roleChanged = false;
                $demotedFromAdmin = false;

                if (array_key_exists('role', $validated)) {
                    $newRole = UserRole::from($validated['role']);
                    $roleChanged = $lockedUser->role !== $newRole;

                    if ($roleChanged && $lockedUser->isAdmin() && $newRole !== UserRole::Admin) {
                        if ($actor->is($lockedUser)) {
                            throw ValidationException::withMessages([
                                'role' => ['You cannot demote your own admin account.'],
                            ]);
                        }

                        if ($lockedUser->is_active && $activeAdminIds->count() <= 1 && $activeAdminIds->contains($lockedUser->getKey())) {
                            throw ValidationException::withMessages([
                                'role' => ['You cannot demote the last active admin account.'],
                            ]);
                        }

                        $demotedFromAdmin = true;
                    }
                }

                $previousEmail = Str::lower($lockedUser->email);

                $fillableUpdates = array_intersect_key($validated, array_flip(['name', 'email']));
                if ($fillableUpdates !== []) {
                    $lockedUser->fill($fillableUpdates);
                }

                if (array_key_exists('role', $validated)) {
                    $lockedUser->forceFill([
                        'role' => UserRole::from($validated['role']),
                    ]);
                }

                $lockedUser->save();

                if ($previousEmail !== Str::lower($lockedUser->email)) {
                    $this->deletePasswordResetTokens($lockedUser->getKey(), $previousEmail);
                }

                if ($roleChanged) {
                    $this->sessions->revokeAllForUser($lockedUser);

                    if ($demotedFromAdmin) {
                        $this->revokePendingInvitationsByIssuer($lockedUser->getKey());
                    }
                }

                return $lockedUser->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => ['The email has already been taken.'],
            ]);
        }

        return (new UserResource($updatedUser))
            ->response()
            ->setStatusCode(200);
    }

    public function toggleStatus(ToggleUserStatusRequest $request, int|string $userId): JsonResponse
    {
        $actor = $request->user();

        if (! $actor->isAdmin() && ! $actor->isStaff()) {
            abort(403);
        }

        $parsedId = $this->parseUserId($userId);

        if ($parsedId === null) {
            abort(404);
        }

        $isActive = $request->boolean('is_active');

        $updatedUser = DB::transaction(function () use ($actor, $parsedId, $isActive): User {
            $lockedActor = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedActor->is_active || (! $lockedActor->isAdmin() && ! $lockedActor->isStaff())) {
                abort(403);
            }

            $activeAdminIds = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id');

            $lockedUser = User::query()
                ->whereKey($parsedId)
                ->lockForUpdate()
                ->first();

            if ($lockedUser === null) {
                abort(404);
            }

            if ($lockedActor->isAdmin() && $lockedActor->is($lockedUser)) {
                if (! $isActive) {
                    throw ValidationException::withMessages([
                        'is_active' => ['You cannot deactivate your own account.'],
                    ]);
                }

                return $lockedUser->refresh();
            }

            if ($lockedActor->isStaff() && ! $lockedUser->isUser()) {
                abort(404);
            }

            Gate::forUser($lockedActor)->authorize('toggleStatus', $lockedUser);

            if ($lockedUser->is_active === $isActive) {
                return $lockedUser->refresh();
            }

            if (! $isActive && $lockedUser->isAdmin() && $lockedUser->is_active && $activeAdminIds->count() <= 1 && $activeAdminIds->contains($lockedUser->getKey())) {
                throw ValidationException::withMessages([
                    'is_active' => ['You cannot deactivate the last active admin account.'],
                ]);
            }

            $lockedUser->forceFill([
                'is_active' => $isActive,
                'deactivated_at' => $isActive ? null : now(),
            ])->save();

            if (! $isActive) {
                $this->sessions->revokeAllForUser($lockedUser);
                $this->deletePasswordResetTokens($lockedUser->getKey(), Str::lower($lockedUser->email));
                $this->revokePendingInvitationsByIssuer($lockedUser->getKey());
            }

            return $lockedUser->refresh();
        });

        return (new UserResource($updatedUser))
            ->response()
            ->setStatusCode(200);
    }

    private function deletePasswordResetTokens(int $userId, string $email): void
    {
        DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
            ->where(function ($query) use ($userId, $email): void {
                $query
                    ->where('user_id', $userId)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);
            })
            ->delete();
    }

    private function revokePendingInvitationsByIssuer(int $issuerId): void
    {
        UserInvitation::query()
            ->where('invited_by', $issuerId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'pending_email' => null,
            ]);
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
