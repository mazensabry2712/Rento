<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SupportTicketController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'phone:EG'],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['sometimes', 'nullable', 'prohibited'],
        ]);

        $validator->after(function ($validator): void {
            if (! filled($this->value('email')) && ! filled($this->value('phone'))) {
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

    private function value(string $key): mixed
    {
        return request()->input($key);
    }
}
