<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdminPropertyReportRequest;
use App\Http\Requests\Api\V1\StorePropertyReportRequest;
use App\Http\Requests\Api\V1\UpdatePropertyReportStatusRequest;
use App\Http\Resources\Api\V1\PropertyReportResource;
use App\Models\Property;
use App\Models\PropertyReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PropertyReportController extends Controller
{
    /**
     * Submit a report about a currently published property.
     */
    public function store(StorePropertyReportRequest $request, int $property): JsonResponse
    {
        $target = Property::query()
            ->whereKey($property)
            ->where('status', 'approved')
            ->where('is_approved', true)
            ->firstOrFail();

        $report = PropertyReport::query()->create([
            'property_id' => $target->id,
            'reporter_id' => $request->user()->id,
            'reason' => $request->validated('reason'),
            'description' => $request->validated('description'),
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Property report submitted successfully.',
            'data' => [
                'report' => [
                    'id' => $report->id,
                    'property_id' => $report->property_id,
                    'property_code' => $target->code,
                    'reason' => $report->reason,
                    'description' => $report->description,
                    'status' => $report->status,
                    'created_at' => $report->created_at,
                ],
            ],
        ], 201);
    }

    /**
     * Admin inbox for user reports and manually-created flags.
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'under_review', 'resolved', 'dismissed'])],
            'property_id' => ['sometimes', 'integer'],
        ]);

        $reports = PropertyReport::query()
            ->when(
                isset($validated['status']),
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                isset($validated['property_id']),
                fn (Builder $query) => $query->where('property_id', $validated['property_id']),
            )
            ->with([
                'property:id,code,title,slug,status',
                'reporter:id,full_name,role',
                'createdByAdmin:id,full_name',
                'resolvedByAdmin:id,full_name',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return PropertyReportResource::collection($reports)
            ->additional(['success' => true])
            ->response();
    }

    /**
     * Create an administrative flag without inventing a user reporter.
     */
    public function adminStore(StoreAdminPropertyReportRequest $request): JsonResponse
    {
        $report = PropertyReport::query()->create([
            'property_id' => $request->validated('property_id'),
            'reporter_id' => null,
            'created_by_admin_id' => $request->user()->id,
            'reason' => $request->validated('reason'),
            'description' => $request->validated('description'),
            'status' => 'open',
        ]);

        $report->load([
            'property:id,code,title,slug,status',
            'reporter:id,full_name,role',
            'createdByAdmin:id,full_name',
            'resolvedByAdmin:id,full_name',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Administrative property flag created successfully.',
            'data' => [
                'report' => new PropertyReportResource($report),
            ],
        ], 201);
    }

    /**
     * Change report status and maintain resolution audit fields.
     */
    public function updateStatus(UpdatePropertyReportStatusRequest $request, int $report): JsonResponse
    {
        $validated = $request->validated();

        $record = DB::transaction(function () use ($request, $report, $validated): PropertyReport {
            $record = PropertyReport::query()->lockForUpdate()->findOrFail($report);

            $changes = [
                'status' => $validated['status'],
            ];

            if (array_key_exists('admin_note', $validated)) {
                $changes['admin_note'] = $validated['admin_note'];
            }

            if (in_array($validated['status'], ['resolved', 'dismissed'], true)) {
                if ($record->status !== $validated['status'] || $record->resolved_at === null) {
                    $changes['resolved_by_admin_id'] = $request->user()->id;
                    $changes['resolved_at'] = now();
                }
            } else {
                $changes['resolved_by_admin_id'] = null;
                $changes['resolved_at'] = null;
            }

            $record->forceFill($changes)->save();

            return $record->load([
                'property:id,code,title,slug,status',
                'reporter:id,full_name,role',
                'createdByAdmin:id,full_name',
                'resolvedByAdmin:id,full_name',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Property report status updated successfully.',
            'data' => [
                'report' => new PropertyReportResource($record),
            ],
        ]);
    }
}
