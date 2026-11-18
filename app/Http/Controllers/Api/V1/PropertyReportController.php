<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdminPropertyReportRequest;
use App\Http\Requests\Api\V1\StorePropertyReportRequest;
use App\Http\Requests\Api\V1\UpdatePropertyReportStatusRequest;
use App\Http\Resources\Api\V1\PropertyReportResource;
use App\Models\Property;
use App\Models\PropertyReport;
use App\Support\LookupCatalog;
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
        $governorates = app(LookupCatalog::class)->governorateValues();

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'under_review', 'resolved', 'dismissed', 'all'])],
            'property_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:255'],
            'governorate' => ['sometimes', 'string', Rule::in($governorates)],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $reports = PropertyReport::query()
            ->when(
                isset($validated['status']) && $validated['status'] !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                isset($validated['property_id']),
                fn (Builder $query) => $query->where('property_id', $validated['property_id']),
            )
            ->when(isset($validated['governorate']), fn (Builder $query) => $query->whereHas(
                'property',
                fn (Builder $property) => $property->where('governorate', $validated['governorate']),
            ))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $query->where(function (Builder $matches) use ($term, $searchTerm): void {
                    if (ctype_digit($searchTerm)) {
                        $id = (int) $searchTerm;

                        $matches
                            ->whereKey($id)
                            ->orWhere('property_id', $id)
                            ->orWhereHas('property', fn (Builder $property) => $property->whereKey($id));
                    }

                    $matches
                        ->orWhere('reason', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhere('admin_note', 'like', $term)
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('code', 'like', $term)
                            ->orWhere('title', 'like', $term)
                            ->orWhere('district', 'like', $term)
                            ->orWhere('city', 'like', $term))
                        ->orWhereHas('property.owner', fn (Builder $owner) => $owner
                            ->where('full_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('email', 'like', $term))
                        ->orWhereHas('reporter', fn (Builder $reporter) => $reporter
                            ->where('full_name', 'like', $term)
                            ->orWhere('email', 'like', $term)
                            ->orWhere('phone', 'like', $term))
                        ->orWhereHas('createdByAdmin', fn (Builder $admin) => $admin
                            ->where('full_name', 'like', $term));
                });
            })
            ->with([
                'property:id,user_id,code,title,slug,status,governorate,city,district,monthly_price',
                'property.owner:id,full_name,phone',
                'reporter:id,full_name,role,email,phone,governorate',
                'createdByAdmin:id,full_name',
                'resolvedByAdmin:id,full_name',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $summaryRecord = PropertyReport::query()->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open,
            SUM(CASE WHEN status = 'under_review' THEN 1 ELSE 0 END) AS under_review,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved,
            SUM(CASE WHEN status = 'dismissed' THEN 1 ELSE 0 END) AS dismissed
            SQL)->first();

        $summary = collect(['total', 'open', 'under_review', 'resolved', 'dismissed'])
            ->mapWithKeys(fn (string $key): array => [$key => (int) ($summaryRecord?->{$key} ?? 0)])
            ->all();

        return PropertyReportResource::collection($reports)
            ->additional([
                'success' => true,
                'summary' => $summary,
            ])
            ->response();
    }

    /**
     * Return one report with the complete administrative review context.
     */
    public function show(int $report): JsonResponse
    {
        $record = PropertyReport::query()
            ->with([
                'property:id,user_id,code,title,slug,status,governorate,city,district,monthly_price',
                'property.owner:id,full_name,phone',
                'reporter:id,full_name,role,email,phone,governorate',
                'createdByAdmin:id,full_name',
                'resolvedByAdmin:id,full_name',
            ])
            ->findOrFail($report);

        return response()->json([
            'success' => true,
            'data' => [
                'report' => new PropertyReportResource($record),
            ],
        ]);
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
            'property:id,user_id,code,title,slug,status,governorate,city,district,monthly_price',
            'property.owner:id,full_name,phone',
            'reporter:id,full_name,role,email,phone,governorate',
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
                'property:id,user_id,code,title,slug,status,governorate,city,district,monthly_price',
                'property.owner:id,full_name,phone',
                'reporter:id,full_name,role,email,phone,governorate',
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
