<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class IdentityDocumentController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role?->value ?? $request->user()->role, ['student', 'owner', 'broker'], true), 403);

        if ($request->user()->status !== 'approved') {
            abort_unless($request->user()->tokenCan('identity-document:upload'), 403);
        }

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        if (UserDocument::query()
            ->where('user_id', $request->user()->id)
            ->where('document_type', 'identity_card')
            ->where('review_status', 'pending')
            ->exists()) {
            throw new ConflictHttpException('An identity document is already waiting for review.');
        }

        $file = $validated['document'];
        $path = $file->store('identity-documents/'.$request->user()->id, 'local');

        if (! is_string($path)) {
            throw new RuntimeException('The identity document could not be stored.');
        }

        try {
            $document = $request->user()->documents()->create([
                'document_type' => 'identity_card',
                'disk' => 'local',
                'storage_path' => $path,
                'original_name' => basename($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => $file->getSize() ?? 0,
                'review_status' => 'pending',
            ]);

            $request->user()->forceFill(['identity_verification_status' => 'pending'])->save();
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Identity document uploaded and queued for private review.',
            'data' => [
                'document' => [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'review_status' => $document->review_status,
                    'original_name' => $document->original_name,
                    'created_at' => $document->created_at,
                ],
            ],
        ], 201);
    }
}
