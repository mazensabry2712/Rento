<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Rules\EgyptianMobilePhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class SupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->withCount('attachments')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupportTicket $ticket): array => $this->ticketPayload($ticket, false));

        return response()->json(['success' => true, 'data' => $tickets]);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $ticket = SupportTicket::query()
            ->with('attachments')
            ->where('user_id', $request->user()->id)
            ->findOrFail($ticket);

        return response()->json([
            'success' => true,
            'data' => ['ticket' => $this->ticketPayload($ticket, true)],
        ]);
    }

    public function downloadAttachment(Request $request, int $ticket, int $attachment)
    {
        $attachment = SupportTicketAttachment::query()
            ->where('support_ticket_id', $ticket)
            ->whereHas('ticket', fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->findOrFail($attachment);

        return Storage::disk('local')->download($attachment->storage_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketPayload(SupportTicket $ticket, bool $includeMessage): array
    {
        $payload = [
            'id' => $ticket->id,
            'reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
            'subject' => $ticket->subject,
            'category' => $ticket->category,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'message' => $includeMessage ? $ticket->message : null,
            'admin_reply' => $ticket->admin_reply,
            'replied_at' => $ticket->replied_at,
            'attachment_count' => $ticket->attachments_count ?? $ticket->attachments->count(),
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
        ];

        if ($includeMessage) {
            $payload['attachments'] = $ticket->attachments
                ->map(fn (SupportTicketAttachment $attachment): array => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'download_url' => route('api.v1.support.tickets.attachments.download', [
                        $ticket->id,
                        $attachment->id,
                    ]),
                    'created_at' => $attachment->created_at,
                ])
                ->values()
                ->all();
        }

        return $payload;
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        // Restricted pending-account tokens must not gain unrelated authenticated behavior here.
        if ($user !== null && $user->status !== 'approved') {
            $user = null;
        }

        $validator = Validator::make($request->all(), [
            'name' => [$user === null ? 'required' : 'sometimes', 'string', 'min:2', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['sometimes', Rule::in(['general', 'account', 'verification', 'property', 'booking', 'payment', 'technical', 'other'])],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'attachments' => ['sometimes', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:5120'],
            'website' => ['sometimes', 'nullable', 'prohibited'],
            'priority' => ['sometimes', 'prohibited'],
        ]);

        $validator->after(function ($validator) use ($request, $user): void {
            if ($user === null
                && ! filled($request->input('email'))
                && ! filled($request->input('phone'))) {
                $validator->errors()->add('contact', 'Provide an email address or a phone number.');
            }
        });

        $validated = $validator->validate();
        $storedPaths = [];

        try {
            $ticket = DB::transaction(function () use ($validated, $user, &$storedPaths): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'user_id' => $user?->id,
                    'name' => $user?->full_name ?? trim($validated['name']),
                    'email' => $user?->email ?? (isset($validated['email']) ? mb_strtolower($validated['email']) : null),
                    'phone' => $user?->phone ?? ($validated['phone'] ?? null),
                    'subject' => trim($validated['subject']),
                    'category' => $validated['category'] ?? 'general',
                    'message' => trim($validated['message']),
                    'status' => 'open',
                    'priority' => 'normal',
                ]);

                foreach ($validated['attachments'] ?? [] as $file) {
                    $checksum = hash_file('sha256', $file->getPathname());
                    if (! is_string($checksum)) {
                        throw new RuntimeException('The support attachment checksum could not be calculated.');
                    }

                    $path = $file->store('support-tickets/'.$ticket->id, 'local');

                    if (! is_string($path)) {
                        throw new RuntimeException('The support attachment could not be stored.');
                    }

                    $storedPaths[] = $path;
                    $originalName = basename($file->getClientOriginalName());
                    $originalName = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $originalName) ?? '');
                    $originalName = mb_substr($originalName !== '' ? $originalName : 'attachment', 0, 255);

                    $ticket->attachments()->create([
                        'uploaded_by_user_id' => $user?->id,
                        'disk' => 'local',
                        'storage_path' => $path,
                        'original_name' => $originalName,
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $file->getSize() ?? 0,
                        'checksum_sha256' => $checksum,
                    ]);
                }

                return $ticket;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Your support request was received.',
            'data' => [
                'ticket' => [
                    'id' => $ticket->id,
                    'reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
                    'category' => $ticket->category,
                    'status' => $ticket->status,
                    'priority' => $ticket->priority,
                    'attachment_count' => count($storedPaths),
                    'created_at' => $ticket->created_at,
                ],
            ],
        ], 201);
    }
}
