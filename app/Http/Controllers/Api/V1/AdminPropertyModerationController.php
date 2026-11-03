<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectPropertyRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminPropertyModerationController extends Controller
{
    public function index(): JsonResponse
    {
        $properties = Property::query()
            ->with(['owner', 'photos', 'amenities'])
            ->where('is_approved', false)
            ->whereNotNull('submitted_at')
            ->whereNull('reviewed_at')
            ->latest('submitted_at')
            ->paginate(20);

        return PropertyResource::collection($properties)
            ->additional(['success' => true])
            ->response();
    }

    public function show(int $property): JsonResponse
    {
        $property = Property::query()
            ->with(['owner', 'photos', 'amenities'])
            ->findOrFail($property);

        return response()->json([
            'success' => true,
            'data' => [
                'property' => new PropertyResource($property),
            ],
        ]);
    }

    public function approve(Request $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->submitted_at === null || $property->reviewed_at !== null || $property->is_approved) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending properties can be approved.',
            ], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'is_approved' => true,
            'rejection_reason' => null,
            'reviewed_by_admin_id' => $request->user()->id,
            'reviewed_at' => now(),
            'availability_status' => 'available',
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Property approved successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['owner', 'photos', 'amenities'])),
            ],
        ]);
    }

    public function reject(RejectPropertyRequest $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->submitted_at === null || $property->reviewed_at !== null || $property->is_approved) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending properties can be rejected.',
            ], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'is_approved' => false,
            'rejection_reason' => $request->validated('reason'),
            'reviewed_by_admin_id' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Property rejected successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['owner', 'photos', 'amenities'])),
            ],
        ]);
    }
}
