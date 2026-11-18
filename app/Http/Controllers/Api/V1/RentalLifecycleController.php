<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RentalCancellationRequestResource;
use App\Http\Resources\Api\V1\RentalRenewalRequestResource;
use App\Models\Company;
use App\Models\Rental;
use App\Models\RentalCancellationRequest;
use App\Models\RentalRenewalRequest;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\RentalLifecycleService;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RentalLifecycleController extends Controller
{
    public function __construct(
        private readonly RentalLifecycleService $lifecycle,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function requestCancellation(Request $request, int $rental): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $record = $this->participantRental($request, $rental);
        $actorIsOwnerSide = (int) $request->user()->id !== (int) $record->tenant_id;
        $cancellation = $this->lifecycle->requestCancellation(
            $record,
            $request->user(),
            $validated['reason'],
            $actorIsOwnerSide,
        );

        $this->notifyOtherParty(
            $record,
            $request->user()->id === $record->tenant_id ? $record->property?->owner : $record->tenant,
            'rental_cancellation_requested',
            'طلب إنهاء اتفاق الإيجار',
            'طلب الطرف الآخر إنهاء اتفاق الإيجار للعقار «'.$record->property?->title.'». راجع الطلب وسجّل موافقتك أو رفضك.',
            ['rental_id' => (string) $record->id, 'cancellation_request_id' => (string) $cancellation->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Cancellation request submitted and awaiting the other rental party.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($cancellation)],
        ], 201);
    }

    public function acceptCancellation(Request $request, int $rental, int $cancellationRequest): JsonResponse
    {
        return $this->respondToCancellation($request, $rental, $cancellationRequest, true);
    }

    public function declineCancellation(Request $request, int $rental, int $cancellationRequest): JsonResponse
    {
        return $this->respondToCancellation($request, $rental, $cancellationRequest, false);
    }

    public function withdrawCancellation(Request $request, int $rental, int $cancellationRequest): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $cancellation = $record->cancellationRequests()->findOrFail($cancellationRequest);
        $result = $this->lifecycle->withdrawCancellation($record, $cancellation, $request->user());

        $this->notifyOtherParty(
            $record,
            $request->user()->id === $record->tenant_id ? $record->property?->owner : $record->tenant,
            'rental_cancellation_withdrawn',
            'تم سحب طلب إنهاء الإيجار',
            'تم سحب طلب إنهاء اتفاق الإيجار للعقار «'.$record->property?->title.'».',
            ['rental_id' => (string) $record->id, 'cancellation_request_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Cancellation request withdrawn.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($result)],
        ]);
    }

    public function requestRenewal(Request $request, int $rental): JsonResponse
    {
        $validated = $request->validate([
            'new_ends_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $record = $this->participantRental($request, $rental);
        $actorIsOwnerSide = (int) $request->user()->id !== (int) $record->tenant_id;
        $renewal = $this->lifecycle->proposeRenewal(
            $record,
            $request->user(),
            $validated['new_ends_on'],
            $validated['notes'] ?? null,
            $actorIsOwnerSide,
        );

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_renewal_requested',
            'مقترح تمديد مدة الإيجار',
            'اقترح المالك تمديد الإيجار للعقار «'.$record->property?->title.'» حتى '.$renewal->proposed_ends_on->toDateString().'. راجع المقترح ووافق أو ارفض.',
            ['rental_id' => (string) $record->id, 'renewal_request_id' => (string) $renewal->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Renewal proposal submitted and awaiting the renter.',
            'data' => ['renewal_request' => new RentalRenewalRequestResource($renewal)],
        ], 201);
    }

    public function acceptRenewal(Request $request, int $rental, int $renewalRequest): JsonResponse
    {
        return $this->respondToRenewal($request, $rental, $renewalRequest, true);
    }

    public function declineRenewal(Request $request, int $rental, int $renewalRequest): JsonResponse
    {
        return $this->respondToRenewal($request, $rental, $renewalRequest, false);
    }

    public function withdrawRenewal(Request $request, int $rental, int $renewalRequest): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $renewal = $record->renewalRequests()->findOrFail($renewalRequest);
        $result = $this->lifecycle->withdrawRenewal($record, $renewal, $request->user());

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_renewal_withdrawn',
            'تم سحب مقترح تمديد الإيجار',
            'تم سحب مقترح تمديد الإيجار للعقار «'.$record->property?->title.'».',
            ['rental_id' => (string) $record->id, 'renewal_request_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Renewal proposal withdrawn.',
            'data' => ['renewal_request' => new RentalRenewalRequestResource($result)],
        ]);
    }

    public function companyRequestCancellation(Request $request, Company $company, int $rental): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        [$record, $cancellation] = DB::transaction(function () use ($request, $company, $rental, $validated): array {
            $record = $this->companyRental($request, $company, $rental);
            $cancellation = $this->lifecycle->requestCancellation($record, $request->user(), $validated['reason'], true);

            return [$record, $cancellation];
        });

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_cancellation_requested',
            'طلب إنهاء اتفاق الإيجار',
            'طلبت إدارة العقار إنهاء اتفاق الإيجار للعقار «'.$record->property?->title.'». راجع الطلب وسجّل موافقتك أو رفضك.',
            ['rental_id' => (string) $record->id, 'cancellation_request_id' => (string) $cancellation->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Cancellation request submitted and awaiting the renter.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($cancellation)],
        ], 201);
    }

    public function companyAcceptCancellation(Request $request, Company $company, int $rental, int $cancellationRequest): JsonResponse
    {
        return $this->companyRespondToCancellation($request, $company, $rental, $cancellationRequest, true);
    }

    public function companyDeclineCancellation(Request $request, Company $company, int $rental, int $cancellationRequest): JsonResponse
    {
        return $this->companyRespondToCancellation($request, $company, $rental, $cancellationRequest, false);
    }

    public function companyWithdrawCancellation(Request $request, Company $company, int $rental, int $cancellationRequest): JsonResponse
    {
        [$record, $result] = DB::transaction(function () use ($request, $company, $rental, $cancellationRequest): array {
            $record = $this->companyRental($request, $company, $rental);
            $cancellation = $record->cancellationRequests()->findOrFail($cancellationRequest);

            return [$record, $this->lifecycle->withdrawCancellation($record, $cancellation, $request->user())];
        });

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_cancellation_withdrawn',
            'تم سحب طلب إنهاء الإيجار',
            'سحبت إدارة العقار طلب إنهاء اتفاق الإيجار للعقار «'.$record->property?->title.'».',
            ['rental_id' => (string) $record->id, 'cancellation_request_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Cancellation request withdrawn.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($result)],
        ]);
    }

    public function companyRequestRenewal(Request $request, Company $company, int $rental): JsonResponse
    {
        $validated = $request->validate([
            'new_ends_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        [$record, $renewal] = DB::transaction(function () use ($request, $company, $rental, $validated): array {
            $record = $this->companyRental($request, $company, $rental);
            $renewal = $this->lifecycle->proposeRenewal(
                $record,
                $request->user(),
                $validated['new_ends_on'],
                $validated['notes'] ?? null,
                true,
            );

            return [$record, $renewal];
        });

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_renewal_requested',
            'مقترح تمديد مدة الإيجار',
            'اقترحت إدارة العقار تمديد الإيجار للعقار «'.$record->property?->title.'» حتى '.$renewal->proposed_ends_on->toDateString().'. راجع المقترح ووافق أو ارفض.',
            ['rental_id' => (string) $record->id, 'renewal_request_id' => (string) $renewal->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Renewal proposal submitted and awaiting the renter.',
            'data' => ['renewal_request' => new RentalRenewalRequestResource($renewal)],
        ], 201);
    }

    public function companyWithdrawRenewal(Request $request, Company $company, int $rental, int $renewalRequest): JsonResponse
    {
        [$record, $result] = DB::transaction(function () use ($request, $company, $rental, $renewalRequest): array {
            $record = $this->companyRental($request, $company, $rental);
            $renewal = $record->renewalRequests()->findOrFail($renewalRequest);

            return [$record, $this->lifecycle->withdrawRenewal($record, $renewal, $request->user())];
        });

        $this->notifyOtherParty(
            $record,
            $record->tenant,
            'rental_renewal_withdrawn',
            'تم سحب مقترح تمديد الإيجار',
            'سحبت إدارة العقار مقترح تمديد الإيجار للعقار «'.$record->property?->title.'».',
            ['rental_id' => (string) $record->id, 'renewal_request_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Renewal proposal withdrawn.',
            'data' => ['renewal_request' => new RentalRenewalRequestResource($result)],
        ]);
    }

    private function respondToCancellation(Request $request, int $rental, int $cancellationRequest, bool $accept): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $cancellation = $record->cancellationRequests()->findOrFail($cancellationRequest);
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $actorIsOwnerSide = (int) $request->user()->id !== (int) $record->tenant_id;
        $result = $this->lifecycle->respondToCancellation(
            $record,
            $cancellation,
            $request->user(),
            $accept,
            $validated['notes'] ?? null,
            $actorIsOwnerSide,
        );

        $this->notifyCancellationRequester($result, $record, $accept);

        return response()->json([
            'success' => true,
            'message' => $accept
                ? 'Rental cancellation accepted. The rental was cancelled and its occupancy released.'
                : 'Rental cancellation declined. The confirmed rental remains in effect.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($result)],
        ]);
    }

    private function companyRespondToCancellation(
        Request $request,
        Company $company,
        int $rental,
        int $cancellationRequest,
        bool $accept,
    ): JsonResponse {
        [$record, $result] = DB::transaction(function () use ($request, $company, $rental, $cancellationRequest, $accept): array {
            $record = $this->companyRental($request, $company, $rental);
            $cancellation = $record->cancellationRequests()->findOrFail($cancellationRequest);
            $validated = $request->validate([
                'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ]);

            return [$record, $this->lifecycle->respondToCancellation(
                $record,
                $cancellation,
                $request->user(),
                $accept,
                $validated['notes'] ?? null,
                true,
            )];
        });

        $this->notifyCancellationRequester($result, $record, $accept);

        return response()->json([
            'success' => true,
            'message' => $accept
                ? 'Rental cancellation accepted. The rental was cancelled and its occupancy released.'
                : 'Rental cancellation declined. The confirmed rental remains in effect.',
            'data' => ['cancellation_request' => new RentalCancellationRequestResource($result)],
        ]);
    }

    private function respondToRenewal(Request $request, int $rental, int $renewalRequest, bool $accept): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $renewal = $record->renewalRequests()->findOrFail($renewalRequest);
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $actorIsOwnerSide = (int) $request->user()->id !== (int) $record->tenant_id;
        $result = $this->lifecycle->respondToRenewal(
            $record,
            $renewal,
            $request->user(),
            $accept,
            $validated['notes'] ?? null,
            $actorIsOwnerSide,
        );

        $this->notifyRenewalRequester($result, $record, $accept);

        return response()->json([
            'success' => true,
            'message' => $accept
                ? 'Rental extension accepted and the new end date is now in effect.'
                : 'Rental extension declined. The current agreed end date remains unchanged.',
            'data' => ['renewal_request' => new RentalRenewalRequestResource($result)],
        ]);
    }

    private function notifyCancellationRequester(
        RentalCancellationRequest $cancellation,
        Rental $rental,
        bool $accepted,
    ): void {
        $cancellation->loadMissing('requestedBy');
        $recipient = $cancellation->requestedBy;

        if ($recipient === null) {
            return;
        }

        $this->notifyOtherParty(
            $rental,
            $recipient,
            $accepted ? 'rental_cancellation_accepted' : 'rental_cancellation_declined',
            $accepted ? 'تمت الموافقة على إنهاء الإيجار' : 'تم رفض طلب إنهاء الإيجار',
            $accepted
                ? 'وافق الطرف الآخر على إنهاء اتفاق الإيجار للعقار «'.$rental->property?->title.'».'
                : 'رفض الطرف الآخر طلب إنهاء اتفاق الإيجار للعقار «'.$rental->property?->title.'».',
            ['rental_id' => (string) $rental->id, 'cancellation_request_id' => (string) $cancellation->id],
        );
    }

    private function notifyRenewalRequester(
        RentalRenewalRequest $renewal,
        Rental $rental,
        bool $accepted,
    ): void {
        $renewal->loadMissing('requestedBy');
        $recipient = $renewal->requestedBy;

        if ($recipient === null) {
            return;
        }

        $this->notifyOtherParty(
            $rental,
            $recipient,
            $accepted ? 'rental_renewal_accepted' : 'rental_renewal_declined',
            $accepted ? 'تمت الموافقة على تمديد الإيجار' : 'تم رفض تمديد الإيجار',
            $accepted
                ? 'وافق المستأجر على تمديد الإيجار للعقار «'.$rental->property?->title.'» حتى '.$renewal->proposed_ends_on->toDateString().'.'
                : 'رفض المستأجر مقترح تمديد الإيجار للعقار «'.$rental->property?->title.'».',
            ['rental_id' => (string) $rental->id, 'renewal_request_id' => (string) $renewal->id],
        );
    }

    private function notifyOtherParty(
        Rental $rental,
        ?User $recipient,
        string $type,
        string $title,
        string $body,
        array $data,
    ): void {
        if ($recipient === null) {
            return;
        }

        app(NotificationDispatcher::class)->send($recipient, $type, $title, $body, $data);
    }

    private function participantRental(Request $request, int $rental): Rental
    {
        $actor = $request->user();

        return Rental::query()
            ->whereKey($rental)
            ->where(function (Builder $query) use ($actor): void {
                $query->where('tenant_id', $actor->id)
                    ->orWhereHas('property', fn (Builder $property) => $property
                        ->where('user_id', $actor->id)
                        ->whereNull('company_id'));
            })
            ->with(['property.owner', 'tenant'])
            ->firstOrFail();
    }

    private function companyRental(Request $request, Company $company, int $rental): Rental
    {
        $this->mutationGuard->lockActiveWorkspace($company, $request->user());

        abort_unless($this->teamContext->isPlatformSuperAdmin($request->user())
            || $request->user()->can('company.bookings.respond'), 403);

        return Rental::query()
            ->whereKey($rental)
            ->whereHas('property', fn (Builder $query) => $query->where('company_id', $company->id))
            ->with(['property.owner', 'tenant'])
            ->firstOrFail();
    }
}
