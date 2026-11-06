<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFcmToken;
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
     * Send one notification payload to every registered device for the user.
     *
     * Missing credentials intentionally disable push delivery without affecting
     * database notifications or the API operation that created them.
     *
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     */
    public function isConfigured(): bool
    {
        $projectId = config('firebase.project_id');
        $credentialsPath = config('firebase.credentials');

        return is_string($projectId) && $projectId !== ''
            && is_string($credentialsPath) && $credentialsPath !== ''
            && is_file($credentialsPath);
    }

    public function sendToUser(User $user, array $payload): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $projectId = (string) config('firebase.project_id');

        $tokens = UserFcmToken::query()->where('user_id', $user->id)->get();

        foreach ($tokens as $deviceToken) {
            try {
                $response = $this->sendToToken($projectId, $deviceToken->token, $payload);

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
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     */
    private function sendToToken(string $projectId, string $token, array $payload): Response
    {
        $response = $this->sendRequest($projectId, $token, $payload);

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey($projectId));
            $response = $this->sendRequest($projectId, $token, $payload);
        }

        return $response;
    }

    /**
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     */
    private function sendRequest(string $projectId, string $token, array $payload): Response
    {
        return Http::withToken($this->accessToken($projectId))
            ->acceptJson()
            ->timeout((int) config('firebase.send_timeout', 10))
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send', [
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

    private function accessToken(string $projectId): string
    {
        return Cache::remember($this->cacheKey($projectId), 3500, function () use ($projectId): string {
            $credentialsPath = (string) config('firebase.credentials');
            $contents = @file_get_contents($credentialsPath);
            $credentials = is_string($contents) ? json_decode($contents, true) : null;

            if (! is_array($credentials)
                || ! isset($credentials['client_email'], $credentials['private_key'])) {
                throw new RuntimeException('Firebase service account credentials are invalid.');
            }

            $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $assertion = $this->createServiceAccountAssertion(
                (string) $credentials['client_email'],
                (string) $credentials['private_key'],
                (string) $tokenUri,
            );

            $response = Http::asForm()
                ->acceptJson()
                ->timeout((int) config('firebase.send_timeout', 10))
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            $accessToken = $response->json('access_token');

            if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
                throw new RuntimeException('Google OAuth could not issue an FCM access token.');
            }

            return $accessToken;
        });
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
            throw new RuntimeException('Firebase service account private key could not sign an OAuth assertion.');
        }

        return $unsignedToken.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function cacheKey(string $projectId): string
    {
        return 'smsark.firebase.access-token.'.hash('sha256', $projectId);
    }

    private function isUnregisteredToken(Response $response): bool
    {
        if ($response->status() !== 404) {
            return false;
        }

        return collect($response->json('error.details', []))
            ->contains(fn (array $detail): bool => ($detail['errorCode'] ?? null) === 'UNREGISTERED');
    }
}
