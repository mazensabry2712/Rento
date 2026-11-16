<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CompanyAuditController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        abort_unless(
            $this->teamContext->isPlatformSuperAdmin($actor) || $actor->can('company.audit.view'),
            403,
        );

        $validated = $request->validate([
            'event' => ['sometimes', 'string', 'max:120', 'regex:/\\Acompany\\.[a-z0-9_.]+\\z/'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);
 
        if (isset($validated['from'], $validated['to'])
            && Carbon::parse($validated['to'])->lt(Carbon::parse($validated['from']))) {
            throw ValidationException::withMessages([
                'to' => ['The end date must be on or after the start date.'],
            ]);
        }

        $query = WorkspaceAuditLog::query()
            ->where('company_id', $company->id)
            ->with([
                'actor:id,full_name',
                'subject:id,full_name',
            ])
            ->when(
                isset($validated['event']),
                fn (Builder $builder) => $builder->where('event', $validated['event']),
            )
            ->when(
                isset($validated['from']),
                fn (Builder $builder) => $builder->where(
                    'created_at',
                    '>=',
                    Carbon::parse($validated['from'])->startOfDay(),
                ),
            )
            ->when(
                isset($validated['to']),
                fn (Builder $builder) => $builder->where(
                    'created_at',
                    '<=',
                    Carbon::parse($validated['to'])->endOfDay(),
                ),
            );

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $items = $logs->getCollection()->map(fn (WorkspaceAuditLog $log): array => [
            'id' => $log->id,
            'event' => $log->event,
            'created_at' => $log->created_at,
            'actor' => $log->actor ? ['full_name' => $log->actor->full_name] : null,
            'subject' => $log->subject ? ['full_name' => $log->subject->full_name] : null,
            'metadata' => $this->safeMetadata($log->metadata ?? []),
        ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'meta' => [
                    'current_page' => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                ],
            ],
        ]);
    }

    /**
     * Only expose operational identifiers and controlled permission labels.
     * Network metadata and arbitrary metadata values stay private.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function safeMetadata(array $metadata): array
    {
        $safe = [];

        foreach (['property_id', 'photo_id', 'property_code', 'availability_status', 'status', 'company_slug'] as $key) {
            if (isset($metadata[$key]) && is_scalar($metadata[$key])) {
                $safe[$key] = $metadata[$key];
            }
        }

        foreach (['changed_fields', 'permissions', 'photo_ids'] as $key) {
            if (! isset($metadata[$key]) || ! is_array($metadata[$key])) {
                continue;
            }

            $values = array_slice($metadata[$key], 0, 100);
            $safe[$key] = array_values(array_filter(
                $values,
                fn ($value): bool => is_string($value) || is_int($value),
            ));
        }

        return $safe;
    }
}
