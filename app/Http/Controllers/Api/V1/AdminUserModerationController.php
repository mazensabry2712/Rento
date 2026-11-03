<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BlockUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminUserModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'blocked', 'all'])],
            'role' => ['sometimes', Rule::in(UserRole::publicRegistrationValues())],
            'search' => ['sometimes', 'string', 'max:255'],
            'login_state' => ['sometimes', Rule::in(['entered', 'never_entered'])],
        ]);

        $users = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->when(
                ($validated['status'] ?? 'pending') !== 'all',
                fn ($query) => $query->where('status', $validated['status'] ?? 'pending'),
            )
            ->when(
                isset($validated['role']),
                fn ($query) => $query->where('role', $validated['role']),
            )
            ->when(
                isset($validated['search']),
                fn ($query) => $query->where(function ($builder) use ($validated): void {
                    $search = '%'.$validated['search'].'%';
                    $builder->where('full_name', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhere('phone', 'like', $search);
                }),
            )
            ->when(
                ($validated['login_state'] ?? null) === 'entered',
                fn ($query) => $query->whereNotNull('last_login_at'),
            )
            ->when(
                ($validated['login_state'] ?? null) === 'never_entered',
                fn ($query) => $query->whereNull('last_login_at'),
            )
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return UserResource::collection($users)
            ->additional(['success' => true])
            ->response();
    }

    public function show(int $user): JsonResponse
    {
        $user = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->with('studentProfile')
            ->findOrFail($user);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($user),
                'blocked_reason' => $user->blocked_reason,
                'status_changed_at' => $user->status_changed_at,
                'status_changed_by_admin_id' => $user->status_changed_by_admin_id,
            ],
        ]);
    }

    public function approve(Request $request, int $user): JsonResponse
    {
        $target = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->findOrFail($user);

        if ($target->status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'This account is already approved.',
            ], Response::HTTP_CONFLICT);
        }

        $target->forceFill([
            'status' => 'approved',
            'status_changed_by_admin_id' => $request->user()->id,
            'status_changed_at' => now(),
            'blocked_reason' => null,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'User account approved successfully.',
            'data' => [
                'user' => new UserResource($target->fresh()),
            ],
        ]);
    }

    public function block(BlockUserRequest $request, int $user): JsonResponse
    {
        if ((int) $request->user()->id === $user) {
            return response()->json([
                'success' => false,
                'message' => 'Administrators cannot block their own account.',
            ], Response::HTTP_CONFLICT);
        }

        $target = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->findOrFail($user);

        if ($target->status === 'blocked') {
            return response()->json([
                'success' => false,
                'message' => 'This account is already blocked.',
            ], Response::HTTP_CONFLICT);
        }

        $target->forceFill([
            'status' => 'blocked',
            'status_changed_by_admin_id' => $request->user()->id,
            'status_changed_at' => now(),
            'blocked_reason' => $request->validated('reason'),
        ])->save();

        // Revoke all existing sessions immediately; blocked accounts cannot reuse old tokens.
        $target->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'User account blocked successfully.',
            'data' => [
                'user' => new UserResource($target->fresh()),
            ],
        ]);
    }
}
