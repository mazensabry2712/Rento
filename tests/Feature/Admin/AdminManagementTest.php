<?php

use App\Enums\UserRole;
use App\Models\AdminActivityLog;
use App\Models\CommissionCampaign;
use App\Models\CommissionSetting;
use App\Models\CmsContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->adminToken = $this->admin->createToken('admin-dashboard-test')->plainTextToken;
});

it('keeps all new administration endpoints protected from guests', function (): void {
    $this->getJson('/api/v1/admin/commissions')->assertUnauthorized();
    $this->getJson('/api/v1/admin/bookings')->assertUnauthorized();
    $this->getJson('/api/v1/admin/content')->assertUnauthorized();
    $this->getJson('/api/v1/admin/activity')->assertUnauthorized();
});

it('returns JSON 401 for unauthenticated API requests without an Accept JSON header', function (): void {
    $this->call('GET', '/api/v1/admin/content', server: [
        'HTTP_ACCEPT' => 'text/html',
    ])->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

it('seeds Rento launch offer with a full commission discount for everyone', function (): void {
    $response = $this->withToken($this->adminToken)->getJson('/api/v1/admin/commissions');

    $response->assertOk()
        ->assertJsonPath('data.settings.currency', 'EGP')
        ->assertJsonPath('data.settings.is_enabled', false)
        ->assertJsonPath('data.ledger_ready', false);

    $campaign = CommissionCampaign::query()->where('name', 'عرض إطلاق رينتو')->firstOrFail();

    expect((float) $campaign->discount_percentage)->toBe(100.0)
        ->and($campaign->audience)->toBe('all')
        ->and($campaign->is_active)->toBeTrue();
});

it('allows an administrator to update the Egyptian-pound commission policy', function (): void {
    $this->withToken($this->adminToken)
        ->putJson('/api/v1/admin/commissions/settings', [
            'is_enabled' => true,
            'calculation_type' => 'percentage',
            'rate' => 5,
            'basis' => 'first_month_rent',
            'frequency' => 'one_time',
            'payer' => 'owner',
            'currency' => 'EGP',
        ])
        ->assertOk()
        ->assertJsonPath('data.settings.currency', 'EGP')
        ->assertJsonPath('data.settings.is_enabled', true);

    $this->assertDatabaseHas('commission_settings', [
        'id' => 1,
        'is_enabled' => true,
        'calculation_type' => 'percentage',
        'rate' => 5,
        'currency' => 'EGP',
    ]);

    $this->assertDatabaseHas('admin_activity_logs', [
        'admin_user_id' => $this->admin->id,
        'method' => 'PUT',
        'path' => '/api/v1/admin/commissions/settings',
        'status_code' => 200,
    ]);
});

it('calculates a commission after the active launch discount without creating a payment', function (): void {
    CommissionSetting::query()->firstOrCreate(['id' => 1])->update([
        'is_enabled' => true,
        'calculation_type' => 'percentage',
        'rate' => 10,
        'basis' => 'first_month_rent',
        'frequency' => 'one_time',
        'payer' => 'owner',
        'currency' => 'EGP',
    ]);

    $response = $this->withToken($this->adminToken)->postJson('/api/v1/admin/commissions/preview', [
        'monthly_rent' => 5000,
        'duration_months' => 12,
        'role' => 'tenant',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.currency', 'EGP')
        ->assertJsonPath('data.gross_commission', 500)
        ->assertJsonPath('data.discount_percentage', 100)
        ->assertJsonPath('data.discount_amount', 500)
        ->assertJsonPath('data.net_commission', 0)
        ->assertJsonPath('data.note', 'حساب توضيحي فقط؛ لا ينشئ مطالبة أو عملية دفع.');

    $this->assertDatabaseCount('commission_entries', 0);
});

it('allows administrators to create promotional campaigns and target a user role', function (): void {
    $response = $this->withToken($this->adminToken)->postJson('/api/v1/admin/commissions/campaigns', [
        'name' => 'خصم الطلاب',
        'discount_percentage' => 70,
        'audience' => 'student',
        'is_active' => true,
        'starts_at' => now()->subMinute()->toISOString(),
        'ends_at' => now()->addDays(7)->toISOString(),
    ]);

    $response->assertCreated()->assertJsonPath('data.campaign.audience', 'student');

    $this->assertDatabaseHas('commission_campaigns', [
        'name' => 'خصم الطلاب',
        'discount_percentage' => 70,
        'audience' => 'student',
        'created_by_admin_id' => $this->admin->id,
    ]);
});

it('allows administrators to edit promotional campaigns after creation', function (): void {
    $campaign = CommissionCampaign::query()->create([
        'name' => 'خصم سابق',
        'discount_percentage' => 25,
        'audience' => 'tenant',
        'is_active' => true,
        'created_by_admin_id' => $this->admin->id,
    ]);

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/admin/commissions/campaigns/'.$campaign->id, [
            'name' => 'عرض الطلاب الجديد',
            'discount_percentage' => 65,
            'audience' => 'student',
            'is_active' => false,
            'starts_at' => now()->addDay()->toISOString(),
            'ends_at' => now()->addDays(10)->toISOString(),
        ])
        ->assertOk()
        ->assertJsonPath('data.campaign.name', 'عرض الطلاب الجديد')
        ->assertJsonPath('data.campaign.discount_percentage', '65.00')
        ->assertJsonPath('data.campaign.audience', 'student')
        ->assertJsonPath('data.campaign.is_active', false);

    $this->assertDatabaseHas('commission_campaigns', [
        'id' => $campaign->id,
        'name' => 'عرض الطلاب الجديد',
        'discount_percentage' => 65,
        'audience' => 'student',
        'is_active' => false,
    ]);
});

it('provides an admin-only booking inbox and details endpoint', function (): void {
    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/bookings')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 0);
});

it('applies owner commission campaigns to broker previews as an owner-equivalent role', function (): void {
    CommissionSetting::query()->firstOrCreate(['id' => 1])->update([
        'is_enabled' => true,
        'calculation_type' => 'percentage',
        'rate' => 10,
        'basis' => 'first_month_rent',
        'frequency' => 'one_time',
        'payer' => 'owner',
        'currency' => 'EGP',
    ]);

    $campaign = CommissionCampaign::query()->create([
        'name' => 'Owner and broker campaign',
        'discount_percentage' => 100,
        'audience' => 'owner',
        'is_active' => true,
        'created_by_admin_id' => $this->admin->id,
    ]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/commissions/preview', [
            'monthly_rent' => 5000,
            'duration_months' => 12,
            'role' => 'broker',
        ])
        ->assertOk()
        ->assertJsonPath('data.campaign.id', $campaign->id)
        ->assertJsonPath('data.discount_percentage', 100);
});

it('allows administrators to publish legal tips through the CMS API', function (): void {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/content', [
            'content_type' => 'legal_tip',
            'title' => 'راجع العقد قبل التوقيع',
            'body' => 'اقرأ جميع بنود عقد الإيجار وتأكد من وضوح الالتزامات.',
            'locale' => 'ar',
            'is_active' => true,
            'sort_order' => 1,
        ])
        ->assertCreated();

    $this->assertDatabaseHas('cms_contents', [
        'content_type' => 'legal_tip',
        'title' => 'راجع العقد قبل التوقيع',
        'locale' => 'ar',
        'is_active' => true,
        'created_by_admin_id' => $this->admin->id,
    ]);

    $this->getJson('/api/v1/content?type=legal_tip&locale=ar')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'راجع العقد قبل التوقيع');
});

it('allows administrators to upload safe CMS images to public storage', function (): void {
    Storage::fake('public');

    $response = $this->withToken($this->adminToken)
        ->post('/api/v1/admin/content/upload-image', [
            'image' => UploadedFile::fake()->image('rento-banner.jpg', 1200, 600),
        ], [
            'Accept' => 'application/json',
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['image_url']]);

    $imageUrl = $response->json('data.image_url');
    expect($imageUrl)->toContain('/storage/cms/');

    $files = Storage::disk('public')->allFiles('cms');
    expect($files)->toHaveCount(1);
    Storage::disk('public')->assertExists($files[0]);
});

it('allows administrators to create amenities', function (): void {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/amenities', [
            'name_ar' => 'واي فاي',
            'name_en' => 'Wi-Fi',
            'icon' => 'wifi',
            'is_active' => true,
        ])
        ->assertCreated();

    $this->assertDatabaseHas('amenities', [
        'name_ar' => 'واي فاي',
        'name_en' => 'Wi-Fi',
        'is_active' => true,
    ]);
});
