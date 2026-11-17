<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RentalHandoverResource;
use App\Models\Company;
use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalHandoverAttachment;
use App\Services\RentalHandoverService;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RentalHandoverController extends Controller
{
    public function __construct(
        private readonly RentalHandoverService $service,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function store(Request $request, int $rental, string $type): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $validated = $this->validateChecklist($request, $type);
        $handover = $this->service->submit($record, $request->user(), $type, $validated);
        $this->notifyOtherParty($record, $request->user(), $type);

        return response()->json([
            'success' => true,
            'message' => 'Rental handover submitted and awaiting the other party.',
            'data' => ['handover' => new RentalHandoverResource($handover)],
        ], 201);
    }

    public function confirm(Request $request, int $rental, int $handover): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)
            ->with(['submittedBy', 'attachments.uploadedBy'])->findOrFail($handover);
        $validated = $request->validate(['notes' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        $result = $this->service->confirm($handoverRecord, $record, $request->user(), $validated['notes'] ?? null);
        $this->notifySubmitter($result, $record);

        return response()->json([
            'success' => true,
            'message' => 'Rental handover confirmed by both parties.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function dispute(Request $request, int $rental, int $handover): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)
            ->with(['submittedBy', 'attachments.uploadedBy'])->findOrFail($handover);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $result = $this->service->dispute($handoverRecord, $record, $request->user(), $validated['reason']);

        app(\App\Services\NotificationDispatcher::class)->send(
            $result->submittedBy,
            'rental_handover_disputed',
            'يوجد اعتراض على محضر الاستلام أو التسليم',
            'تم تسجيل اعتراض على المحضر. راجع التفاصيل واتفق مع الطرف الآخر على التعديل.',
            ['rental_id' => (string) $record->id, 'handover_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Handover dispute recorded. Rental state was not advanced.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function revise(Request $request, int $rental, int $handover): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)
            ->findOrFail($handover);
        $validated = $this->validateChecklist($request, $handoverRecord->type);
        $result = $this->service->revise($handoverRecord, $record, $request->user(), $validated);

        $this->notifyOtherParty($record, $request->user(), $handoverRecord->type);

        return response()->json([
            'success' => true,
            'message' => 'Disputed handover revised and sent for confirmation again.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function uploadAttachments(Request $request, int $rental, int $handover): JsonResponse
    {
        $record = $this->participantRental($request, $rental);
        return $this->storeAttachments($request, $record, $handover);
    }

    public function downloadAttachment(Request $request, int $rental, int $handover, int $attachment): StreamedResponse
    {
        $record = $this->participantRental($request, $rental);
        return $this->downloadForRental($record, $handover, $attachment);
    }

    public function adminDownloadAttachment(int $rental, int $handover, int $attachment): StreamedResponse
    {
        $record = Rental::query()->findOrFail($rental);
        return $this->downloadForRental($record, $handover, $attachment);
    }

    public function companyStore(Request $request, Company $company, int $rental, string $type): JsonResponse
    {
        $validated = $this->validateChecklist($request, $type);
        $record = null;
        $handover = DB::transaction(function () use ($request, $company, $rental, $type, $validated, &$record): RentalHandover {
            $record = $this->companyRental($request, $company, $rental, true);
            return $this->service->submit($record, $request->user(), $type, $validated);
        });
        $this->notifyOtherParty($record, $request->user(), $type);

        return response()->json([
            'success' => true,
            'message' => 'Company rental handover submitted and awaiting the other party.',
            'data' => ['handover' => new RentalHandoverResource($handover)],
        ], 201);
    }

    public function companyConfirm(Request $request, Company $company, int $rental, int $handover): JsonResponse
    {
        $validated = $request->validate(['notes' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        [$record, $result] = DB::transaction(function () use ($request, $company, $rental, $handover, $validated): array {
            $record = $this->companyRental($request, $company, $rental, true);
            $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)
                ->with(['submittedBy', 'attachments.uploadedBy'])->findOrFail($handover);
            return [$record, $this->service->confirm($handoverRecord, $record, $request->user(), $validated['notes'] ?? null)];
        });
        $this->notifySubmitter($result, $record);

        return response()->json([
            'success' => true,
            'message' => 'Rental handover confirmed by both parties.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function companyDispute(Request $request, Company $company, int $rental, int $handover): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        [$record, $result] = DB::transaction(function () use ($request, $company, $rental, $handover, $validated): array {
            $record = $this->companyRental($request, $company, $rental, true);
            $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)
                ->with(['submittedBy', 'attachments.uploadedBy'])->findOrFail($handover);
            return [$record, $this->service->dispute($handoverRecord, $record, $request->user(), $validated['reason'])];
        });

        app(\App\Services\NotificationDispatcher::class)->send(
            $result->submittedBy,
            'rental_handover_disputed',
            'يوجد اعتراض على محضر الاستلام أو التسليم',
            'تم تسجيل اعتراض على المحضر. راجع التفاصيل واتفق مع الطرف الآخر على التعديل.',
            ['rental_id' => (string) $record->id, 'handover_id' => (string) $result->id],
        );

        return response()->json([
            'success' => true,
            'message' => 'Handover dispute recorded. Rental state was not advanced.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function companyRevise(Request $request, Company $company, int $rental, int $handover): JsonResponse
    {
        $validated = null;
        [$record, $result, $type] = DB::transaction(function () use ($request, $company, $rental, $handover, &$validated): array {
            $record = $this->companyRental($request, $company, $rental, true);
            $handoverRecord = RentalHandover::query()->where('rental_id', $record->id)->findOrFail($handover);
            $validated = $this->validateChecklist($request, $handoverRecord->type);
            return [$record, $this->service->revise($handoverRecord, $record, $request->user(), $validated), $handoverRecord->type];
        });
        $this->notifyOtherParty($record, $request->user(), $handoverRecord->type);

        return response()->json([
            'success' => true,
            'message' => 'Disputed handover revised and sent for confirmation again.',
            'data' => ['handover' => new RentalHandoverResource($result)],
        ]);
    }

    public function companyUploadAttachments(Request $request, Company $company, int $rental, int $handover): JsonResponse
    {
        return DB::transaction(function () use ($request, $company, $rental, $handover): JsonResponse {
            $record = $this->companyRental($request, $company, $rental, true);
            return $this->storeAttachments($request, $record, $handover);
        });
    }

    public function companyDownloadAttachment(Request $request, Company $company, int $rental, int $handover, int $attachment): StreamedResponse
    {
        $record = $this->companyRental($request, $company, $rental, false);
        return $this->downloadForRental($record, $handover, $attachment);
    }

    /**
     * @return array{checklist: array<string, mixed>, notes?: string|null}
     */
    private function validateChecklist(Request $request, string $type): array
    {
        abort_unless(in_array($type, ['check-in', 'check-out'], true), 404);

        $common = [
            'checklist.electricity_meter_reading' => ['sometimes', 'nullable', 'string', 'max:50'],
            'checklist.water_meter_reading' => ['sometimes', 'nullable', 'string', 'max:50'],
            'checklist.cleanliness' => ['required', 'string', 'in:clean,needs_cleaning'],
            'checklist.condition_notes' => ['sometimes', 'nullable', 'string', 'max:1500'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];

        $specific = $type === 'check-in' ? [
            'checklist.keys_handed_over' => ['required', 'boolean'],
            'checklist.furniture_present' => ['required', 'boolean'],
            'checklist.appliances_working' => ['required', 'boolean'],
        ] : [
            'checklist.keys_returned' => ['required', 'boolean'],
            'checklist.furniture_complete' => ['required', 'boolean'],
            'checklist.damages_reported' => ['required', 'boolean'],
        ];

        $validated = $request->validate([
            'checklist' => ['required', 'array'],
            ...$common,
            ...$specific,
        ]);

        return [
            'checklist' => $validated['checklist'],
            'notes' => $validated['notes'] ?? null,
        ];
    }

    private function participantRental(Request $request, int $rental): Rental
    {
        $actor = $request->user();

        return Rental::query()
            ->whereKey($rental)
            ->where(function ($query) use ($actor): void {
                $query->where('tenant_id', $actor->id)
                    ->orWhereHas('property', fn ($property) => $property
                        ->where('user_id', $actor->id)
                        ->whereNull('company_id'));
            })
            ->with(['property.owner', 'tenant'])
            ->firstOrFail();
    }

    private function companyRental(Request $request, Company $company, int $rental, bool $mutating): Rental
    {
        if ($mutating) {
            $this->mutationGuard->lockActiveWorkspace($company, $request->user());
        }

        abort_unless($this->teamContext->isPlatformSuperAdmin($request->user())
            || $request->user()->can($mutating ? 'company.bookings.respond' : 'company.bookings.view'), 403);

        return Rental::query()
            ->whereKey($rental)
            ->whereHas('property', fn ($query) => $query->where('company_id', $company->id))
            ->with(['property.owner', 'tenant'])
            ->firstOrFail();
    }

    private function storeAttachments(Request $request, Rental $rental, int $handover): JsonResponse
    {
        $record = RentalHandover::query()->where('rental_id', $rental->id)->findOrFail($handover);
        abort_unless(in_array($record->status, ['pending_confirmation', 'disputed'], true), 409);

        $validated = $request->validate([
            'attachments' => ['required', 'array', 'min:1', 'max:5'],
            'attachments.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240'],
        ]);

        $storedPaths = [];

        try {
            $items = DB::transaction(function () use ($request, $rental, $record, $validated, &$storedPaths) {
                $locked = RentalHandover::query()->lockForUpdate()->findOrFail($record->id);
                abort_unless(in_array($locked->status, ['pending_confirmation', 'disputed'], true), 409);
                if ($locked->attachments()->count() + count($validated['attachments']) > 10) {
                    abort(422, 'A handover can contain no more than 10 photos.');
                }

                $created = [];
                foreach ($validated['attachments'] as $file) {
                    $checksum = hash_file('sha256', $file->getPathname());
                    if (! is_string($checksum)) {
                        throw new RuntimeException('The handover photo checksum could not be calculated.');
                    }

                    $path = $file->store('rental-handovers/'.$rental->id.'/'.$locked->id, 'local');
                    if (! is_string($path)) {
                        throw new RuntimeException('The handover photo could not be stored privately.');
                    }

                    $storedPaths[] = $path;
                    $name = basename($file->getClientOriginalName());
                    $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '');
                    $name = mb_substr($name !== '' ? $name : 'handover-photo', 0, 255);

                    $created[] = $locked->attachments()->create([
                        'uploaded_by_user_id' => $request->user()->id,
                        'disk' => 'local',
                        'storage_path' => $path,
                        'original_name' => $name,
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $file->getSize() ?? 0,
                        'checksum_sha256' => $checksum,
                    ]);
                }

                return collect($created);
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Private handover photos uploaded successfully.',
            'data' => [
                'attachments' => $items->map(fn (RentalHandoverAttachment $item): array => [
                    'id' => $item->id,
                    'name' => $item->original_name,
                    'mime_type' => $item->mime_type,
                    'size_bytes' => (int) $item->size_bytes,
                    'checksum_sha256' => $item->checksum_sha256,
                ])->values(),
            ],
        ], 201);
    }

    private function downloadForRental(Rental $rental, int $handover, int $attachment): StreamedResponse
    {
        $file = RentalHandoverAttachment::query()
            ->where('rental_handover_id', $handover)
            ->whereHas('handover', fn ($query) => $query->where('rental_id', $rental->id))
            ->findOrFail($attachment);

        abort_unless(Storage::disk($file->disk)->exists($file->storage_path), 404);

        return Storage::disk($file->disk)->download($file->storage_path, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function notifyOtherParty(Rental $rental, \App\Models\User $actor, string $type): void
    {
        $recipient = $actor->id === $rental->tenant_id ? $rental->property?->owner : $rental->tenant;
        if ($recipient === null) {
            return;
        }

        app(\App\Services\NotificationDispatcher::class)->send(
            $recipient,
            'rental_'.str_replace('-', '', $type).'_submitted',
            $type === 'check-in' ? 'محضر استلام وحدة جديد' : 'محضر تسليم وحدة جديد',
            'تم تسجيل محضر جديد للعقار «'.$rental->property?->title.'». يرجى مراجعته وتأكيده أو الاعتراض عليه.',
            ['rental_id' => (string) $rental->id, 'handover_type' => $type],
        );
    }

    private function notifySubmitter(RentalHandover $handover, Rental $rental): void
    {
        if ($handover->submittedBy === null) {
            return;
        }

        $typeLabel = $handover->type === 'check-in' ? 'استلام' : 'تسليم';
        app(\App\Services\NotificationDispatcher::class)->send(
            $handover->submittedBy,
            'rental_handover_confirmed',
            'تم تأكيد محضر '.$typeLabel,
            'أكد الطرف الآخر محضر «'.$typeLabel.'» للعقار «'.$rental->property?->title.'».',
            ['rental_id' => (string) $rental->id, 'handover_id' => (string) $handover->id],
        );
    }
}
