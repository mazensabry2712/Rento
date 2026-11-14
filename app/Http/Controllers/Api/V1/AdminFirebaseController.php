<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Jobs\SendFirebaseBroadcast;
use App\Models\FirebaseBroadcast;
use App\Models\FirebaseIntegration;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Services\FcmSender;
use App\Support\RentoBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AdminFirebaseController extends Controller
{
    public function index(FcmSender $sender): JsonResponse
    {
        $integration = FirebaseIntegration::query()->first();
        $credentials = $this->credentialsSummary($integration);
        $enabled = $integration?->is_enabled ?? $sender->isConfigured();

        return response()->json([
            'success' => true,
            'data' => [
                'configured' => $sender->isConfigured(),
                'enabled' => $enabled,
                'credentials_stored' => $integration !== null,
                'project_id' => $integration?->project_id ?? config('firebase.project_id') ?? ($credentials['project_id'] ?? null),
                'service_account_email' => $credentials['client_email'] ?? null,
                'last_tested_at' => $integration?->last_tested_at?->toISOString(),
                'last_test_status' => $integration?->last_test_status,
                'last_test_message' => $integration?->last_test_message,
                'devices_count' => UserFcmToken::query()->count(),
                'active_devices_count' => UserFcmToken::query()
                    ->where('last_used_at', '>=', now()->subDays(30))
                    ->count(),
                'users_with_devices_count' => UserFcmToken::query()->distinct('user_id')->count('user_id'),
                'queue_connection' => config('queue.default'),
                'pending_queue_jobs' => $this->pendingQueueJobsCount(),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $request->validate([
            'service_account' => ['sometimes', 'file', 'max:64', 'extensions:json'],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        $integration = FirebaseIntegration::query()->firstOrNew(['id' => 1]);
        $uploadedNewCredentials = false;

        if ($request->hasFile('service_account')) {
            $realPath = $request->file('service_account')->getRealPath();
            $fileContents = is_string($realPath) ? file_get_contents($realPath) : false;

            if (! is_string($fileContents)) {
                throw ValidationException::withMessages([
                    'service_account' => ['تعذر قراءة ملف Service Account المرفوع.'],
                ]);
            }

            $credentials = $this->validatedServiceAccount($fileContents);

            $integration->project_id = $credentials['project_id'];
            $integration->service_account_json = json_encode($credentials, JSON_THROW_ON_ERROR);
            $integration->last_tested_at = null;
            $integration->last_test_status = null;
            $integration->last_test_message = null;
            $uploadedNewCredentials = true;
        }

        if (! $integration->exists && ! $uploadedNewCredentials) {
            throw ValidationException::withMessages([
                'service_account' => ['ارفع ملف Service Account JSON قبل تفعيل Firebase.'],
            ]);
        }

        if ($request->has('enabled')) {
            $integration->is_enabled = $request->boolean('enabled');
        } elseif ($uploadedNewCredentials) {
            $integration->is_enabled = true;
        }

        if ($integration->is_enabled && blank($integration->service_account_json)) {
            throw ValidationException::withMessages([
                'service_account' => ['لا يمكن تفعيل Firebase بدون بيانات Service Account.'],
            ]);
        }

        $integration->updated_by_admin_id = $request->user()->id;
        $integration->save();

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ إعدادات Firebase.',
            'data' => [
                'project_id' => $integration->project_id,
                'service_account_email' => $this->credentialsSummary($integration)['client_email'] ?? null,
                'enabled' => $integration->is_enabled,
                'credentials_stored' => true,
            ],
        ]);
    }

    public function testConnection(Request $request, FcmSender $sender): JsonResponse
    {
        $integration = FirebaseIntegration::query()->first();

        try {
            $result = $sender->testConnection();

            $integration?->update([
                'last_tested_at' => now(),
                'last_test_status' => 'connected',
                'last_test_message' => $result['message'],
            ]);

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'connected' => true,
                    'project_id' => $result['project_id'],
                    'tested_at' => now()->toISOString(),
                ],
            ]);
        } catch (Throwable $exception) {
            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'تعذر اختبار الاتصال بخدمة Firebase. راجع إعدادات الخدمة وسجل النظام.';

            $integration?->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => $message,
            ]);

            return response()->json([
                'success' => false,
                'message' => $message,
                'data' => ['connected' => false],
            ], 422);
        }
    }

    public function devices(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', Rule::in(['student', 'tenant', ...UserRole::propertyManagerValues()])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $devices = UserFcmToken::query()
            ->with('user:id,full_name,email,role')
            ->whereHas('user', fn ($query) => $query->whereIn('role', ['student', 'tenant', ...UserRole::propertyManagerValues()]))
            ->when(isset($validated['role']), function ($query) use ($validated): void {
                $roles = $validated['role'] === 'owner'
                    ? UserRole::propertyManagerValues()
                    : [$validated['role']];

                $query->whereHas('user', fn ($userQuery) => $userQuery->whereIn('role', $roles));
            })
            ->when(isset($validated['search']), function ($query) use ($validated): void {
                $search = $validated['search'];
                $query->where(function ($deviceQuery) use ($search): void {
                    $deviceQuery->where('device_name', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn ($userQuery) => $userQuery
                            ->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%'));
                });
            })
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $devices->getCollection()->map(fn (UserFcmToken $device): array => [
                'id' => $device->id,
                'device_name' => $device->device_name,
                'last_used_at' => $device->last_used_at?->toISOString(),
                'created_at' => $device->created_at?->toISOString(),
                'user' => $device->user === null ? null : [
                    'id' => $device->user->id,
                    'full_name' => $device->user->full_name,
                    'email' => $device->user->email,
                    'role' => $device->user->role->value,
                ],
            ]),
            'meta' => [
                'current_page' => $devices->currentPage(),
                'last_page' => $devices->lastPage(),
                'per_page' => $devices->perPage(),
                'total' => $devices->total(),
            ],
        ]);
    }

    public function destroyDevice(UserFcmToken $device): JsonResponse
    {
        $device->delete();

        return response()->json([
            'success' => true,
            'message' => 'تم إزالة الجهاز من قائمة إشعارات FCM.',
        ]);
    }

    public function testDevice(Request $request, UserFcmToken $device, FcmSender $sender): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:120'],
            'body' => ['sometimes', 'string', 'max:500'],
        ]);

        try {
            $result = $sender->sendToDevice($device, [
                'title' => RentoBrand::text($validated['title'] ?? 'اختبار إشعارات RENTO'),
                'body' => RentoBrand::text($validated['body'] ?? 'تم إعداد إشعارات التطبيق بنجاح.'),
                'data' => ['type' => 'admin_fcm_test'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إرسال إشعار الاختبار إلى الجهاز.',
                'data' => $result,
            ]);
        } catch (Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'تعذر إرسال إشعار الاختبار.',
            ], 422);
        }
    }

    public function broadcasts(): JsonResponse
    {
        $broadcasts = FirebaseBroadcast::query()
            ->with('creator:id,full_name')
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $broadcasts->getCollection()->map(fn (FirebaseBroadcast $broadcast): array => [
                'id' => $broadcast->id,
                'title' => RentoBrand::text($broadcast->title),
                'body' => RentoBrand::text($broadcast->body),
                'audience' => $broadcast->audience,
                'recipient_count' => $broadcast->recipient_count,
                'processed_count' => $broadcast->processed_count,
                'status' => $broadcast->status,
                'created_by' => $broadcast->creator?->full_name,
                'created_at' => $broadcast->created_at?->toISOString(),
                'completed_at' => $broadcast->completed_at?->toISOString(),
            ]),
            'meta' => [
                'current_page' => $broadcasts->currentPage(),
                'last_page' => $broadcasts->lastPage(),
                'total' => $broadcasts->total(),
            ],
        ]);
    }

    public function sendBroadcast(Request $request, FcmSender $sender): JsonResponse
    {
        $validated = $request->validate([
            'audience' => ['required', Rule::in(['all', 'student', 'tenant', 'owner'])],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
        ]);

        if (! $sender->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'فعّل اتصال Firebase واختبره قبل إرسال الإشعارات.',
            ], 422);
        }

        $recipients = User::query()
            ->whereIn('role', ['student', 'tenant', ...UserRole::propertyManagerValues()])
            ->where('status', 'approved')
            ->when($validated['audience'] !== 'all', function ($query) use ($validated): void {
                $roles = $validated['audience'] === 'owner'
                    ? UserRole::propertyManagerValues()
                    : [$validated['audience']];

                $query->whereIn('role', $roles);
            })
            ->count();

        if ($recipients === 0) {
            return response()->json([
                'success' => false,
                'message' => 'لا يوجد مستخدمون معتمدون ضمن الفئة المحددة.',
            ], 422);
        }

        $broadcast = FirebaseBroadcast::query()->create([
            'created_by_admin_id' => $request->user()->id,
            'audience' => $validated['audience'],
            'title' => RentoBrand::text($validated['title']),
            'body' => RentoBrand::text($validated['body']),
            'recipient_count' => $recipients,
            'status' => 'queued',
        ]);

        SendFirebaseBroadcast::dispatch($broadcast->id);

        return response()->json([
            'success' => true,
            'message' => 'تمت إضافة الإشعار إلى قائمة الإرسال.',
            'data' => [
                'broadcast_id' => $broadcast->id,
                'recipient_count' => $recipients,
                'status' => $broadcast->status,
            ],
        ], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedServiceAccount(string $contents): array
    {
        try {
            $credentials = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'service_account' => ['ملف JSON غير صالح أو تالف.'],
            ]);
        }

        if (! is_array($credentials)) {
            throw ValidationException::withMessages([
                'service_account' => ['ملف Service Account يجب أن يحتوي على JSON object صالح.'],
            ]);
        }

        $validated = Validator::make($credentials, [
            'type' => ['required', Rule::in(['service_account'])],
            'project_id' => ['required', 'string', 'max:160'],
            'private_key' => ['required', 'string', 'min:100'],
            'private_key_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'client_email' => ['required', 'email', 'max:255'],
            'token_uri' => ['required', Rule::in(['https://oauth2.googleapis.com/token'])],
        ])->validate();

        if (openssl_pkey_get_private($validated['private_key']) === false) {
            throw ValidationException::withMessages([
                'service_account' => ['المفتاح الخاص داخل ملف Service Account غير صالح.'],
            ]);
        }

        return $credentials;
    }

    /**
     * @return array<string, mixed>
     */
    private function credentialsSummary(?FirebaseIntegration $integration): array
    {
        if ($integration !== null) {
            $credentials = json_decode((string) $integration->service_account_json, true);

            return is_array($credentials) ? $credentials : [];
        }

        $path = config('firebase.credentials');
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return [];
        }

        $credentials = json_decode((string) @file_get_contents($path), true);

        return is_array($credentials) ? $credentials : [];
    }

    private function pendingQueueJobsCount(): ?int
    {
        $connection = config('queue.default');

        if ($connection !== 'database') {
            return null;
        }

        try {
            $table = config('queue.connections.database.table', 'jobs');

            return (int) DB::table($table)->count();
        } catch (Throwable) {
            return null;
        }
    }
}
