<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RentalResource;
use App\Models\Booking;
use App\Models\Rental;
use App\Services\NotificationDispatcher;
use App\Services\RentalLifecycleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RentalController extends Controller
{
    public function tenantIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending_confirmation', 'confirmed', 'active', 'completed', 'declined', 'cancelled'])],
        ]);

        $rentals = Rental::query()
            ->where('tenant_id', $request->user()->id)
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->with(['booking.room', 'property.owner', 'tenant', 'handovers.submittedBy', 'handovers.confirmedBy', 'handovers.attachments.uploadedBy', 'cancellationRequests.requestedBy', 'cancellationRequests.respondedBy', 'renewalRequests.requestedBy', 'renewalRequests.respondedBy'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return RentalResource::collection($rentals)
            ->additional(['success' => true])
            ->response();
    }

    public function tenantShow(Request $request, int $rental): JsonResponse
    {
        $record = Rental::query()
            ->where('tenant_id', $request->user()->id)
            ->with(['booking.room', 'property.owner', 'tenant', 'handovers.submittedBy', 'handovers.confirmedBy', 'handovers.attachments.uploadedBy', 'cancellationRequests.requestedBy', 'cancellationRequests.respondedBy', 'renewalRequests.requestedBy', 'renewalRequests.respondedBy'])
            ->findOrFail($rental);

        return response()->json([
            'success' => true,
            'data' => ['rental' => new RentalResource($record)],
        ]);
    }

    public function confirm(Request $request, int $rental): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $rental): Rental {
            $record = Rental::query()
                ->where('tenant_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($rental);

            if ($record->status !== 'pending_confirmation') {
                throw new ConflictHttpException('Only a pending rental proposal can be confirmed.');
            }

            $record->forceFill([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ])->save();

            return $record->load(['property.owner', 'booking.room', 'tenant']);
        });

        if ($record->property?->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $record->property->owner,
                'rental_confirmed',
                'تم تأكيد اتفاق الإيجار',
                'وافق المستأجر على مقترح الإيجار للعقار «'.$record->property->title.'».',
                ['rental_id' => (string) $record->id, 'booking_id' => (string) $record->booking_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Rental proposal confirmed successfully.',
            'data' => ['rental' => new RentalResource($record)],
        ]);
    }

    public function decline(Request $request, int $rental): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $rental): Rental {
            $record = Rental::query()
                ->where('tenant_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($rental);

            if ($record->status !== 'pending_confirmation') {
                throw new ConflictHttpException('Only a pending rental proposal can be declined.');
            }

            $record->forceFill([
                'status' => 'declined',
                'declined_at' => now(),
            ])->save();

            return $record->load(['property.owner', 'booking.room', 'tenant']);
        });

        if ($record->property?->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $record->property->owner,
                'rental_declined',
                'تم رفض مقترح الإيجار',
                'رفض المستأجر مقترح الإيجار للعقار «'.$record->property->title.'».',
                ['rental_id' => (string) $record->id, 'booking_id' => (string) $record->booking_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Rental proposal declined successfully.',
            'data' => ['rental' => new RentalResource($record)],
        ]);
    }

    public function ownerIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending_confirmation', 'confirmed', 'active', 'completed', 'declined', 'cancelled'])],
            'property_id' => ['sometimes', 'integer'],
        ]);

        $rentals = Rental::query()
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->with(['booking.room', 'property.owner', 'tenant', 'handovers.submittedBy', 'handovers.confirmedBy', 'handovers.attachments.uploadedBy', 'cancellationRequests.requestedBy', 'cancellationRequests.respondedBy', 'renewalRequests.requestedBy', 'renewalRequests.respondedBy'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return RentalResource::collection($rentals)
            ->additional(['success' => true])
            ->response();
    }

    public function proposeForOwner(Request $request, int $booking, RentalLifecycleService $lifecycle): JsonResponse
    {
        $validated = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $record = DB::transaction(function () use ($request, $booking, $validated, $lifecycle): Rental {
            $bookingRecord = Booking::query()
                ->whereKey($booking)
                ->whereHas('property', fn (Builder $query) => $query
                    ->where('user_id', $request->user()->id)
                    ->whereNull('company_id'))
                ->lockForUpdate()
                ->firstOrFail();

            return $lifecycle->propose($bookingRecord, $request->user(), $validated);
        });

        $record->load(['booking.room', 'property.owner', 'tenant']);

        if ($record->tenant !== null) {
            app(NotificationDispatcher::class)->send(
                $record->tenant,
                'rental_proposed',
                'مقترح إيجار جديد',
                'أرسل مالك العقار «'.$record->property->title.'» مقترحًا لبدء الإيجار. راجع التفاصيل وأكد أو ارفض.',
                ['rental_id' => (string) $record->id, 'booking_id' => (string) $record->booking_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Rental proposal created successfully.',
            'data' => ['rental' => new RentalResource($record)],
        ], 201);
    }

    public function cancelPendingForOwner(Request $request, int $rental): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $rental): Rental {
            $record = Rental::query()
                ->whereHas('property', fn (Builder $query) => $query
                    ->where('user_id', $request->user()->id)
                    ->whereNull('company_id'))
                ->lockForUpdate()
                ->findOrFail($rental);

            if ($record->status !== 'pending_confirmation') {
                throw new ConflictHttpException('Only a pending rental proposal can be cancelled by its owner.');
            }

            $record->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            return $record->load(['booking.room', 'property.owner', 'tenant']);
        });

        if ($record->tenant !== null) {
            app(NotificationDispatcher::class)->send(
                $record->tenant,
                'rental_cancelled',
                'تم إلغاء مقترح الإيجار',
                'ألغى مالك العقار مقترح الإيجار للعقار «'.$record->property->title.'».',
                ['rental_id' => (string) $record->id, 'booking_id' => (string) $record->booking_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Rental proposal cancelled successfully.',
            'data' => ['rental' => new RentalResource($record)],
        ]);
    }
}
