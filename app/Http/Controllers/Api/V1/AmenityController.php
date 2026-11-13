<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Api\\V1\\SaveAmenityRequest;
use App\\Http\\Resources\\Api\\V1\\AmenityResource;
use App\\Models\\Amenity;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rule;
use Symfony\\Component\\HttpFoundation\\Response;

class AmenityController extends Controller
{
    public function index(): JsonResponse
    {
        return AmenityResource::collection(
            Amenity::query()->where('is_active', true)->orderBy('name_ar')->get(),
        )->additional(['success' => true])->response();
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'all'])],
            'usage' => ['sometimes', Rule::in(['used', 'unused', 'all'])],
        ]);

        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $amenities = Amenity::query()
            ->withCount([
                'properties' => fn (Builder $properties) => $properties->withTrashed(),
            ])
            ->when(
                isset($validated['status']) && $validated['status'] !== 'all',
                fn (Builder $query) => $query->where('is_active', $validated['status'] === 'active'),
            )
            ->when(
                isset($validated['usage']) && $validated['usage'] !== 'all',
                fn (Builder $query) => $validated['usage'] === 'used'
                    ? $query->whereHas('properties', fn (Builder $properties) => $properties->withTrashed())
                    : $query->whereDoesntHave('properties', fn (Builder $properties) => $properties->withTrashed()),
            )
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $query->where(function (Builder $matches) use ($term, $searchTerm): void {
                    if (ctype_digit($searchTerm)) {
                        $matches->whereKey((int) $searchTerm)
                            ->orWhere('name_ar', 'like', $term);
                    } else {
                        $matches->where('name_ar', 'like', $term);
                    }

                    $matches->orWhere('name_en', 'like', $term)
                        ->orWhere('icon', 'like', $term);
                });
            })
            ->orderBy('name_ar')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $summaryRecord = Amenity::query()->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive
            SQL)->first();

        return AmenityResource::collection($amenities)
            ->additional([
                'success' => true,
                'summary' => [
                    'total' => (int) ($summaryRecord?->total ?? 0),
                    'active' => (int) ($summaryRecord?->active ?? 0),
                    'inactive' => (int) ($summaryRecord?->inactive ?? 0),
                    'used' => Amenity::query()
                        ->whereHas('properties', fn (Builder $properties) => $properties->withTrashed())
                        ->count(),
                ],
            ])
            ->response();
    }

    public function store(SaveAmenityRequest $request): JsonResponse
    {
        $amenity = Amenity::query()->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Amenity created successfully.',
            'data' => [
                'amenity' => new AmenityResource($amenity),
            ],
        ], 201);
    }

    public function update(SaveAmenityRequest $request, Amenity $amenity): JsonResponse
    {
        $amenity->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Amenity updated successfully.',
            'data' => [
                'amenity' => new AmenityResource($amenity),
            ],
        ]);
    }

    public function destroy(Amenity $amenity): JsonResponse
    {
        DB::transaction(function () use ($amenity): void {
            $record = Amenity::query()->lockForUpdate()->findOrFail($amenity->id);

            $isUsed = DB::table('amenity_property')
                ->where('amenity_id', $record->id)
                ->exists();

            if ($isUsed) {
                abort(Response::HTTP_CONFLICT, 'لا يمكن حذف مرفق مرتبط بعقار. عطّل المرفق بدلًا من حذفه.');
            }

            $record->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Amenity deleted successfully.',
        ]);
    }
}
