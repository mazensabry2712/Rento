<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed', 'all'])],
            'search' => ['sometimes', 'string', 'max:191'],
        ]);

        $tickets = SupportTicket::query()
            ->with(['user:id,full_name,email,phone', 'assignedAdmin:id,full_name'])
            ->when(($validated['status'] ?? 'open') !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status'] ?? 'open'))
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
        $ticket->load(['user:id,full_name,email,phone', 'assignedAdmin:id,full_name']);

        return response()->json([
            'success' => true,
            'data' => ['ticket' => $ticket],
        ]);
    }

    public function update(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'reply' => ['sometimes', 'required', 'string', 'min:2', 'max:5000'],
        ]);

        $changes = [];
        if (array_key_exists('status', $validated)) {
            $changes['status'] = $validated['status'];
        }
        if (array_key_exists('reply', $validated)) {
            $changes['admin_reply'] = trim($validated['reply']);
            $changes['assigned_admin_id'] = $request->user()->id;
            $changes['replied_at'] = now();
            $changes['status'] = $validated['status'] ?? 'in_progress';
        }

        if ($changes !== []) {
            $ticket->fill($changes)->save();

            $ticket->loadMissing('user');

            if ($ticket->user !== null) {
                $reference = 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT);
                $hasReply = array_key_exists('admin_reply', $changes);
                $statusLabel = match ($ticket->status) {
                    'in_progress' => 'قيد المعالجة',
                    'resolved' => 'تم الحل',
                    'closed' => 'مغلقة',
                    default => 'مفتوحة',
                };

                app(NotificationDispatcher::class)->send(
                    $ticket->user,
                    $hasReply ? 'support_ticket_replied' : 'support_ticket_status_updated',
                    $hasReply ? 'يوجد رد جديد من دعم RENTO' : 'تم تحديث حالة طلب الدعم',
                    $hasReply
                        ? 'تم الرد على طلب الدعم '.$reference.'. افتح الطلب لقراءة الرد.'
                        : 'تم تحديث حالة طلب الدعم '.$reference.' إلى: '.$statusLabel.'.',
                    [
                        'ticket_id' => (string) $ticket->id,
                        'ticket_reference' => $reference,
                        'status' => $ticket->status,
                    ],
                );
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Support ticket updated successfully.',
            'data' => ['ticket' => $ticket->fresh()],
        ]);
    }
}
