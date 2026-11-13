<?php

use App\Jobs\SendFirebaseBroadcast;
use App\Jobs\SendFcmNotification;
use App\Models\FirebaseBroadcast;
use App\Models\FirebaseIntegration;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Services\FcmDeviceTokenManager;
use App\Services\FcmSender;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    $this->adminToken = $this->admin->createToken('firebase-admin-test')->plainTextToken;
});

function adminFirebaseCredentials(): array
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    openssl_pkey_export($key, $privateKey);

    return [
        'type' => 'service_account',
        'project_id' => 'smsark-firebase-test',
        'private_key_id' => 'test-key-id',
        'private_key' => $privateKey,
        'client_email' => 'firebase-admin@smsark-firebase-test.iam.gserviceaccount.com',
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ];
}

function adminFirebaseIntegration(array $overrides = []): FirebaseIntegration
{
    $credentials = adminFirebaseCredentials();

    return FirebaseIntegration::query()->create(array_merge([
        'project_id' => $credentials['project_id'],
        'service_account_json' => json_encode($credentials, JSON_THROW_ON_ERROR),
        'is_enabled' => true,
    ], $overrides));
}

it('protects Firebase administration endpoints from guests and non-admin users', function (): void {
    $this->getJson('/api/v1/admin/firebase')->assertUnauthorized();

    $student = User::factory()->create([
        'role' => 'student',
        'status' => 'approved',
    ]);

    $this->withToken($student->createToken('student')->plainTextToken)
        ->getJson('/api/v1/admin/firebase')
        ->assertForbidden();
});

it('stores a service account encrypted and never returns its private key', function (): void {
    $credentials = adminFirebaseCredentials();
    $json = json_encode($credentials, JSON_THROW_ON_ERROR);

    $response = $this->withToken($this->adminToken)->post('/api/v1/admin/firebase/settings', [
        'enabled' => '1',
        'service_account' => UploadedFile::fake()->createWithContent('firebase-service-account.json', $json),
    ], ['Accept' => 'application/json']);

    $response->assertOk()
        ->assertJsonPath('data.project_id', 'smsark-firebase-test')
        ->assertJsonPath('data.enabled', true)
        ->assertJsonMissingPath('data.service_account_json')
        ->assertJsonMissingPath('data.private_key');

    $stored = FirebaseIntegration::query()->firstOrFail();

    expect($stored->service_account_json)->toBe($json)
        ->and($stored->getRawOriginal('service_account_json'))->not->toBe($json);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/firebase')
        ->assertOk()
        ->assertJsonPath('data.configured', true)
        ->assertJsonPath('data.service_account_email', $credentials['client_email'])
        ->assertJsonMissingPath('data.service_account_json')
        ->assertJsonMissingPath('data.private_key');
});

it('rejects invalid service account JSON without saving it', function (): void {
    $response = $this->withToken($this->adminToken)->post('/api/v1/admin/firebase/settings', [
        'enabled' => '1',
        'service_account' => UploadedFile::fake()->createWithContent('broken.json', '{invalid'),
    ], ['Accept' => 'application/json']);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('service_account');

    $this->assertDatabaseCount('firebase_integrations', 0);
});

it('tests FCM permission using validate-only and does not deliver a message', function (): void {
    adminFirebaseIntegration();

    Http::preventStrayRequests();
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'firebase-test-access-token'], 200),
        'https://fcm.googleapis.com/v1/projects/*/messages:send' => Http::response(['name' => 'projects/smsark-firebase-test/messages/test'], 200),
    ]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/firebase/test-connection')
        ->assertOk()
        ->assertJsonPath('data.connected', true)
        ->assertJsonPath('data.project_id', 'smsark-firebase-test');

    Http::assertSent(fn (Request $request): bool =>
        str_contains($request->url(), '/messages:send')
        && $request['validate_only'] === true
        && $request['message']['topic'] === 'smsark-connection-check'
        && $request['message']['notification']['title'] === 'اختبار اتصال RENTO'
        && $request['message']['notification']['body'] === 'رسالة تحقق داخلية؛ لن يتم إرسال إشعار فعلي.'
    );

    $this->assertDatabaseHas('firebase_integrations', [
        'id' => 1,
        'last_test_status' => 'connected',
    ]);
});

it('lists registered devices without exposing their FCM tokens and allows removal', function (): void {
    $user = User::factory()->create([
        'role' => 'tenant',
        'status' => 'approved',
        'email' => 'firebase-device@example.com',
    ]);
    $token = 'sensitive-fcm-device-token-for-admin-list-test';
    app(FcmDeviceTokenManager::class)->register($user, $token, 'Android device');

    $response = $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/firebase/devices')
        ->assertOk()
        ->assertJsonPath('data.0.user.email', 'firebase-device@example.com')
        ->assertJsonPath('data.0.device_name', 'Android device')
        ->assertJsonMissingPath('data.0.token');

    expect($response->getContent())->not->toContain($token);

    $device = UserFcmToken::query()->firstOrFail();

    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/admin/firebase/devices/'.$device->id)
        ->assertOk();

    $this->assertDatabaseMissing('user_fcm_tokens', ['id' => $device->id]);
});

it('lists broker devices with the owner audience and supports broker-only filtering', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $broker = User::factory()->broker()->create(['status' => 'approved']);
    $student = User::factory()->student()->create(['status' => 'approved']);

    $tokenManager = app(FcmDeviceTokenManager::class);
    $tokenManager->register($owner, 'owner-device-token-for-role-filter-test', 'Owner phone');
    $tokenManager->register($broker, 'broker-device-token-for-role-filter-test', 'Broker phone');
    $tokenManager->register($student, 'student-device-token-for-role-filter-test', 'Student phone');

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/firebase/devices?role=owner')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/firebase/devices?role=broker')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.role', 'broker');
});

