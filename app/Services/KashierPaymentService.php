<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class KashierPaymentService
{
    /**
     * Create a hosted checkout session using server-only merchant credentials.
     *
     * @return array{session_id:string,session_url:string,metadata:array<string,mixed>}
     */
    public function createSession(Payment $payment): array
    {
        $mode = $payment->mode;
        $credentials = $this->credentials($mode, false);
        $baseUrl = $mode === 'live'
            ? 'https://api.kashier.io'
            : 'https://test-api.kashier.io';

        $redirectUrl = (string) config('rento.payments.merchant_redirect_url');
        $webhookUrl = (string) config('rento.payments.webhook_url');

        if ($redirectUrl === '' || $webhookUrl === ''
            || ! str_starts_with($redirectUrl, 'https://')
            || ! str_starts_with($webhookUrl, 'https://')) {
            throw new RuntimeException('Kashier redirect and webhook URLs must be configured.');
        }

        $enabledMethods = $this->availableMethods($mode);
        $allowedMethods = $mode === 'test'
            ? ['card', 'wallet']
            : array_values(array_intersect(['wallet', 'fawry'], array_keys(array_filter($enabledMethods))));

        if ($allowedMethods === []) {
            throw new RuntimeException('Neither wallet nor Fawry is enabled for this Kashier merchant in the selected mode.');
        }

        $body = [
            'expireAt' => now()->addMinutes(20)->toIso8601String(),
            'maxFailureAttempts' => 3,
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => $payment->currency,
            'order' => $payment->merchant_order_id,
            'merchantRedirect' => urlencode($redirectUrl),
            'display' => 'ar',
            'type' => 'one-time',
            'allowedMethods' => implode(',', $allowedMethods),
            'mode' => $mode,
            'merchantId' => $credentials['merchant_id'],
            'description' => 'RENTO Student Service Fee',
            'serverWebhook' => $webhookUrl,
            'metaData' => [
                'rentoPaymentId' => (string) $payment->id,
                'rentoPurpose' => $payment->purpose,
                'rentoBookingId' => (string) $payment->booking_id,
            ],
            'customer' => [
                'email' => $payment->user?->email,
                'reference' => (string) $payment->user_id,
            ],
        ];

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(20)
            ->withHeaders([
                'Authorization' => $credentials['secret_key'],
                'api-key' => $credentials['api_key'],
            ])
            ->post($baseUrl.'/v3/payment/sessions', $body);

        if ($response->failed()) {
            throw new RuntimeException('Kashier did not accept the payment session request. HTTP '.$response->status());
        }

        $payload = $response->json();
        $sessionId = $payload['_id'] ?? null;
        $sessionUrl = $payload['sessionUrl'] ?? null;

        if (! is_string($sessionId) || $sessionId === ''
            || ! is_string($sessionUrl) || ! str_starts_with($sessionUrl, 'https://')) {
            throw new RuntimeException('Kashier returned an incomplete payment session.');
        }

        return [
            'session_id' => $sessionId,
            'session_url' => $sessionUrl,
            'metadata' => [
                'provider_status' => $payload['status'] ?? null,
                'merchant_id' => $payload['merchantId'] ?? null,
            ],
        ];
    }

    /**
     * Retrieve methods enabled for this merchant in the selected Kashier mode.
     *
     * @return array<string, bool>
     */
    public function availableMethods(string $mode): array
    {
        $credentials = $this->credentials($mode, false);
        $baseUrl = $mode === 'live'
            ? 'https://api.kashier.io'
            : 'https://test-api.kashier.io';

        $response = Http::acceptJson()
            ->timeout(15)
            ->withHeaders([
                'Authorization' => $credentials['secret_key'],
                'api-key' => $credentials['api_key'],
            ])
            ->get($baseUrl.'/v2/merchants/'.$credentials['merchant_id'].'/paymentMethods');

        if ($response->failed()) {
            throw new RuntimeException('Kashier could not return the merchant payment methods. HTTP '.$response->status());
        }

        return collect($response->json() ?? [])
            ->filter(fn ($enabled): bool => is_bool($enabled))
            ->map(fn (bool $enabled): bool => $enabled)
            ->all();
    }

    /**
     * Confirm the current state of a hosted checkout session directly with Kashier.
     *
     * @return array<string, mixed>
     */
    public function verifySession(Payment $payment): array
    {
        if (! filled($payment->provider_session_id)) {
            throw new RuntimeException('Kashier payment session ID is missing.');
        }

        $credentials = $this->credentials($payment->mode, false);
        $baseUrl = $payment->mode === 'live'
            ? 'https://api.kashier.io'
            : 'https://test-api.kashier.io';

        $response = Http::acceptJson()
            ->timeout(15)
            ->withHeaders(['Authorization' => $credentials['secret_key']])
            ->get($baseUrl.'/v3/payment/sessions/'.rawurlencode($payment->provider_session_id).'/payment');

        if ($response->failed()) {
            throw new RuntimeException('Kashier session verification failed. HTTP '.$response->status());
        }

        $payload = $response->json();
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $sessionId = $data['sessionId'] ?? $data['_id'] ?? null;
        $merchantOrderId = $data['merchantOrderId'] ?? null;
        $merchantId = $data['merchantId'] ?? null;
        $amount = $data['amount'] ?? null;
        $currency = $data['currency'] ?? null;
        $expectedMerchantId = $credentials['merchant_id'];

        if (! is_array($data)
            || ! is_string($sessionId)
            || ! hash_equals($payment->provider_session_id, $sessionId)
            || ! is_string($merchantOrderId)
            || ! hash_equals($payment->merchant_order_id, $merchantOrderId)
            || ! is_string($merchantId)
            || ! hash_equals($expectedMerchantId, $merchantId)
            || ! is_numeric($amount)
            || number_format((float) $amount, 2, '.', '') !== number_format((float) $payment->amount, 2, '.', '')
            || ! is_string($currency)
            || strtoupper($currency) !== $payment->currency) {
            throw new RuntimeException('Kashier payment session verification data does not match the RENTO payment record.');
        }

        return $data;
    }

    public function paymentApiKey(string $mode): ?string
    {
        $credentials = $this->credentials($mode, true);

        return $credentials['payment_api_key'] !== '' ? $credentials['payment_api_key'] : null;
    }

    /**
     * @return array{merchant_id:string,api_key:string,secret_key:string,payment_api_key:string}
     */
    private function credentials(string $mode, bool $requirePaymentApiKey = false): array
    {
        $prefix = $mode === 'live' ? 'live' : 'test';

        $credentials = [
            'merchant_id' => (string) config('rento.payments.merchant_id'),
            'api_key' => (string) config('rento.payments.'.$prefix.'_api_key'),
            'secret_key' => (string) config('rento.payments.'.$prefix.'_secret_key'),
            'payment_api_key' => (string) config('rento.payments.'.$prefix.'_payment_api_key'),
        ];

        foreach ($credentials as $key => $value) {
            if ($value === '' && ($key !== 'payment_api_key' || $requirePaymentApiKey)) {
                throw new RuntimeException('Kashier '.$mode.' credentials are incomplete.');
            }
        }

        return $credentials;
    }
}
