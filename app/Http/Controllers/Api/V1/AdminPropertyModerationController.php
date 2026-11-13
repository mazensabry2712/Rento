<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectPropertyRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminPropertyModerationController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->listing(Property::query()
            ->where('status', 'pending')
            ->whereNotNull('submitted_at')
            ->whereNull('reviewed_at'));
    }

    public function all(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'cancelled', 'all'])],
            'search' => ['sometimes', 'string', 'max:255'],
            'property_type' => ['sometimes', Rule::in(['student', 'tenant'])],
            'housing_type' => ['sometimes', Rule::in(['boys', 'girls'])],
            'availability_status' => ['sometimes', Rule::in(['available', 'rented'])],
        ]);

        $query = Property::query()
            ->when(($validated['status'] ?? 'all') !== 'all', fn (Builder $builder) => $builder->where('status', $validated['status']))
            ->when(isset($validated['property_type']), fn (Builder $builder) => $builder->where('property_type', $validated['property_type']))
            ->when(isset($validated['housing_type']), fn (Builder $builder) => $builder->where('housing_type', $validated['housing_type']))
            ->when(isset($validated['availability_status']), fn (Builder $builder) => $builder->where('availability_status', $validated['availability_status']))
            ->when(isset($validated['search']), function (Builder $builder) use ($validated): void {
                $term = '%'.$validated['search'].'%';
                $builder->where(function (Builder $search) use ($term): void {
                    $search->where('title', 'like', $term)
                        ->orWhere('district', 'like', $term)
                        ->orWhere('code', $validated['search'])
                        ->orWhereHas('owner', fn (Builder $owner) => $owner->where('full_name', 'like', $term)->orWhere('phone', 'like', $term));
                });
            });

        return $this->listing($query);
    }

    private function listing(Builder $query): JsonResponse
    {
        $properties = $query
            ->with(['owner', 'photos', 'amenities'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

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
            'data' => ['property' => new PropertyResource($property)],
        ]);
    }

    public function approve(Request $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->status !== 'pending' || $property->submitted_at === null) {
            return response()->json(['success' => false, 'message' => 'Only pending properties can be approved.'], Response::HTTP_CONFLICT);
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
                'تمت الموافقة على عقارك',
                'تمت الموافقة على عقارك «'.$property->title.'» وأصبح متاحًا للمستخدمين.',
                ['property_id' => (string) $property->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Property approved successfully.',
            'data' => ['property' => new PropertyResource($property->load(['owner', 'photos', 'amenities']))],
        ]);
    }

    public function cancel(RejectPropertyRequest $request, int $property): JsonResponse
    {
        $property = Property::query()->findOrFail($property);

        if ($property->status !== 'pending' || $property->submitted_at === null) {
            return response()->json(['success' => false, 'message' => 'Only pending properties can be cancelled.'], Response::HTTP_CONFLICT);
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
                'تحديث بخصوص مراجعة عقارك',
                'لم تتم الموافقة على عقارك «'.$property->title.'». السبب: '.$property->cancellation_reason,
                ['property_id' => (string) $property->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Property cancelled successfully.',
            'data' => ['property' => new PropertyResource($property->load(['owner', 'photos', 'amenities']))],
        ]);
    }

    public function updateAvailability(Request $request, int $property): JsonResponse
    {
        $validated = $request->validate([
            'availability_status' => ['required', Rule::in(['available', 'rented'])],
        ]);

        $record = Property::query()->findOrFail($property);

        if ($record->status !== 'approved' || ! $record->is_approved) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن تغيير توافر عقار غير معتمد.',
            ], Response::HTTP_CONFLICT);
        }

        $record->update(['availability_status' => $validated['availability_status']]);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة توافر العقار.',
            'data' => ['property' => new PropertyResource($record->load(['owner', 'photos', 'amenities']))],
        ]);
    }
}
