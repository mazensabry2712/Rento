<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BlockUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Models\UserDocument;
use App\Services\NotificationDispatcher;
use App\Support\LookupCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'governorate' => ['sometimes', 'nullable', 'string', Rule::in(app(LookupCatalog::class)->governorateValues())],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
        ]);

        $governorateLabel = isset($validated['governorate'])
            ? collect(app(LookupCatalog::class)->governorates())->firstWhere('value', $validated['governorate'])['label'] ?? null
            : null;

        $users = User::query()
            ->with(['studentProfile', 'statusChangedByAdmin:id,full_name'])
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
                filled($validated['search'] ?? null),
                fn ($query) => $query->where(function ($builder) use ($validated): void {
                    $searchTerm = trim($validated['search']);
                    $search = '%'.$searchTerm.'%';
                    $builder->where('full_name', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhere('phone', 'like', $search);

                    if (ctype_digit($searchTerm)) {
                        $builder->orWhere('id', (int) $searchTerm);
                    }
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
            ->when(
                isset($validated['gender']),
                fn ($query) => $query->where('gender', $validated['gender']),
            )
            ->when(
                isset($validated['governorate']),
                fn ($query) => $query->whereIn('governorate', array_values(array_unique(array_filter([
                    $validated['governorate'],
                    $governorateLabel,
                ])))),
            )
            ->when(
                filled($validated['from'] ?? null),
                fn ($query) => $query->whereDate('created_at', '>=', $validated['from']),
            )
            ->when(
                filled($validated['to'] ?? null),
                fn ($query) => $query->whereDate('created_at', '<=', $validated['to']),
            )
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'blocked' => (int) ($counts['blocked'] ?? 0),
        ];

        return UserResource::collection($users)
            ->additional(['success' => true, 'summary' => $summary])
            ->response();
    }

    public function show(int $user): JsonResponse
    {
        $user = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->with(['studentProfile', 'statusChangedByAdmin:id,full_name'])
            ->findOrFail($user);

        $identityDocument = UserDocument::query()
            ->where('user_id', $user->id)
            ->where('document_type', 'identity_card')
            ->latest('created_at')
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($user),
                'identity_document' => $identityDocument === null ? null : [
                    'id' => $identityDocument->id,
                    'review_status' => $identityDocument->review_status,
                    'original_name' => $identityDocument->original_name,
                    'mime_type' => $identityDocument->mime_type,
                    'size_bytes' => (int) $identityDocument->size_bytes,
                    'rejection_reason' => $identityDocument->rejection_reason,
                    'created_at' => $identityDocument->created_at,
                    'file_url' => route('api.v1.admin.identity-documents.file', $identityDocument),
                ],
                'blocked_reason' => $user->blocked_reason,
                'status_changed_at' => $user->status_changed_at,
                'status_changed_by_admin_id' => $user->status_changed_by_admin_id,
                'status_changed_by_admin' => $user->statusChangedByAdmin === null ? null : [
                    'id' => $user->statusChangedByAdmin->id,
                    'full_name' => $user->statusChangedByAdmin->full_name,
                ],
            ],
        ]);
    }

    public function approve(Request $request, int $user): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $user): User|JsonResponse {
            $target = User::query()
                ->where('role', '!=', UserRole::Admin->value)
                ->with('studentProfile')
                ->lockForUpdate()
                ->findOrFail($user);

            if ($target->status === 'approved') {
                return response()->json([
                    'success' => false,
                    'message' => 'This account is already approved.',
                ], Response::HTTP_CONFLICT);
            }

            if (in_array($target->role, [UserRole::Student, UserRole::Owner, UserRole::Broker], true)
                && $target->identity_verification_status !== 'approved') {
                return response()->json([
                    'success' => false,
                    'code' => 'identity_verification_required',
                    'message' => 'The national identity document must be approved before this account can be approved.',
                    'data' => ['identity_verification_status' => $target->identity_verification_status],
                ], Response::HTTP_CONFLICT);
            }

            if ($target->role === UserRole::Student
                && $target->studentProfile?->verification_status !== 'approved') {
                return response()->json([
                    'success' => false,
                    'code' => 'student_verification_required',
                    'message' => 'The student verification document must be approved before this account can be approved.',
                    'data' => ['verification_status' => $target->studentProfile?->verification_status],
                ], Response::HTTP_CONFLICT);
            }

            $target->forceFill([
                'status' => 'approved',
                'status_changed_by_admin_id' => $request->user()->id,
                'status_changed_at' => now(),
                'blocked_reason' => null,
            ])->save();

            return $target->fresh(['studentProfile']);
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        app(NotificationDispatcher::class)->send(
            $result,
            'account_approved',
            'تم تفعيل حسابك في RENTO',
            'تمت الموافقة على حسابك. يمكنك الآن تسجيل الدخول واستخدام التطبيق.',
            ['user_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'User account approved successfully.',
            'data' => [
                'user' => new UserResource($result),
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

        $alreadyBlocked = $target->status === 'blocked';
        $reason = $request->validated('reason');

        $target->forceFill([
            'status' => 'blocked',
            'status_changed_by_admin_id' => $alreadyBlocked
                ? $target->status_changed_by_admin_id
                : $request->user()->id,
            'status_changed_at' => $alreadyBlocked
                ? $target->status_changed_at
                : now(),
            'blocked_reason' => $reason,
        ])->save();

        // Revoke all sessions on the initial block; changing the reason for an
        // already blocked account must not affect its blocked state or sessions.
        if (! $alreadyBlocked) {
            $target->tokens()->delete();
        }

        app(NotificationDispatcher::class)->send(
            $target,
            'account_blocked',
            $alreadyBlocked ? 'تم تحديث سبب إيقاف حسابك في RENTO' : 'تم إيقاف حسابك في RENTO',
            ($alreadyBlocked ? 'تم تحديث سبب إيقاف حسابك. السبب: ' : 'تم إيقاف حسابك. السبب: ')
                .$reason.' يرجى التواصل مع الدعم لمزيد من التفاصيل.',
            [
                'user_id' => (string) $target->id,
                'blocked_reason' => $reason,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => $alreadyBlocked
                ? 'User account block reason updated successfully.'
                : 'User account blocked successfully.',
            'data' => [
                'blocked_reason' => $reason,
                'reason' => $reason,
                'user' => new UserResource($target->fresh()),
            ],
        ]);
    }
}
