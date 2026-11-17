<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminSupportTicketController extends Controller
{
    public function assignees(Request $request): JsonResponse
    {
        $assignees = User::query()
            ->where('role', 'admin')
            ->where('status', 'approved')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'email'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email' => $user->email,
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'assignees' => $assignees,
                'current_admin_id' => $request->user()->id,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed', 'all'])],
            'category' => ['sometimes', Rule::in(['general', 'account', 'verification', 'property', 'booking', 'payment', 'technical', 'other'])],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'search' => ['sometimes', 'string', 'max:191'],
        ]);

        $tickets = SupportTicket::query()
            ->with(['user:id,full_name,email,phone', 'assignedAdmin:id,full_name'])
            ->withCount('attachments')
            ->when(($validated['status'] ?? 'open') !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status'] ?? 'open'))
            ->when(isset($validated['category']), fn (Builder $query) => $query->where('category', $validated['category']))
            ->when(isset($validated['priority']), fn (Builder $query) => $query->where('priority', $validated['priority']))
            ->when(filled($validated['search'] ?? null), function (Builder $query) use ($validated): void {
                $term = '%'.trim($validated['search']).'%';
                $query->where(fn (Builder $search) => $search
                    ->where('subject', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return response()->json(['success' => true, 'data' => $tickets]);
    }

    public function show(SupportTicket $ticket): JsonResponse
    {
        $ticket->load(['user:id,full_name,email,phone', 'assignedAdmin:id,full_name', 'attachments']);

        return response()->json([
            'success' => true,
            'data' => ['ticket' => $this->ticketPayload($ticket)],
        ]);
    }

    public function downloadAttachment(int $ticket, int $attachment)
    {
        $attachment = SupportTicketAttachment::query()
            ->where('support_ticket_id', $ticket)
            ->findOrFail($attachment);

        return Storage::disk('local')->download($attachment->storage_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(
        Request $request,
        SupportTicket $ticket,
        NotificationDispatcher $notifications,
    ): JsonResponse {
        $previousStatus = $ticket->status;

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'category' => ['sometimes', Rule::in(['general', 'account', 'verification', 'property', 'booking', 'payment', 'technical', 'other'])],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'assigned_admin_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('role', 'admin')->where('status', 'approved'),
            ],
            'reply' => ['sometimes', 'required', 'string', 'min:2', 'max:5000'],
        ]);

        $changes = [];
        foreach (['status', 'category', 'priority', 'assigned_admin_id'] as $field) {
            if (array_key_exists($field, $validated)) {
                $changes[$field] = $validated[$field];
            }
        }

        if (array_key_exists('reply', $validated)) {
            $changes['admin_reply'] = trim($validated['reply']);
            $changes['replied_at'] = now();
            $changes['status'] = $validated['status'] ?? 'in_progress';

            if (! array_key_exists('assigned_admin_id', $validated)) {
                $changes['assigned_admin_id'] = $request->user()->id;
            }
        }

        if ($changes !== []) {
            $ticket->fill($changes)->save();
        }

        $ticket->refresh()->load(['user:id,full_name,email,phone', 'assignedAdmin:id,full_name', 'attachments']);

        if ($ticket->user !== null && array_key_exists('reply', $validated)) {
            $notifications->send(
                $ticket->user,
                'support_ticket_replied',
                'تم الرد على طلب الدعم',
                'يوجد رد جديد من فريق دعم RENTO على طلبك.',
                [
                    'ticket_id' => $ticket->id,
                    'ticket_reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
                    'status' => $ticket->status,
                ],
            );
        }

        if ($ticket->user !== null && $previousStatus !== $ticket->status) {
            $notifications->send(
                $ticket->user,
                'support_ticket_status_updated',
                'تم تحديث حالة طلب الدعم',
                'تم تحديث حالة طلب الدعم الخاص بك في RENTO.',
                [
                    'ticket_id' => $ticket->id,
                    'ticket_reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
                    'status' => $ticket->status,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Support ticket updated successfully.',
            'data' => ['ticket' => $this->ticketPayload($ticket)],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketPayload(SupportTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
            'name' => $ticket->name,
            'email' => $ticket->email,
            'phone' => $ticket->phone,
            'subject' => $ticket->subject,
            'category' => $ticket->category,
            'message' => $ticket->message,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'admin_reply' => $ticket->admin_reply,
            'assigned_admin_id' => $ticket->assigned_admin_id,
            'assigned_admin' => $ticket->assignedAdmin?->only(['id', 'full_name']),
            'user' => $ticket->user?->only(['id', 'full_name', 'email', 'phone']),
            'attachments' => $ticket->attachments
                ->map(fn (SupportTicketAttachment $attachment): array => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'checksum_sha256' => $attachment->checksum_sha256,
                    'download_url' => route('api.v1.admin.support-tickets.attachments.download', [
                        $ticket->id,
                        $attachment->id,
                    ]),
                    'created_at' => $attachment->created_at,
                ])
                ->values()
                ->all(),
            'replied_at' => $ticket->replied_at,
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
        ];
    }
}
