<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleIdTokenVerifier
{
    /**
     * Verify the Google JWT signature and all security-relevant claims.
     *
     * The public X.509 certificates are fetched from Google's published endpoint
     * and cached for one hour. No third-party Composer package is required.
     *
     * @return array{sub:string,email:string,full_name:string}
     */
    public function verify(string $idToken, string $expectedAudience): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Google ID token has an invalid JWT structure.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = $this->decodeJson($encodedHeader);
        $claims = $this->decodeJson($encodedPayload);

        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null)) {
            throw new RuntimeException('Google ID token uses an unsupported signing algorithm.');
        }

        $certificates = Cache::remember('google.oauth2.public-certificates', now()->addHour(), function (): array {
            $response = Http::acceptJson()->timeout(10)->get('https://www.googleapis.com/oauth2/v1/certs');

            if ($response->failed() || ! is_array($response->json())) {
                throw new RuntimeException('Google public signing certificates are unavailable.');
            }

            return $response->json();
        });

        $certificate = $certificates[$header['kid']] ?? null;
        if (! is_string($certificate) || $certificate === '') {
            Cache::forget('google.oauth2.public-certificates');
            $certificates = Cache::remember('google.oauth2.public-certificates', now()->addHour(), function (): array {
                $response = Http::acceptJson()->timeout(10)->get('https://www.googleapis.com/oauth2/v1/certs');

                if ($response->failed() || ! is_array($response->json())) {
                    throw new RuntimeException('Google public signing certificates are unavailable.');
                }

                return $response->json();
            });
            $certificate = $certificates[$header['kid']] ?? null;
        }

        if (! is_string($certificate) || $certificate === '') {
            throw new RuntimeException('Google signing certificate could not be found for this token.');
        }

        $signature = $this->base64UrlDecode($encodedSignature);
        $signedContent = $encodedHeader.'.'.$encodedPayload;

        if (openssl_verify($signedContent, $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Google ID token signature is invalid.');
        }

        $issuer = $claims['iss'] ?? null;
        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];
        $now = time();
        $expiresAt = filter_var($claims['exp'] ?? null, FILTER_VALIDATE_INT);
        $issuedAt = filter_var($claims['iat'] ?? null, FILTER_VALIDATE_INT);
        $email = $claims['email'] ?? null;
        $subject = $claims['sub'] ?? null;
        $emailVerified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)
            || ! in_array($expectedAudience, $audiences, true)
            || ($claims['azp'] ?? $expectedAudience) !== $expectedAudience
            || ! is_int($expiresAt)
            || $expiresAt <= $now
            || ! is_int($issuedAt)
            || $issuedAt > $now + 60
            || ! is_string($subject)
            || $subject === ''
            || ! is_string($email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! $emailVerified) {
            throw new RuntimeException('Google ID token claims are invalid or expired.');
        }

        return [
            'sub' => $subject,
            'email' => mb_strtolower($email),
            'full_name' => trim((string) ($claims['name'] ?? $claims['given_name'] ?? 'RENTO User')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $value): array
    {
        $decoded = json_decode($this->base64UrlDecode($value), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Google ID token contains invalid JSON.');
        }

        return $decoded;
    }

    private function base64UrlDecode(string $value): string
    {
        $padding = strlen($value) % 4;
        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if (! is_string($decoded)) {
            throw new RuntimeException('Google ID token contains invalid base64url data.');
        }

        return $decoded;
    }
}
