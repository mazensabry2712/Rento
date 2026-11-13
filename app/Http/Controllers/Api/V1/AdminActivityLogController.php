<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'admin_user_id' => [
                'sometimes',
                'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Admin->value),
            ],
            'action' => ['sometimes', Rule::in(['post', 'put', 'patch', 'delete'])],
            'search' => ['sometimes', 'string', 'max:180'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $search = trim($validated['search'] ?? '');

        $query = AdminActivityLog::query()
            ->with('admin:id,full_name,email')
            ->when(isset($validated['admin_user_id']), fn ($builder) => $builder->where('admin_user_id', $validated['admin_user_id']))
            ->when(isset($validated['action']), fn ($builder) => $builder->where('action', $validated['action']))
            ->when(isset($validated['from']), fn ($builder) => $builder->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($builder) => $builder->whereDate('created_at', '<=', $validated['to']))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('path', 'like', '%'.$search.'%')
                        ->orWhere('ip_address', 'like', '%'.$search.'%')
                        ->orWhere('action', 'like', '%'.$search.'%')
                        ->orWhere('method', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $nested->orWhere('id', (int) $search)
                            ->orWhere('status_code', (int) $search);
                    }

                    $nested->orWhereHas('admin', function ($adminQuery) use ($search): void {
                        $adminQuery->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
                });
            });

        $summary = [
            'total' => (clone $query)->count(),
            'admins' => (clone $query)->whereNotNull('admin_user_id')->distinct()->count('admin_user_id'),
            'latest_at' => (clone $query)->max('created_at'),
        ];

        $logs = (clone $query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->through(fn (AdminActivityLog $log): array => [
                'id' => $log->id,
                'admin' => $log->admin ? [
                    'id' => $log->admin->id,
                    'name' => $log->admin->full_name,
                    'email' => $log->admin->email,
                ] : null,
                'action' => $log->action,
                'path' => $log->path,
                'method' => $log->method,
                'status_code' => $log->status_code,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at,
            ]);

        $admins = User::query()
            ->where('role', UserRole::Admin->value)
            ->orderBy('full_name')
            ->get(['id', 'full_name'])
            ->map(fn (User $admin): array => [
                'id' => $admin->id,
                'name' => $admin->full_name,
            ]);

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'admins' => $admins,
            'summary' => $summary,
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
