<?php

namespace App\Http\Controllers\Api\V1;

use App\Rules\EgyptianMobilePhone;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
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
            ->where('user_id', $request->user()->id)
            ->findOrFail($ticket);

        return response()->json([
            'success' => true,
            'data' => ['ticket' => $this->ticketPayload($ticket, true)],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketPayload(SupportTicket $ticket, bool $includeMessage): array
    {
        return [
            'id' => $ticket->id,
            'reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'message' => $includeMessage ? $ticket->message : null,
            'admin_reply' => $ticket->admin_reply,
            'replied_at' => $ticket->replied_at,
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['sometimes', 'nullable', 'prohibited'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            if (! filled($request->input('email')) && ! filled($request->input('phone'))) {
                $validator->errors()->add('contact', 'Provide an email address or a phone number.');
            }
        });

        $validated = $validator->validate();
        $user = $request->user('sanctum');

        $ticket = SupportTicket::query()->create([
            'user_id' => $user?->id,
            'name' => trim($validated['name']),
            'email' => isset($validated['email']) ? mb_strtolower($validated['email']) : null,
            'phone' => $validated['phone'] ?? null,
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Your support request was received.',
            'data' => [
                'ticket' => [
                    'id' => $ticket->id,
                    'reference' => 'SUP-'.str_pad((string) $ticket->id, 8, '0', STR_PAD_LEFT),
                    'status' => $ticket->status,
                    'created_at' => $ticket->created_at,
                ],
            ],
        ], 201);
    }
}
