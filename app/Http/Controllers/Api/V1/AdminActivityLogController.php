<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'admin_user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'action' => ['sometimes', 'string', 'max:30'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $logs = AdminActivityLog::query()
            ->with('admin:id,full_name,email')
            ->when(isset($validated['admin_user_id']), fn ($query) => $query->where('admin_user_id', $validated['admin_user_id']))
            ->when(isset($validated['action']), fn ($query) => $query->where('action', $validated['action']))
            ->when(isset($validated['from']), fn ($query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->latest('created_at')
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

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
