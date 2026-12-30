<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ToggleUserStatusRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\SessionManager;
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

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $users = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return UserResource::collection($users);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return (new UserResource($user))
            ->response()
            ->setStatusCode(200);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        $validated = $request->validated();

        if (array_key_exists('role', $validated)) {
            Gate::authorize('updateRole', $user);
        }

        $updatedUser = DB::transaction(function () use ($request, $user, $validated): User {
            $activeAdminIds = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id');

            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $roleChanged = false;

            if (array_key_exists('role', $validated)) {
                $newRole = UserRole::from($validated['role']);
                $roleChanged = $lockedUser->role !== $newRole;

                if ($roleChanged && $lockedUser->isAdmin() && $newRole !== UserRole::Admin) {
                    if ($request->user()->is($lockedUser)) {
                        throw ValidationException::withMessages([
                            'role' => ['You cannot demote your own admin account.'],
                        ]);
                    }

                    if ($lockedUser->is_active && $activeAdminIds->count() <= 1 && $activeAdminIds->contains($lockedUser->getKey())) {
                        throw ValidationException::withMessages([
                            'role' => ['You cannot demote the last active admin account.'],
                        ]);
                    }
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
                DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                    ->whereRaw('LOWER(email) = ?', [$previousEmail])
                    ->delete();
            }

            if ($roleChanged) {
                $this->sessions->revokeAllForUser($lockedUser);
            }

            return $lockedUser->refresh();
        });

        return (new UserResource($updatedUser))
            ->response()
            ->setStatusCode(200);
    }

    public function toggleStatus(ToggleUserStatusRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();
        $isActive = $request->boolean('is_active');

        if ($actor->isAdmin() && $actor->is($user)) {
            if (! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['You cannot deactivate your own account.'],
                ]);
            }

            return (new UserResource($user->refresh()))
                ->response()
                ->setStatusCode(200);
        }

        Gate::authorize('toggleStatus', $user);

        $updatedUser = DB::transaction(function () use ($user, $isActive): User {
            $activeAdminIds = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id');

            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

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

                DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                    ->whereRaw('LOWER(email) = ?', [Str::lower($lockedUser->email)])
                    ->delete();
            }

            return $lockedUser->refresh();
        });

        return (new UserResource($updatedUser))
            ->response()
            ->setStatusCode(200);
    }
}
