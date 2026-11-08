<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectStudentVerificationDocumentRequest;
use App\Models\UserDocument;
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
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'search' => ['sometimes', 'string', 'max:255'],
        ]);

        $documents = UserDocument::query()
            ->with(['user.studentProfile'])
            ->where('document_type', 'student_verification')
            ->when(
                ($validated['status'] ?? 'pending') !== 'all',
                fn (Builder $query) => $query->where('review_status', $validated['status'] ?? 'pending'),
            )
            ->when(isset($validated['search']), function (Builder $query) use ($validated): void {
                $term = '%'.$validated['search'].'%';
                $query->whereHas('user', fn (Builder $user) => $user
                    ->where('full_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $documents->through(fn (UserDocument $document): array => [
                'id' => $document->id,
                'review_status' => $document->review_status,
                'rejection_reason' => $document->rejection_reason,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'created_at' => $document->created_at,
                'student' => [
                    'id' => $document->user->id,
                    'full_name' => $document->user->full_name,
                    'email' => $document->user->email,
                    'phone' => $document->user->phone,
                    'governorate' => $document->user->governorate,
                    'college' => $document->user->studentProfile?->college,
                    'verification_status' => $document->user->studentProfile?->verification_status,
                ],
                'file_url' => route('api.v1.admin.student-documents.file', $document),
            ]),
        ]);
    }

    public function download(UserDocument $document): Response
    {
        abort_unless($document->document_type === 'student_verification', 404);
        abort_unless(Storage::disk($document->disk)->exists($document->storage_path), 404);

        return Storage::disk($document->disk)->download($document->storage_path, $document->original_name);
    }

    public function approve(Request $request, UserDocument $document): JsonResponse
    {
        abort_unless($document->document_type === 'student_verification', 404);

        DB::transaction(function () use ($request, $document): void {
            $document->forceFill([
                'review_status' => 'approved',
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $document->user->studentProfile()->update([
                'verification_status' => 'approved',
                'verified_at' => now(),
                'verified_by_admin_id' => $request->user()->id,
                'rejection_reason' => null,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Student verification approved successfully.',
            'data' => ['verification_status' => 'approved'],
        ]);
    }

    public function reject(RejectStudentVerificationDocumentRequest $request, UserDocument $document): JsonResponse
    {
        abort_unless($document->document_type === 'student_verification', 404);

        DB::transaction(function () use ($request, $document): void {
            $reason = $request->validated('reason');
            $document->forceFill([
                'review_status' => 'rejected',
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $document->user->studentProfile()->update([
                'verification_status' => 'rejected',
                'verified_at' => null,
                'verified_by_admin_id' => $request->user()->id,
                'rejection_reason' => $reason,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Student verification rejected successfully.',
            'data' => ['verification_status' => 'rejected', 'rejection_reason' => $request->validated('reason')],
        ]);
    }
}
