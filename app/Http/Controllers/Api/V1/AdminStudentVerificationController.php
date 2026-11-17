<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectStudentVerificationDocumentRequest;
use App\Models\User;
use App\Models\UserDocument;
use App\Support\EgyptLocationLabels;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminStudentVerificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $governorates = array_column(config('rento.lookups.governorates', []), 'value');

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'search' => ['sometimes', 'string', 'max:255'],
            'governorate' => ['sometimes', 'string', Rule::in($governorates)],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $documents = UserDocument::query()
            ->with([
                'user.studentProfile',
                'reviewedByAdmin:id,full_name',
            ])
            ->where('document_type', 'student_verification')
            ->when(
                ($validated['status'] ?? 'pending') !== 'all',
                fn (Builder $query) => $query->where('review_status', $validated['status'] ?? 'pending'),
            )
            ->when(isset($validated['governorate']), fn (Builder $query) => $query->whereHas(
                'user',
                fn (Builder $user) => $user->where('governorate', $validated['governorate']),
            ))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $query->where(function (Builder $matches) use ($term, $searchTerm): void {
                    if (ctype_digit($searchTerm)) {
                        $matches->whereKey((int) $searchTerm)
                            ->orWhereHas('user', fn (Builder $user) => $user->whereKey((int) $searchTerm));
                    }

                    $matches
                        ->orWhere('original_name', 'like', $term)
                        ->orWhereHas('user', fn (Builder $user) => $user
                            ->where('full_name', 'like', $term)
                            ->orWhere('email', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhereHas('studentProfile', fn (Builder $profile) => $profile->where('college', 'like', $term)));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (UserDocument $document): array => $this->payload($document));

        $summaryRecord = UserDocument::query()
            ->where('document_type', 'student_verification')
            ->selectRaw(<<<'SQL'
                COUNT(*) AS total,
                SUM(CASE WHEN review_status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN review_status = 'approved' THEN 1 ELSE 0 END) AS approved,
                SUM(CASE WHEN review_status = 'rejected' THEN 1 ELSE 0 END) AS rejected
                SQL)
            ->first();

        $summary = collect(['total', 'pending', 'approved', 'rejected'])
            ->mapWithKeys(fn (string $key): array => [$key => (int) ($summaryRecord?->{$key} ?? 0)])
            ->all();

        return response()->json([
            'success' => true,
            'data' => $documents,
            'summary' => $summary,
        ]);
    }

    public function download(UserDocument $document): Response
    {
        abort_unless($document->document_type === 'student_verification', 404);
        abort_unless(Storage::disk($document->disk)->exists($document->storage_path), 404);

        return Storage::disk($document->disk)->download(
            $document->storage_path,
            $document->original_name,
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function approve(Request $request, UserDocument $document): JsonResponse
    {
        $this->review($request, $document, 'approved');
        $recipient = User::query()->find($document->user_id);

        if ($recipient !== null) {
            app(NotificationDispatcher::class)->send(
                $recipient,
                'student_verification_approved',
                'تم قبول إثبات القيد',
                'تم قبول مستند إثبات القيد. إذا كان حسابك لا يزال قيد المراجعة، فانتظر الموافقة النهائية من الإدارة.',
                ['document_id' => (string) $document->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Student verification approved successfully.',
            'data' => ['verification_status' => 'approved'],
        ]);
    }

    public function reject(RejectStudentVerificationDocumentRequest $request, UserDocument $document): JsonResponse
    {
        $this->review($request, $document, 'rejected', $request->validated('reason'));
        $recipient = User::query()->find($document->user_id);

        if ($recipient !== null) {
            app(NotificationDispatcher::class)->send(
                $recipient,
                'student_verification_rejected',
                'مطلوب إعادة رفع إثبات القيد',
                'لم يتم قبول مستند إثبات القيد. السبب: '.$request->validated('reason').' يمكنك تسجيل الدخول لإعادة رفع المستند.',
                ['document_id' => (string) $document->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Student verification rejected successfully.',
            'data' => [
                'verification_status' => 'rejected',
                'rejection_reason' => $request->validated('reason'),
            ],
        ]);
    }

    private function review(Request $request, UserDocument $document, string $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($request, $document, $status, $reason): void {
            $userId = UserDocument::query()->whereKey($document->id)->value('user_id');
            abort_unless($userId !== null, 404);

            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $lockedDocument = UserDocument::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($document->id);

            abort_unless($lockedDocument->document_type === 'student_verification', 404);
            abort_unless($lockedDocument->review_status === 'pending', 409, 'تمت مراجعة هذا المستند بالفعل.');

            $studentProfile = $user->studentProfile()->firstOrFail();
            $reviewedAt = now();

            $lockedDocument->forceFill([
                'review_status' => $status,
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => $reviewedAt,
                'rejection_reason' => $reason,
            ])->save();

            $studentProfile->update([
                'verification_status' => $status,
                'verified_at' => $status === 'approved' ? $reviewedAt : null,
                'verified_by_admin_id' => $request->user()->id,
                'rejection_reason' => $reason,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UserDocument $document): array
    {
        $student = $document->user;
        $profile = $student?->studentProfile;
        $reviewer = $document->reviewedByAdmin;

        return [
            'id' => $document->id,
            'review_status' => $document->review_status,
            'rejection_reason' => $document->rejection_reason,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => (int) $document->size_bytes,
            'checksum_sha256' => $document->checksum_sha256,
            'created_at' => $document->created_at,
            'reviewed_at' => $document->reviewed_at,
            'reviewed_by_admin' => $reviewer ? [
                'id' => $reviewer->id,
                'full_name' => $reviewer->full_name,
            ] : null,
            'student' => $student ? [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'email' => $student->email,
                'phone' => $student->phone,
                'gender' => $student->gender,
                'status' => $student->status,
                'governorate' => EgyptLocationLabels::governorate($student->governorate),
                'governorate_value' => $student->governorate,
                'university' => $profile?->university,
                'college' => $profile?->college,
                'academic_year' => $profile?->academic_year,
                'verification_status' => $profile?->verification_status,
                'verified_at' => $profile?->verified_at,
            ] : null,
            'file_url' => route('api.v1.admin.student-documents.file', $document),
        ];
    }
}