it('uses RENTO branding for default device test notifications', function (): void {
    adminFirebaseIntegration();

    $recipient = User::factory()->create([
        'role' => 'tenant',
        'status' => 'approved',
    ]);
    app(FcmDeviceTokenManager::class)->register(
        $recipient,
        'rento-default-notification-test-device-token',
        'RENTO test device',
    );
    $device = UserFcmToken::query()->firstOrFail();

    Http::preventStrayRequests();
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'firebase-test-access-token'], 200),
        'https://fcm.googleapis.com/v1/projects/*/messages:send' => Http::response(['name' => 'projects/smsark-firebase-test/messages/test'], 200),
    ]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/firebase/devices/'.$device->id.'/test')
        ->assertOk();

    Http::assertSent(fn (Request $request): bool =>
        str_contains($request->url(), '/messages:send')
        && $request['message']['notification']['title'] === 'اختبار إشعارات RENTO'
    );
});

it('normalizes legacy brand text in queued FCM payloads before delivery', function (): void {
    adminFirebaseIntegration();

    $recipient = User::factory()->create([
        'role' => 'tenant',
        'status' => 'approved',
    ]);
    app(FcmDeviceTokenManager::class)->register(
        $recipient,
        'rento-legacy-fcm-payload-test-device-token',
        'Android device',
    );

    Http::preventStrayRequests();
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'firebase-test-access-token'], 200),
        'https://fcm.googleapis.com/v1/projects/*/messages:send' => Http::response(['name' => 'projects/smsark-firebase-test/messages/test'], 200),
    ]);

    app(FcmSender::class)->sendToUser($recipient, [
        'title' => 'تنبيه من سمسارك',
        'body' => 'SMS Ark و SEMSARK',
        'data' => [
            'type' => 'admin_broadcast',
            'brand' => 'سمسارك',
        ],
    ]);

    Http::assertSent(fn (Request $request): bool =>
        str_contains($request->url(), '/messages:send')
        && $request['message']['notification']['title'] === 'تنبيه من RENTO'
        && $request['message']['notification']['body'] === 'RENTO و RENTO'
        && $request['message']['data']['brand'] === 'RENTO'
    );
});

it('queues a broadcast for approved users in the selected audience', function (): void {
    adminFirebaseIntegration();
    User::factory()->count(2)->create(['role' => 'student', 'status' => 'approved']);
    User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    User::factory()->create(['role' => 'student', 'status' => 'pending']);

    Queue::fake([SendFirebaseBroadcast::class]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/firebase/broadcasts', [
            'audience' => 'student',
            'title' => 'تنبيه من سمسارك',
            'body' => 'رسالة SMS Ark لإدارة المنصة.',
        ])
        ->assertStatus(202)
        ->assertJsonPath('data.recipient_count', 2)
        ->assertJsonPath('data.status', 'queued');

    $broadcast = FirebaseBroadcast::query()->firstOrFail();

    expect($broadcast->audience)->toBe('student')
        ->and($broadcast->title)->toBe('تنبيه من RENTO')
        ->and($broadcast->body)->toBe('رسالة RENTO لإدارة المنصة.')
        ->and($broadcast->recipient_count)->toBe(2)
        ->and($broadcast->status)->toBe('queued');

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/firebase/broadcasts')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'تنبيه من RENTO')
        ->assertJsonPath('data.0.body', 'رسالة RENTO لإدارة المنصة.');

    Queue::assertPushed(SendFirebaseBroadcast::class, fn (SendFirebaseBroadcast $job): bool =>
        $job->broadcastId === $broadcast->id
    );
});


it('includes brokers in owner-targeted FCM broadcast recipient counts', function (): void {
    adminFirebaseIntegration();
    User::factory()->create(['role' => 'owner', 'status' => 'approved']);
    User::factory()->broker()->create(['status' => 'approved']);

    Queue::fake([SendFirebaseBroadcast::class]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/firebase/broadcasts', [
            'audience' => 'owner',
            'title' => 'تحديث للملاك والسماسرة',
            'body' => 'رسالة موجهة إلى حسابات إدارة العقارات.',
        ])
        ->assertStatus(202)
        ->assertJsonPath('data.recipient_count', 2);
});

it('delivers owner-audience broadcasts to both owners and brokers', function (): void {
    $owner = User::factory()->create(['role' => 'owner', 'status' => 'approved']);
    $broker = User::factory()->broker()->create(['status' => 'approved']);
    $student = User::factory()->student()->create(['status' => 'approved']);

    $broadcast = FirebaseBroadcast::query()->create([
        'created_by_admin_id' => $this->admin->id,
        'audience' => 'owner',
        'title' => 'إشعار للملاك والسماسرة',
        'body' => 'هذا الإشعار مخصص للملاك والسماسرة.',
        'recipient_count' => 2,
        'status' => 'queued',
    ]);

    Queue::fake([SendFcmNotification::class]);

    $sender = \Mockery::mock(FcmSender::class);
    $sender->shouldReceive('isConfigured')->andReturn(true);
    $this->app->instance(FcmSender::class, $sender);

    (new SendFirebaseBroadcast($broadcast->id))->handle(
        $sender,
        app(NotificationDispatcher::class),
    );

    expect($owner->notifications()->where('data->type', 'admin_broadcast')->exists())->toBeTrue()
        ->and($broker->notifications()->where('data->type', 'admin_broadcast')->exists())->toBeTrue()
        ->and($student->notifications()->where('data->type', 'admin_broadcast')->exists())->toBeFalse()
        ->and($broadcast->fresh()->processed_count)->toBe(2)
        ->and($broadcast->fresh()->status)->toBe('completed');

    Queue::assertPushed(SendFcmNotification::class, 2);
});
