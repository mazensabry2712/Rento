<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\KashierPaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    public function createCheckoutSession(Request $request, KashierPaymentService $kashier): JsonResponse
    {
        if (! config('rento.payments.student_fee_enabled')) {
            return response()->json([
                'success' => false,
                'code' => 'student_fee_checkout_disabled',
                'message' => 'Student fee checkout is not enabled until the RENTO payment policy and Kashier merchant settings are approved.',
            ], 503);
        }

        abort_unless($request->user()->role === UserRole::Student, 403);

        $validated = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
        ]);

        $baseAmount = (float) config('rento.commission.student.version_1_base_amount', 100);
        $discountAmount = (float) config('rento.commission.student.version_1_discount_amount', 50);
        $amount = round($baseAmount - $discountAmount, 2);

        if ($baseAmount <= 0 || $discountAmount < 0 || $amount <= 0 || $discountAmount > $baseAmount) {
            return response()->json([
                'success' => false,
                'code' => 'student_fee_policy_invalid',
                'message' => 'The configured student fee policy is invalid.',
            ], 503);
        }

        $mode = config('rento.payments.mode') === 'live' ? 'live' : 'test';

        $decision = DB::transaction(function () use ($request, $validated, $baseAmount, $discountAmount, $amount, $mode): array {
            $booking = Booking::query()
                ->whereKey($validated['booking_id'])
                ->where('tenant_id', $request->user()->id)
                ->where('status', 'approved')
                ->lockForUpdate()
                ->first();

            if ($booking === null) {
                throw ValidationException::withMessages([
                    'booking_id' => ['An approved booking belonging to the authenticated student is required.'],
                ]);
            }

            $existingPaid = Payment::query()
                ->where('booking_id', $booking->id)
                ->where('user_id', $request->user()->id)
                ->where('purpose', 'student_service_fee')
                ->where('status', 'paid')
                ->lockForUpdate()
                ->first();

            if ($existingPaid !== null) {
                return ['kind' => 'paid', 'payment' => $existingPaid];
            }

            Payment::query()
                ->where('booking_id', $booking->id)
                ->where('user_id', $request->user()->id)
                ->where('purpose', 'student_service_fee')
                ->whereIn('status', ['initiated', 'pending'])
                ->where('expires_at', '<=', now())
                ->update(['status' => 'expired', 'updated_at' => now()]);

            $activePayment = Payment::query()
                ->where('booking_id', $booking->id)
                ->where('user_id', $request->user()->id)
                ->where('purpose', 'student_service_fee')
                ->whereIn('status', ['initiated', 'pending'])
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($activePayment !== null) {
                return [
                    'kind' => filled($activePayment->checkout_url) ? 'existing' : 'in_progress',
                    'payment' => $activePayment,
                ];
            }

            $payment = Payment::query()->create([
                'user_id' => $request->user()->id,
                'booking_id' => $booking->id,
                'provider' => 'kashier',
                'purpose' => 'student_service_fee',
                'status' => 'initiated',
                'base_amount' => $baseAmount,
                'discount_amount' => $discountAmount,
                'amount' => $amount,
                'currency' => 'EGP',
                'mode' => $mode,
                'merchant_order_id' => 'RENTO-'.Str::upper(Str::ulid()),
                'expires_at' => now()->addMinutes(20),
            ]);

            return ['kind' => 'new', 'payment' => $payment];
        });

        if ($decision['kind'] === 'paid') {
            return response()->json([
                'success' => false,
                'code' => 'fee_already_paid',
                'message' => 'The service fee for this booking has already been paid.',
            ], 409);
        }

        if ($decision['kind'] === 'existing') {
            return response()->json([
                'success' => true,
                'message' => 'An active checkout session already exists.',
                'data' => $this->paymentPayload($decision['payment']),
            ]);
        }

        if ($decision['kind'] === 'in_progress') {
            return response()->json([
                'success' => false,
                'code' => 'payment_session_in_progress',
                'message' => 'A checkout session is already being created for this booking. Retry shortly.',
            ], 409);
        }

        /** @var Payment $payment */
        $payment = $decision['payment'];

        try {
            $session = $kashier->createSession($payment->load('user'));
            $payment->forceFill([
                'provider_session_id' => $session['session_id'],
                'checkout_url' => $session['session_url'],
                'status' => 'pending',
                'provider_metadata' => $session['metadata'],
            ])->save();
        } catch (Throwable $exception) {
            $payment->forceFill(['status' => 'failed'])->save();
            report($exception);

            return response()->json([
                'success' => false,
                'code' => 'payment_session_creation_failed',
                'message' => 'The payment provider could not create a checkout session. Please try again later.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kashier checkout session created successfully.',
            'data' => $this->paymentPayload($payment->fresh()),
        ], 201);
    }

    public function methods(KashierPaymentService $kashier): JsonResponse
    {
        $mode = config('rento.payments.mode') === 'live' ? 'live' : 'test';

        try {
            $methods = $kashier->availableMethods($mode);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'code' => 'payment_methods_unavailable',
                'message' => 'The enabled payment methods could not be retrieved from Kashier.',
            ], 503);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'provider' => 'kashier',
                'mode' => $mode,
                'available_methods' => $methods,
                'wallet_available' => (bool) ($methods['wallet'] ?? false),
                'fawry_available' => $mode === 'live'
                    ? (bool) ($methods['fawry'] ?? false)
                    : null,
                'fawry_live_verification_required' => $mode !== 'live',
            ],
        ]);
    }

    public function show(Request $request, Payment $payment, KashierPaymentService $kashier): JsonResponse
    {
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 404);

        if (in_array($payment->status, ['initiated', 'pending', 'authorized'], true) && filled($payment->provider_session_id)) {
            try {
                $provider = $kashier->verifySession($payment);
                $providerStatus = strtoupper((string) ($provider['status'] ?? ''));

                $nextStatus = match ($providerStatus) {
                    'PAID', 'SUCCESS' => 'paid',
                    'AUTHORIZED' => 'authorized',
                    'FAILED', 'FAILURE', 'REJECTED' => 'failed',
                    'EXPIRED' => 'expired',
                    'ABANDONED' => 'cancelled',
                    'VOIDED' => 'voided',
                    'REVERSED' => 'reversed',
                    'REFUNDED' => 'refunded',
                    default => null,
                };

                if ($nextStatus !== null && ! in_array($payment->status, ['paid', 'refunded', 'partially_refunded', 'reversed', 'voided'], true)) {
                    $payment->forceFill([
                        'status' => $nextStatus,
                        'provider_status' => $providerStatus,
                        'provider_order_id' => $provider['orderId'] ?? $provider['kashierOrderId'] ?? $payment->provider_order_id,
                        'transaction_id' => $provider['transactionId'] ?? $payment->transaction_id,
                        'payment_method' => $provider['method'] ?? $payment->payment_method,
                        'paid_at' => $nextStatus === 'paid' ? now() : $payment->paid_at,
                        'refunded_amount' => $nextStatus === 'refunded' ? $payment->amount : $payment->refunded_amount,
                    ])->save();
                }
            } catch (Throwable $exception) {
                report($exception);
            }

            $payment->refresh();
        }

        return response()->json([
            'success' => true,
            'data' => ['payment' => $this->paymentPayload($payment)],
        ]);
    }

    public function webhook(Request $request, KashierPaymentService $kashier): JsonResponse
    {
        $body = $request->json()->all();
        $data = $body['data'] ?? null;

        if (! is_array($data)
            || ! is_array($data['signatureKeys'] ?? null)
            || ! filled($data['merchantOrderId'] ?? null)) {
            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        $payment = Payment::query()
            ->where('merchant_order_id', (string) $data['merchantOrderId'])
            ->first();

        if ($payment === null) {
            return response()->json(['message' => 'Unknown payment.'], 404);
        }

        $paymentApiKey = $kashier->paymentApiKey($payment->mode);
        $receivedSignature = (string) $request->header('x-kashier-signature');

        if ($paymentApiKey === null || $receivedSignature === '') {
            return response()->json(['message' => 'Webhook signature is not configured.'], 401);
        }

        $keys = array_values(array_unique(array_filter($data['signatureKeys'], 'is_string')));
        sort($keys, SORT_STRING);
        $pairs = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data) || is_array($data[$key]) || is_object($data[$key])) {
                return response()->json(['message' => 'Invalid signature payload.'], 400);
            }

            $pairs[] = $key.'='.rawurlencode((string) ($data[$key] ?? ''));
        }

        $computedSignature = hash_hmac('sha256', implode('&', $pairs), $paymentApiKey);

        if (! hash_equals(strtolower($computedSignature), strtolower($receivedSignature))) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $event = (string) ($body['event'] ?? 'unknown');
        $isRefundEvent = in_array($event, ['refund', 'partial_refund'], true);
        $amountValue = (float) ($data['amount'] ?? 0);
        $amount = number_format($amountValue, 2, '.', '');
        $expectedAmount = number_format((float) $payment->amount, 2, '.', '');

        if ((! $isRefundEvent && $amount !== $expectedAmount)
            || ($isRefundEvent && ($amountValue <= 0 || $amountValue > (float) $payment->amount))
            || strtoupper((string) ($data['currency'] ?? '')) !== $payment->currency) {
            return response()->json(['message' => 'Payment amount or currency mismatch.'], 422);
        }

        $transactionId = (string) ($data['transactionId'] ?? '');
        $providerStatus = strtoupper((string) ($data['status'] ?? ''));
        $supportedEvents = ['pay', 'authorize', 'capture', 'refund', 'partial_refund', 'void', 'reject', 'reversal'];

        if ($transactionId === ''
            || ! in_array($providerStatus, ['SUCCESS', 'FAILURE', 'PENDING'], true)
            || ! in_array($event, $supportedEvents, true)) {
            return response()->json(['message' => 'Unsupported webhook event or status.'], 422);
        }

        $fingerprint = hash('sha256', implode('::', [
            $transactionId,
            $providerStatus,
            $event,
            $amount,
        ]));

        $safePayload = [
            'event' => $event,
            'data' => array_intersect_key($data, array_flip([
                'amount', 'currency', 'kashierOrderId', 'merchantOrderId',
                'method', 'orderReference', 'status', 'transactionId',
                'transactionResponseCode',
            ])),
        ];

        $processed = DB::transaction(function () use (
            $payment,
            $fingerprint,
            $event,
            $safePayload,
            $data,
            $providerStatus,
            $transactionId,
        ): bool {
            $inserted = DB::table('kashier_webhook_events')->insertOrIgnore([
                'event_fingerprint' => $fingerprint,
                'event_type' => $event,
                'merchant_order_id' => $payment->merchant_order_id,
                'payload' => json_encode($safePayload, JSON_THROW_ON_ERROR),
                'processed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $finalStatuses = ['paid', 'refunded', 'partially_refunded', 'reversed', 'voided'];

            if (in_array($lockedPayment->status, $finalStatuses, true)
                && ! in_array($event, ['refund', 'partial_refund', 'reversal', 'void'], true)) {
                return false;
            }

            if (in_array($event, ['refund', 'partial_refund'], true)) {
                if ($providerStatus !== 'SUCCESS'
                    || ! in_array($lockedPayment->status, ['paid', 'partially_refunded'], true)) {
                    return true;
                }

                $refundAmount = (float) ($data['amount'] ?? 0);
                $refundedTotal = min(
                    (float) $lockedPayment->amount,
                    round((float) $lockedPayment->refunded_amount + $refundAmount, 2),
                );

                $lockedPayment->forceFill([
                    'refunded_amount' => $refundedTotal,
                    'status' => $refundedTotal >= (float) $lockedPayment->amount
                        ? 'refunded'
                        : 'partially_refunded',
                    'provider_status' => $providerStatus,
                    'provider_order_id' => $data['kashierOrderId'] ?? $lockedPayment->provider_order_id,
                    'transaction_id' => $transactionId,
                    'payment_method' => $data['method'] ?? $lockedPayment->payment_method,
                ])->save();

                return true;
            }

            if (in_array($event, ['void', 'reversal'], true)) {
                if ($providerStatus !== 'SUCCESS') {
                    return true;
                }

                $lockedPayment->forceFill([
                    'status' => $event === 'void' ? 'voided' : 'reversed',
                    'provider_status' => $providerStatus,
                    'provider_order_id' => $data['kashierOrderId'] ?? $lockedPayment->provider_order_id,
                    'transaction_id' => $transactionId,
                    'payment_method' => $data['method'] ?? $lockedPayment->payment_method,
                ])->save();

                return true;
            }

            if ($providerStatus === 'PENDING') {
                return true;
            }

            if ($providerStatus === 'FAILURE') {
                if (in_array($event, ['pay', 'authorize', 'capture', 'reject'], true)
                    && ! in_array($lockedPayment->status, $finalStatuses, true)) {
                    $lockedPayment->forceFill([
                        'status' => 'failed',
                        'provider_status' => $providerStatus,
                        'provider_order_id' => $data['kashierOrderId'] ?? $lockedPayment->provider_order_id,
                        'transaction_id' => $transactionId,
                        'payment_method' => $data['method'] ?? $lockedPayment->payment_method,
                    ])->save();
                }

                return true;
            }

            $nextStatus = match ($event) {
                'pay', 'capture' => 'paid',
                'authorize' => 'authorized',
                'reject' => 'failed',
                default => null,
            };

            if ($nextStatus !== null) {
                $lockedPayment->forceFill([
                    'status' => $nextStatus,
                    'provider_status' => $providerStatus,
                    'provider_order_id' => $data['kashierOrderId'] ?? $lockedPayment->provider_order_id,
                    'transaction_id' => $transactionId,
                    'payment_method' => $data['method'] ?? $lockedPayment->payment_method,
                    'paid_at' => $nextStatus === 'paid' ? now() : $lockedPayment->paid_at,
                ])->save();
            }

            return true;
        });

        return response()->json(
            ['message' => $processed ? 'Webhook processed.' : 'Webhook already processed.'],
            $processed ? 200 : 409,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'purpose' => $payment->purpose,
            'status' => $payment->status,
            'base_amount' => (float) $payment->base_amount,
            'discount_amount' => (float) $payment->discount_amount,
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'provider' => $payment->provider,
            'checkout_url' => $payment->checkout_url,
            'expires_at' => $payment->expires_at,
            'paid_at' => $payment->paid_at,
        ];
    }
}
