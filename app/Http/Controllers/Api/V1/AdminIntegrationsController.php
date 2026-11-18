<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoogleAuthIntegration;
use App\Services\KashierPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class AdminIntegrationsController extends Controller
{
    public function index(): JsonResponse
    {
        $google = GoogleAuthIntegration::query()->first();
        $environmentClientId = (string) config('services.google.client_id');
        $clientId = $google?->client_id ?? $environmentClientId;
        $enabled = $google?->is_enabled ?? filled($clientId);

        $mode = config('rento.payments.mode') === 'live' ? 'live' : 'test';
        $merchantConfigured = filled(config('rento.payments.merchant_id'));
        $apiKeyConfigured = filled(config('rento.payments.'.$mode.'_api_key'));
        $secretKeyConfigured = filled(config('rento.payments.'.$mode.'_secret_key'));
        $paymentApiKeyConfigured = filled(config('rento.payments.'.$mode.'_payment_api_key'));
        $checkoutCredentialsReady = $merchantConfigured && $apiKeyConfigured && $secretKeyConfigured;

        return response()->json([
            'success' => true,
            'data' => [
                'google' => [
                    'configured' => filled($clientId),
                    'enabled' => (bool) $enabled,
                    'client_id' => filled($clientId) ? $clientId : null,
                    'source' => $google !== null ? 'admin_panel' : (filled($environmentClientId) ? 'environment' : null),
                    'last_tested_at' => $google?->last_tested_at?->toISOString(),
                    'last_test_status' => $google?->last_test_status,
                    'last_test_message' => $google?->last_test_message,
                ],
                'kashier' => [
                    'mode' => $mode,
                    'merchant_configured' => $merchantConfigured,
                    'api_key_configured' => $apiKeyConfigured,
                    'secret_key_configured' => $secretKeyConfigured,
                    'payment_api_key_configured' => $paymentApiKeyConfigured,
                    'checkout_credentials_ready' => $checkoutCredentialsReady,
                    'credentials_complete' => $checkoutCredentialsReady && $paymentApiKeyConfigured,
                    'webhook_configured' => filled(config('rento.payments.webhook_url')),
                    'redirect_configured' => filled(config('rento.payments.merchant_redirect_url')),
                    'student_fee_enabled' => (bool) config('rento.payments.student_fee_enabled'),
                ],
            ],
        ]);
    }

    public function updateGoogle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => [
                'required',
                'string',
                'max:255',
                'regex:/\A[A-Za-z0-9._-]+\.apps\.googleusercontent\.com\z/',
            ],
            'enabled' => ['required', 'boolean'],
        ]);

        $integration = GoogleAuthIntegration::query()->first() ?? new GoogleAuthIntegration();
        $integration->client_id = $validated['client_id'];
        $integration->is_enabled = $request->boolean('enabled');
        $integration->last_tested_at = null;
        $integration->last_test_status = null;
        $integration->last_test_message = null;
        $integration->updated_by_admin_id = $request->user()->id;
        $integration->save();

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ إعدادات Google Sign-In.',
            'data' => ['google' => $this->googleStatus($integration)],
        ]);
    }

    public function testGoogleConnection(Request $request): JsonResponse
    {
        $integration = GoogleAuthIntegration::query()->first();
        $clientId = $integration?->client_id ?? (string) config('services.google.client_id');

        if (! filled($clientId)) {
            return response()->json([
                'success' => false,
                'message' => 'أدخل Web OAuth Client ID واحفظه قبل اختبار اتصال Google.',
                'data' => ['connected' => false],
            ], 422);
        }

        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v1/certs');

            if ($response->failed() || ! is_array($response->json()) || $response->json() === []) {
                throw new RuntimeException('Google signing certificates are unavailable.');
            }

            $message = 'تم الوصول إلى شهادات Google بنجاح. هذا الاختبار لا يتحقق من صلاحية Client ID أو إعدادات Android SHA-1.';
            $status = 'connected';
            $httpStatus = 200;
        } catch (Throwable $exception) {
            report($exception);
            $message = 'تعذر الوصول إلى شهادات Google. راجع اتصال الخادم بالإنترنت وسجل النظام.';
            $status = 'failed';
            $httpStatus = 422;
        }

        $integration ??= new GoogleAuthIntegration([
            'client_id' => $clientId,
            'is_enabled' => true,
        ]);
        $integration->last_tested_at = now();
        $integration->last_test_status = $status;
        $integration->last_test_message = $message;
        $integration->updated_by_admin_id = $request->user()->id;
        $integration->save();

        return response()->json([
            'success' => $status === 'connected',
            'message' => $message,
            'data' => [
                'connected' => $status === 'connected',
                'tested_at' => now()->toISOString(),
            ],
        ], $httpStatus);
    }

    public function testKashierConnection(KashierPaymentService $kashier): JsonResponse
    {
        $mode = config('rento.payments.mode') === 'live' ? 'live' : 'test';

        try {
            $methods = $kashier->availableMethods($mode);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'تعذر الاتصال بـ Kashier. تحقق من بيانات التاجر ومفاتيح بيئة '.$mode.'.',
                'data' => [
                    'connected' => false,
                    'mode' => $mode,
                ],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم الاتصال بـ Kashier وجلب وسائل الدفع المفعّلة للتاجر.',
            'data' => [
                'connected' => true,
                'mode' => $mode,
                'available_methods' => $methods,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function googleStatus(GoogleAuthIntegration $integration): array
    {
        return [
            'configured' => filled($integration->client_id),
            'enabled' => $integration->is_enabled,
            'client_id' => $integration->client_id,
            'source' => 'admin_panel',
            'last_tested_at' => $integration->last_tested_at?->toISOString(),
            'last_test_status' => $integration->last_test_status,
            'last_test_message' => $integration->last_test_message,
        ];
    }
}
