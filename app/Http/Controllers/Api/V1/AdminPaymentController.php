<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['initiated', 'pending', 'paid', 'failed', 'cancelled', 'expired', 'refund_pending', 'partially_refunded', 'refunded', 'review_required', 'all'])],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $payments = Payment::query()
            ->with(['user:id,full_name,email,phone', 'booking:id,property_id,status'])
            ->when(($validated['status'] ?? 'all') !== 'all',
                fn ($query) => $query->where('status', $validated['status']))
            ->when(isset($validated['from']), fn ($query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->latest()
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Payment $payment): Payment => $payment->makeHidden([
                'checkout_url',
                'provider_metadata',
            ]));

        return response()->json(['success' => true, 'data' => $payments]);
    }

    public function show(Payment $payment): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'payment' => $payment->load([
                    'user:id,full_name,email,phone',
                    'booking:id,property_id,tenant_id,status',
                ])->makeHidden([
                    'checkout_url',
                    'provider_metadata',
                ]),
                'events' => DB::table('kashier_webhook_events')
                    ->where('merchant_order_id', $payment->merchant_order_id)
                    ->orderBy('id')
                    ->get([
                        'id',
                        'event_fingerprint',
                        'event_type',
                        'merchant_order_id',
                        'processed_at',
                        'created_at',
                    ]),
            ],
        ]);
    }
}
