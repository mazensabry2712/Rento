<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserDocument;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminIdentityDocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'role' => ['sometimes', Rule::in(['student', 'owner', 'broker'])],
            'search' => ['sometimes', 'string', 'max:255'],
        ]);

        $documents = UserDocument::query()
            ->with(['user.studentProfile', 'reviewedByAdmin:id,full_name'])
            ->where('document_type', 'identity_card')
            ->whereHas('user', fn (Builder $user) => $user->whereIn('role', ['student', 'owner', 'broker']))
            ->when(($validated['status'] ?? 'pending') !== 'all',
                fn (Builder $query) => $query->where('review_status', $validated['status'] ?? 'pending'))
            ->when(isset($validated['role']),
                fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->where('role', $validated['role'])))
            ->when(filled($validated['search'] ?? null), function (Builder $query) use ($validated): void {
                $term = '%'.trim($validated['search']).'%';
                $query->whereHas('user', fn (Builder $user) => $user
                    ->where('full_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (UserDocument $document): array => [
                'id' => $document->id,
                'review_status' => $document->review_status,
                'rejection_reason' => $document->rejection_reason,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'size_bytes' => (int) $document->size_bytes,
                'checksum_sha256' => $document->checksum_sha256,
                'created_at' => $document->created_at,
                'reviewed_at' => $document->reviewed_at,
                'reviewed_by_admin' => $document->reviewedByAdmin ? [
                    'id' => $document->reviewedByAdmin->id,
                    'full_name' => $document->reviewedByAdmin->full_name,
                ] : null,
                'user' => $document->user ? [
                    'id' => $document->user->id,
                    'full_name' => $document->user->full_name,
                    'email' => $document->user->email,
                    'phone' => $document->user->phone,
                    'role' => $document->user->role?->value ?? $document->user->role,
                    'identity_verification_status' => $document->user->identity_verification_status,
                    'student_profile' => $document->user->studentProfile ? [
                        'university' => $document->user->studentProfile->university,
                        'college' => $document->user->studentProfile->college,
                        'academic_year' => $document->user->studentProfile->academic_year,
                        'verification_status' => $document->user->studentProfile->verification_status,
                    ] : null,
                ] : null,
                'file_url' => route('api.v1.admin.identity-documents.file', $document),
            ]);

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function download(UserDocument $document): Response
    {
        abort_unless($document->document_type === 'identity_card', 404);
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
                'identity_document_approved',
                'تم قبول بطاقة الهوية',
                'تم قبول بطاقة الهوية. إذا كان حسابك لا يزال قيد المراجعة، فانتظر الموافقة النهائية من الإدارة.',
                ['document_id' => (string) $document->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Identity document approved successfully.',
            'data' => ['identity_verification_status' => 'approved'],
        ]);
    }

    public function reject(Request $request, UserDocument $document): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $this->review($request, $document, 'rejected', $validated['reason']);
        $recipient = User::query()->find($document->user_id);

        if ($recipient !== null) {
            app(NotificationDispatcher::class)->send(
                $recipient,
                'identity_document_rejected',
                'مطلوب إعادة رفع بطاقة الهوية',
                'لم يتم قبول بطاقة الهوية. السبب: '.$validated['reason'].' يمكنك تسجيل الدخول لإعادة رفع المستند.',
                ['document_id' => (string) $document->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Identity document rejected successfully.',
            'data' => [
                'identity_verification_status' => 'rejected',
                'rejection_reason' => $validated['reason'],
            ],
        ]);
    }

    private function review(Request $request, UserDocument $document, string $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($request, $document, $status, $reason): void {
            $userId = UserDocument::query()->whereKey($document->id)->value('user_id');
            abort_unless($userId !== null, 404);

            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $locked = UserDocument::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($document->id);

            abort_unless($locked->document_type === 'identity_card', 404);
            abort_unless($locked->review_status === 'pending', 409, 'This identity document has already been reviewed.');

            $locked->forceFill([
                'review_status' => $status,
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $user->forceFill(['identity_verification_status' => $status])->save();
        });
    }
}
