<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectPropertyRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use App\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminPropertyModerationController extends Controller
{
    public function index(): JsonResponse
    {
        $properties = Property::query()
            ->with(['owner', 'photos', 'amenities'])
            ->where('status', 'pending')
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

        if ($property->status !== 'pending' || $property->submitted_at === null) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending properties can be approved.',
            ], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'status' => 'approved',
            'is_approved' => true,
            'cancellation_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_user_id' => null,
            'reviewed_by_admin_id' => $request->user()->id,
            'reviewed_at' => now(),
            'availability_status' => 'available',
        ])->save();

        $property->loadMissing('owner');

        if ($property->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $property->owner,
                'property_approved',
                'Property approved',
                'Your property '.$property->title.' was approved and is now available.',
                ['property_id' => (string) $property->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Property approved successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['owner', 'photos', 'amenities'])),
            ],
        ]);
    }

    public function cancel(RejectPropertyRequest $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->status !== 'pending' || $property->submitted_at === null) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending properties can be cancelled.',
            ], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'status' => 'cancelled',
            'is_approved' => false,
            'cancellation_reason' => $request->validated('reason'),
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $request->user()->id,
            'reviewed_by_admin_id' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        $property->loadMissing('owner');

        if ($property->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $property->owner,
                'property_rejected',
                'Property review update',
                'Your property '.$property->title.' was rejected. Reason: '.$property->cancellation_reason,
                ['property_id' => (string) $property->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Property cancelled successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['owner', 'photos', 'amenities'])),
            ],
        ]);
    }
}
