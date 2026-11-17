<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ViewingAppointmentResource;
use App\Http\Resources\Api\V1\ViewingSlotResource;
use App\Models\Property;
use App\Models\ViewingAppointment;
use App\Models\ViewingAppointmentReschedule;
use App\Models\ViewingSlot;
use App\Services\NotificationDispatcher;
use App\Services\ViewingAppointmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ViewingController extends Controller
{
    public function __construct(
        private readonly ViewingAppointmentService $service,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Public list of future, unreserved viewing slots for an approved listing.
     */
    public function publicSlots(Request $request, int $property): JsonResponse
    {
        $record = Property::query()
            ->visibleTo($request->user('sanctum'))
            ->activeCompany()
            ->where('status', 'approved')
            ->where('is_approved', true)
            ->where('is_hidden', false)
            ->where('availability_status', 'available')
            ->findOrFail($property);

        $slots = ViewingSlot::query()
            ->where('property_id', $record->id)
            ->where('status', 'open')
            ->where('starts_at', '>', now())
            ->whereDoesntHave('appointments', fn (Builder $query) => $query->whereIn('status', ['pending', 'confirmed']))
            ->whereDoesntHave('rescheduleRequests', fn (Builder $query) => $query->where('status', 'pending'))
            ->orderBy('starts_at')
            ->paginate(30);

        return ViewingSlotResource::collection($slots)
            ->additional(['success' => true, 'property_id' => $record->id])
            ->response();
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])],
        ]);

        $appointments = ViewingAppointment::query()
            ->where('requester_id', $request->user()->id)
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->with(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return ViewingAppointmentResource::collection($appointments)
            ->additional(['success' => true])
            ->response();
    }

    public function store(Request $request, int $slot): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $record = $this->service->requestAppointment(
            ViewingSlot::query()->findOrFail($slot),
            $request->user(),
            $validated['notes'] ?? null,
        );

        $record->load(['property.owner', 'slot', 'requester', 'rescheduleRequests.requestedSlot']);
        if ($record->property?->owner !== null) {
            $this->notifications->send(
                $record->property->owner,
                'viewing_appointment_requested',
                'طلب معاينة جديد',
                'يوجد طلب معاينة جديد للعقار «'.$record->property->title.'».',
                ['viewing_appointment_id' => (string) $record->id, 'property_id' => (string) $record->property_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Viewing appointment request created successfully.',
            'data' => ['appointment' => new ViewingAppointmentResource($record)],
        ], 201);
    }

    public function show(Request $request, int $appointment): JsonResponse
    {
        $record = ViewingAppointment::query()
            ->where('requester_id', $request->user()->id)
            ->with(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot'])
            ->findOrFail($appointment);

        return response()->json([
            'success' => true,
            'data' => ['appointment' => new ViewingAppointmentResource($record)],
        ]);
    }

    public function cancel(Request $request, int $appointment): JsonResponse
    {
        $record = ViewingAppointment::query()
            ->where('requester_id', $request->user()->id)
            ->findOrFail($appointment);

        $record = $this->service->cancelByRequester($record, $request->user());
        $record->load(['property.owner', 'slot', 'requester', 'rescheduleRequests.requestedSlot']);

        if ($record->property?->owner !== null) {
            $this->notifications->send(
                $record->property->owner,
                'viewing_appointment_cancelled',
                'إلغاء موعد معاينة',
                'قام مقدم الطلب بإلغاء موعد معاينة العقار «'.$record->property->title.'».',
                ['viewing_appointment_id' => (string) $record->id, 'property_id' => (string) $record->property_id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Viewing appointment cancelled successfully.',
            'data' => ['appointment' => new ViewingAppointmentResource($record)],
        ]);
    }

    public function reschedule(Request $request, int $appointment): JsonResponse
    {
        $validated = $request->validate([
            'target_slot_id' => ['required', 'integer', 'exists:viewing_slots,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $record = ViewingAppointment::query()
            ->where('requester_id', $request->user()->id)
            ->findOrFail($appointment);

        $change = $this->service->requestReschedule(
            $record,
            $request->user(),
            ViewingSlot::query()->findOrFail($validated['target_slot_id']),
            $validated['notes'] ?? null,
        );

        $record->load(['property.owner', 'slot', 'requester', 'rescheduleRequests.requestedSlot']);
        if ($record->property?->owner !== null) {
            $this->notifications->send(
                $record->property->owner,
                'viewing_reschedule_requested',
                'طلب تغيير موعد معاينة',
                'طلب مقدم المعاينة تغيير موعد العقار «'.$record->property->title.'».',
                [
                    'viewing_appointment_id' => (string) $record->id,
                    'viewing_reschedule_id' => (string) $change->id,
                    'property_id' => (string) $record->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Viewing reschedule request submitted successfully.',
            'data' => [
                'appointment' => new ViewingAppointmentResource($record),
                'reschedule' => [
                    'id' => $change->id,
                    'status' => $change->status,
                    'requested_slot_id' => $change->requested_slot_id,
                ],
            ],
        ], 201);
    }

    public function cancelReschedule(Request $request, int $appointment, int $reschedule): JsonResponse
    {
        $record = ViewingAppointment::query()
            ->where('requester_id', $request->user()->id)
            ->findOrFail($appointment);
        $change = ViewingAppointmentReschedule::query()
            ->where('viewing_appointment_id', $record->id)
            ->findOrFail($reschedule);

        $change = $this->service->cancelReschedule($record, $change, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Viewing reschedule request cancelled successfully.',
            'data' => [
                'id' => $change->id,
                'status' => $change->status,
            ],
        ]);
    }
}
