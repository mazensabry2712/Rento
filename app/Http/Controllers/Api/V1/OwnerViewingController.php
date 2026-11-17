<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ViewingAppointmentResource;
use App\Http\Resources\Api\V1\ViewingSlotResource;
use App\Models\Company;
use App\Models\Property;
use App\Models\ViewingAppointment;
use App\Models\ViewingAppointmentReschedule;
use App\Models\ViewingSlot;
use App\Services\NotificationDispatcher;
use App\Services\ViewingAppointmentService;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class OwnerViewingController extends Controller
{
    public function __construct(
        private readonly ViewingAppointmentService $service,
        private readonly NotificationDispatcher $notifications,
        private readonly PermissionTeamContext $teamContext,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function slotsIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'property_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'string', Rule::in(['open', 'closed'])],
        ]);

        $slots = ViewingSlot::query()
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->withCount([
                'appointments as active_appointments_count' => fn (Builder $query) => $query->whereIn('status', ['pending', 'confirmed']),
                'rescheduleRequests as pending_reschedules_count' => fn (Builder $query) => $query->where('status', 'pending'),
            ])
            ->orderBy('starts_at')
            ->paginate(30)
            ->withQueryString();

        return ViewingSlotResource::collection($slots)->additional(['success' => true])->response();
    }

    public function slotsStore(Request $request, int $property): JsonResponse
    {
        $validated = $this->validateSlot($request, false);
        $record = $this->service->createSlot(
            Property::query()->where('user_id', $request->user()->id)->whereNull('company_id')->findOrFail($property),
            $request->user(),
            $validated,
        );

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot created successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ], 201);
    }

    public function slotsUpdate(Request $request, int $slot): JsonResponse
    {
        $validated = $this->validateSlot($request, true);
        $record = ViewingSlot::query()
            ->whereKey($slot)
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->firstOrFail();

        $record = $this->service->updateSlot($record, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot updated successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ]);
    }

    public function slotsClose(Request $request, int $slot): JsonResponse
    {
        $record = ViewingSlot::query()
            ->whereKey($slot)
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->firstOrFail();

        $record = $this->service->updateSlot($record, ['status' => 'closed']);

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot closed successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ]);
    }

    public function appointmentsIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])],
            'property_id' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $appointments = ViewingAppointment::query()
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '>=', $validated['from'])))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '<=', $validated['to'])))
            ->with(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot'])
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return ViewingAppointmentResource::collection($appointments)->additional(['success' => true])->response();
    }

    public function approve(Request $request, int $appointment): JsonResponse
    {
        return $this->decideIndividual($request, $appointment, true);
    }

    public function reject(Request $request, int $appointment): JsonResponse
    {
        return $this->decideIndividual($request, $appointment, false);
    }

    public function cancelAppointment(Request $request, int $appointment): JsonResponse
    {
        $record = $this->ownedAppointment($request, $appointment);
        $record = $this->service->cancelByManager($record, $request->user());
        $this->notifyRequester($record, 'viewing_appointment_cancelled', 'إلغاء موعد المعاينة', 'ألغى مدير العقار موعد المعاينة.');
        return $this->appointmentResponse($record, 'Viewing appointment cancelled successfully.');
    }

    public function complete(Request $request, int $appointment): JsonResponse
    {
        $record = $this->ownedAppointment($request, $appointment);
        $record = $this->service->complete($record, $request->user());
        return $this->appointmentResponse($record, 'Viewing appointment marked as completed.');
    }

    public function approveReschedule(Request $request, int $appointment, int $reschedule): JsonResponse
    {
        return $this->resolveIndividualReschedule($request, $appointment, $reschedule, true);
    }

    public function rejectReschedule(Request $request, int $appointment, int $reschedule): JsonResponse
    {
        return $this->resolveIndividualReschedule($request, $appointment, $reschedule, false);
    }

    public function companySlotsIndex(Request $request, Company $company): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.bookings.view');

        $validated = $request->validate([
            'property_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'string', Rule::in(['open', 'closed'])],
        ]);

        $slots = ViewingSlot::query()
            ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->withCount([
                'appointments as active_appointments_count' => fn (Builder $query) => $query->whereIn('status', ['pending', 'confirmed']),
                'rescheduleRequests as pending_reschedules_count' => fn (Builder $query) => $query->where('status', 'pending'),
            ])
            ->orderBy('starts_at')
            ->paginate(30)
            ->withQueryString();

        return ViewingSlotResource::collection($slots)
            ->additional(['success' => true, 'company' => ['id' => $company->id, 'slug' => $company->slug]])
            ->response();
    }

    public function companySlotsStore(Request $request, Company $company, int $property): JsonResponse
    {
        $validated = $this->validateSlot($request, false);
        $record = DB::transaction(function () use ($request, $company, $property, $validated): ViewingSlot {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $propertyRecord = Property::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($property);
            return $this->service->createSlot($propertyRecord, $request->user(), $validated);
        });

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot created successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ], 201);
    }

    public function companySlotsUpdate(Request $request, Company $company, int $slot): JsonResponse
    {
        $validated = $this->validateSlot($request, true);
        $record = DB::transaction(function () use ($request, $company, $slot, $validated): ViewingSlot {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $slotRecord = ViewingSlot::query()
                ->whereKey($slot)
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->firstOrFail();
            return $this->service->updateSlot($slotRecord, $validated);
        });

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot updated successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ]);
    }

    public function companySlotsClose(Request $request, Company $company, int $slot): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $company, $slot): ViewingSlot {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $slotRecord = ViewingSlot::query()
                ->whereKey($slot)
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->firstOrFail();
            return $this->service->updateSlot($slotRecord, ['status' => 'closed']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Viewing slot closed successfully.',
            'data' => ['slot' => new ViewingSlotResource($record)],
        ]);
    }

    public function companyAppointmentsIndex(Request $request, Company $company): JsonResponse
    {
        $this->ensurePermission($request->user(), 'company.bookings.view');

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])],
            'property_id' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $appointments = ViewingAppointment::query()
            ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '>=', $validated['from'])))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '<=', $validated['to'])))
            ->with(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot'])
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return ViewingAppointmentResource::collection($appointments)
            ->additional(['success' => true, 'company' => ['id' => $company->id, 'slug' => $company->slug]])
            ->response();
    }

    public function companyApprove(Request $request, Company $company, int $appointment): JsonResponse
    {
        return $this->decideCompany($request, $company, $appointment, true);
    }

    public function companyReject(Request $request, Company $company, int $appointment): JsonResponse
    {
        return $this->decideCompany($request, $company, $appointment, false);
    }

    public function companyCancelAppointment(Request $request, Company $company, int $appointment): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $company, $appointment): ViewingAppointment {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $record = ViewingAppointment::query()
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->lockForUpdate()
                ->findOrFail($appointment);
            return $this->service->cancelByManager($record, $request->user());
        });

        $this->notifyRequester($record, 'viewing_appointment_cancelled', 'إلغاء موعد المعاينة', 'ألغت إدارة العقار موعد المعاينة.');
        return $this->appointmentResponse($record, 'Viewing appointment cancelled successfully.');
    }

    public function companyComplete(Request $request, Company $company, int $appointment): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $company, $appointment): ViewingAppointment {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $record = ViewingAppointment::query()
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->lockForUpdate()
                ->findOrFail($appointment);
            return $this->service->complete($record, $request->user());
        });

        return $this->appointmentResponse($record, 'Viewing appointment marked as completed.');
    }

    public function companyApproveReschedule(Request $request, Company $company, int $appointment, int $reschedule): JsonResponse
    {
        return $this->resolveCompanyReschedule($request, $company, $appointment, $reschedule, true);
    }

    public function companyRejectReschedule(Request $request, Company $company, int $appointment, int $reschedule): JsonResponse
    {
        return $this->resolveCompanyReschedule($request, $company, $appointment, $reschedule, false);
    }

    private function decideIndividual(Request $request, int $appointment, bool $approve): JsonResponse
    {
        $record = $this->ownedAppointment($request, $appointment);
        $record = $this->service->decideAppointment($record, $request->user(), $approve);
        $this->notifyRequester(
            $record,
            $approve ? 'viewing_appointment_confirmed' : 'viewing_appointment_rejected',
            $approve ? 'تأكيد موعد المعاينة' : 'رفض موعد المعاينة',
            $approve ? 'تم تأكيد موعد معاينة العقار.' : 'تم رفض طلب معاينة العقار.',
        );

        return $this->appointmentResponse($record, $approve ? 'Viewing appointment confirmed.' : 'Viewing appointment rejected.');
    }

    private function decideCompany(Request $request, Company $company, int $appointment, bool $approve): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $company, $appointment, $approve): ViewingAppointment {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $record = ViewingAppointment::query()
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->lockForUpdate()
                ->findOrFail($appointment);
            return $this->service->decideAppointment($record, $request->user(), $approve);
        });

        $this->notifyRequester(
            $record,
            $approve ? 'viewing_appointment_confirmed' : 'viewing_appointment_rejected',
            $approve ? 'تأكيد موعد المعاينة' : 'رفض موعد المعاينة',
            $approve ? 'أكدت إدارة العقار موعد المعاينة.' : 'رفضت إدارة العقار طلب المعاينة.',
        );

        return $this->appointmentResponse($record, $approve ? 'Viewing appointment confirmed.' : 'Viewing appointment rejected.');
    }

    private function resolveIndividualReschedule(Request $request, int $appointment, int $reschedule, bool $approve): JsonResponse
    {
        $record = $this->ownedAppointment($request, $appointment);
        $change = ViewingAppointmentReschedule::query()
            ->where('viewing_appointment_id', $record->id)
            ->findOrFail($reschedule);
        $record = $this->service->resolveReschedule($record, $change, $request->user(), $approve);

        $this->notifyRequester(
            $record,
            $approve ? 'viewing_reschedule_approved' : 'viewing_reschedule_rejected',
            $approve ? 'قبول تغيير موعد المعاينة' : 'رفض تغيير موعد المعاينة',
            $approve ? 'تم قبول الموعد البديل للمعاينة.' : 'تم رفض طلب تغيير موعد المعاينة.',
        );

        return $this->appointmentResponse($record, $approve ? 'Viewing reschedule accepted.' : 'Viewing reschedule rejected.');
    }

    private function resolveCompanyReschedule(Request $request, Company $company, int $appointment, int $reschedule, bool $approve): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $company, $appointment, $reschedule, $approve): ViewingAppointment {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
            $this->ensurePermission($request->user(), 'company.bookings.respond');
            $record = ViewingAppointment::query()
                ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
                ->lockForUpdate()
                ->findOrFail($appointment);
            $change = ViewingAppointmentReschedule::query()
                ->where('viewing_appointment_id', $record->id)
                ->findOrFail($reschedule);
            return $this->service->resolveReschedule($record, $change, $request->user(), $approve);
        });

        $this->notifyRequester(
            $record,
            $approve ? 'viewing_reschedule_approved' : 'viewing_reschedule_rejected',
            $approve ? 'قبول تغيير موعد المعاينة' : 'رفض تغيير موعد المعاينة',
            $approve ? 'وافقت إدارة العقار على الموعد البديل.' : 'رفضت إدارة العقار طلب تغيير الموعد.',
        );

        return $this->appointmentResponse($record, $approve ? 'Viewing reschedule accepted.' : 'Viewing reschedule rejected.');
    }

    private function ownedAppointment(Request $request, int $appointment): ViewingAppointment
    {
        return ViewingAppointment::query()
            ->whereKey($appointment)
            ->whereHas('property', fn (Builder $query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id'))
            ->firstOrFail();
    }

    /**
     * @return array{starts_at?: string, ends_at?: string, status?: string}
     */
    private function validateSlot(Request $request, bool $partial): array
    {
        return $request->validate([
            'starts_at' => [$partial ? 'sometimes' : 'required', 'date'],
            'ends_at' => [$partial ? 'sometimes' : 'required', 'date', 'after:starts_at'],
            'status' => ['sometimes', 'string', Rule::in(['open', 'closed'])],
        ]);
    }

    private function appointmentResponse(ViewingAppointment $record, string $message): JsonResponse
    {
        $record->load(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot']);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => ['appointment' => new ViewingAppointmentResource($record)],
        ]);
    }

    private function notifyRequester(
        ViewingAppointment $record,
        string $type,
        string $title,
        string $body,
    ): void {
        $record->loadMissing(['property', 'requester']);

        if ($record->requester !== null) {
            $this->notifications->send(
                $record->requester,
                $type,
                $title,
                $body.' «'.$record->property?->title.'».',
                ['viewing_appointment_id' => (string) $record->id, 'property_id' => (string) $record->property_id],
            );
        }
    }

    private function hasPermission($user, string $permission): bool
    {
        return $this->teamContext->isPlatformSuperAdmin($user) || $user->can($permission);
    }

    private function ensurePermission($user, string $permission): void
    {
        abort_unless($this->hasPermission($user, $permission), Response::HTTP_FORBIDDEN);
    }
}
