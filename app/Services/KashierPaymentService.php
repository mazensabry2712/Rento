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
        $credentials = $this->credentials($mode);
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

        $body = [
            'expireAt' => now()->addMinutes(20)->toIso8601String(),
            'maxFailureAttempts' => 3,
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => $payment->currency,
            'order' => $payment->merchant_order_id,
            'merchantRedirect' => rawurlencode($redirectUrl),
            'display' => 'ar',
            'type' => 'one-time',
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
        $credentials = $this->credentials($mode);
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

    public function paymentApiKey(string $mode): ?string
    {
        $credentials = $this->credentials($mode);

        return $credentials['payment_api_key'] !== '' ? $credentials['payment_api_key'] : null;
    }

    /**
     * @return array{merchant_id:string,api_key:string,secret_key:string,payment_api_key:string}
     */
    private function credentials(string $mode): array
    {
        $prefix = $mode === 'live' ? 'live' : 'test';

        $credentials = [
            'merchant_id' => (string) config('rento.payments.merchant_id'),
            'api_key' => (string) config('rento.payments.'.$prefix.'_api_key'),
            'secret_key' => (string) config('rento.payments.'.$prefix.'_secret_key'),
            'payment_api_key' => (string) config('rento.payments.'.$prefix.'_payment_api_key'),
        ];

        foreach ($credentials as $value) {
            if ($value === '') {
                throw new RuntimeException('Kashier '.$mode.' credentials are incomplete.');
            }
        }

        return $credentials;
    }
}
