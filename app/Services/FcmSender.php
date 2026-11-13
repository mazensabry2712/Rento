<?php

namespace App\Services;

use App\Models\FirebaseIntegration;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Support\RentoBrand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class FcmSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * Determine whether valid, enabled Firebase credentials are available.
     */
    public function isConfigured(): bool
    {
        $credentials = $this->credentials();
        $projectId = $credentials === null ? null : $this->projectId($credentials);

        return is_string($projectId) && $projectId !== ''
            && is_string($credentials['client_email'] ?? null)
            && is_string($credentials['private_key'] ?? null);
    }

    /**
     * Validate service-account access and FCM send permission without delivering a message.
     *
     * @return array{project_id: string, message: string}
     */
    public function testConnection(): array
    {
        $credentials = $this->credentials();
        $projectId = $credentials === null ? null : $this->projectId($credentials);

        if (! is_array($credentials) || ! is_string($projectId) || $projectId === '') {
            throw new RuntimeException('أضف ملف Firebase Service Account وفعّل الاتصال أولًا.');
        }

        $response = Http::withToken($this->accessToken($projectId, $credentials))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout((int) config('firebase.send_timeout', 10))
            ->post($this->sendUrl($projectId), [
                'validate_only' => true,
                'message' => [
                    'topic' => 'smsark-connection-check',
                    'notification' => [
                        'title' => 'RENTO connection check',
                        'body' => 'Validation only. No notification will be delivered.',
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException($this->failureMessage($response));
        }

        return [
            'project_id' => $projectId,
            'message' => 'تم التحقق من صلاحية الحساب والاتصال بخدمة FCM بنجاح دون إرسال إشعار فعلي.',
        ];
    }

    /**
     * Send a push notification to every registered device for one user.
     *
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     */
    public function sendToUser(User $user, array $payload): void
    {
        $credentials = $this->credentials();
        $projectId = $credentials === null ? null : $this->projectId($credentials);

        if (! is_array($credentials) || ! is_string($projectId) || $projectId === '') {
            return;
        }

        $tokens = UserFcmToken::query()->where('user_id', $user->id)->get();

        foreach ($tokens as $deviceToken) {
            try {
                $response = $this->sendToToken($projectId, $deviceToken->token, $payload, $credentials);

                if ($this->isUnregisteredToken($response)) {
                    $deviceToken->delete();
                } elseif (! $response->successful()) {
                    Log::warning('FCM message delivery failed.', [
                        'user_id' => $user->id,
                        'device_token_id' => $deviceToken->id,
                        'http_status' => $response->status(),
                        'fcm_status' => $response->json('error.status'),
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('FCM message delivery could not be completed.', [
                    'user_id' => $user->id,
                    'device_token_id' => $deviceToken->id,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    /**
     * Send a real test message to one device selected by an administrator.
     *
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     * @return array{message_id: string|null}
     */
    public function sendToDevice(UserFcmToken $device, array $payload): array
    {
        $credentials = $this->credentials();
        $projectId = $credentials === null ? null : $this->projectId($credentials);

        if (! is_array($credentials) || ! is_string($projectId) || $projectId === '') {
            throw new RuntimeException('اتصال Firebase غير مفعّل أو بياناته غير مكتملة.');
        }

        $response = $this->sendToToken($projectId, $device->token, $payload, $credentials);

        if ($this->isUnregisteredToken($response)) {
            $device->delete();
        }

        if (! $response->successful()) {
            throw new RuntimeException($this->failureMessage($response));
        }

        return ['message_id' => $response->json('name')];
    }

    /**
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     * @param  array<string, mixed>  $credentials
     */
    private function sendToToken(string $projectId, string $token, array $payload, array $credentials): Response
    {
        $response = $this->sendRequest($projectId, $token, $payload, $credentials);

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey($projectId, $credentials));
            $response = $this->sendRequest($projectId, $token, $payload, $credentials);
        }

        return $response;
    }

    /**
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     * @param  array<string, mixed>  $credentials
     */
    private function sendRequest(string $projectId, string $token, array $payload, array $credentials): Response
    {
        $payload['title'] = RentoBrand::text($payload['title']);
        $payload['body'] = RentoBrand::text($payload['body']);
        $payload['data'] = array_map(
            static fn (string $value): string => RentoBrand::text($value),
            $payload['data'],
        );

        return Http::withToken($this->accessToken($projectId, $credentials))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout((int) config('firebase.send_timeout', 10))
            ->post($this->sendUrl($projectId), [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $payload['title'],
                        'body' => $payload['body'],
                    ],
                    'data' => $payload['data'],
                ],
            ]);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function accessToken(string $projectId, array $credentials): string
    {
        return Cache::remember($this->cacheKey($projectId, $credentials), 3500, function () use ($credentials): string {
            $tokenUri = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
            $assertion = $this->createServiceAccountAssertion(
                (string) $credentials['client_email'],
                (string) $credentials['private_key'],
                $tokenUri,
            );

            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout((int) config('firebase.send_timeout', 10))
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            $accessToken = $response->json('access_token');

            if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
                throw new RuntimeException('تعذر الحصول على OAuth access token من Google. راجع مفتاح Service Account.');
            }

            return $accessToken;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function credentials(): ?array
    {
        $integration = FirebaseIntegration::query()->first();

        if ($integration !== null) {
            if (! $integration->is_enabled) {
                return null;
            }

            $credentials = json_decode((string) $integration->service_account_json, true);

            return is_array($credentials) ? $credentials : null;
        }

        $credentialsPath = config('firebase.credentials');

        if (! is_string($credentialsPath) || $credentialsPath === '' || ! is_file($credentialsPath)) {
            return null;
        }

        $contents = @file_get_contents($credentialsPath);
        $credentials = is_string($contents) ? json_decode($contents, true) : null;

        return is_array($credentials) ? $credentials : null;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function projectId(array $credentials): ?string
    {
        $integration = FirebaseIntegration::query()->first();

        if ($integration !== null) {
            return $integration->is_enabled ? $integration->project_id : null;
        }

        $projectId = config('firebase.project_id') ?: ($credentials['project_id'] ?? null);

        return is_string($projectId) && $projectId !== '' ? $projectId : null;
    }

    private function sendUrl(string $projectId): string
    {
        return 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send';
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function cacheKey(string $projectId, array $credentials): string
    {
        $identity = (string) ($credentials['private_key_id'] ?? $credentials['client_email'] ?? '');

        return 'smsark.firebase.access-token.'.hash('sha256', $projectId.'|'.$identity);
    }

    private function createServiceAccountAssertion(
        string $clientEmail,
        string $privateKey,
        string $tokenUri,
    ): string {
        $now = time();
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $unsignedToken = $header.'.'.$claims;
        $key = openssl_pkey_get_private($privateKey);

        if ($key === false || ! openssl_sign($unsignedToken, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('تعذر توقيع طلب OAuth بمفتاح Firebase الخاص.');
        }

        return $unsignedToken.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function isUnregisteredToken(Response $response): bool
    {
        if ($response->status() !== 404) {
            return false;
        }

        return collect($response->json('error.details', []))
            ->contains(fn (array $detail): bool => ($detail['errorCode'] ?? null) === 'UNREGISTERED');
    }

    private function failureMessage(Response $response): string
    {
        return match ($response->status()) {
            401 => 'رفضت Google بيانات المصادقة. تأكد من صلاحية Service Account ومفتاحه.',
            403 => 'حساب الخدمة لا يملك صلاحية إرسال FCM. امنحه دور Firebase Cloud Messaging API Admin أو صلاحية cloudmessaging.messages.create، وتأكد من تفعيل FCM API.',
            404 => 'لم يتم العثور على Firebase Project. راجع Project ID في Service Account.',
            default => 'رفضت خدمة FCM الطلب (HTTP '.$response->status().', '.(string) $response->json('error.status', 'UNKNOWN').').',
        };
    }
}
