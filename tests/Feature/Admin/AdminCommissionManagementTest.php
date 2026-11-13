<?php

use App\Models\CommissionCampaign;
use App\Models\CommissionEntry;
use App\Models\CommissionSetting;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminCommissionManagementToken(): string
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    return $admin->createToken('admin-commission-management')->plainTextToken;
}

function adminCommissionManagementCampaign(User $admin, array $overrides = []): CommissionCampaign
{
    return CommissionCampaign::query()->create(array_merge([
        'name' => 'Campaign for commission tests',
        'discount_percentage' => 25,
        'audience' => 'all',
        'is_active' => true,
        'created_by_admin_id' => $admin->id,
    ], $overrides));
}

function adminCommissionManagementEntry(array $overrides = []): CommissionEntry
{
    return CommissionEntry::query()->create(array_merge([
        'rent_amount' => 5000,
        'commission_base' => 5000,
        'commission_rate' => 10,
        'gross_amount' => 500,
        'discount_percentage' => 0,
        'discount_amount' => 0,
        'net_amount' => 500,
        'currency' => 'EGP',
        'status' => 'estimated',
    ], $overrides));
}

it('summarizes estimates, due amounts and paid amounts without treating estimates as outstanding', function (): void {
    adminCommissionManagementEntry([
        'gross_amount' => 200,
        'discount_amount' => 50,
        'net_amount' => 150,
        'status' => 'estimated',
    ]);
    adminCommissionManagementEntry([
        'gross_amount' => 300,
        'discount_amount' => 30,
        'net_amount' => 270,
        'status' => 'due',
    ]);
    adminCommissionManagementEntry([
        'gross_amount' => 400,
        'discount_amount' => 40,
        'net_amount' => 360,
        'status' => 'paid',
    ]);
    adminCommissionManagementEntry([
        'gross_amount' => 100,
        'discount_amount' => 100,
        'net_amount' => 0,
        'status' => 'waived',
    ]);

    $this->withToken(adminCommissionManagementToken())
        ->getJson('/api/v1/admin/commissions')
        ->assertOk()
        ->assertJsonPath('data.ledger_ready', false)
        ->assertJsonPath('data.summary.records', 4)
        ->assertJsonPath('data.summary.estimated_records', 1)
        ->assertJsonPath('data.summary.due_records', 1)
        ->assertJsonPath('data.summary.paid_records', 1)
        ->assertJsonPath('data.summary.waived_records', 1)
        ->assertJsonPath('data.summary.gross_amount', 1000)
        ->assertJsonPath('data.summary.discount_amount', 220)
        ->assertJsonPath('data.summary.net_amount', 780)
        ->assertJsonPath('data.summary.estimated_amount', 150)
        ->assertJsonPath('data.summary.due_amount', 270)
        ->assertJsonPath('data.summary.paid_amount', 360)
        ->assertJsonPath('data.summary.outstanding_amount', 270);
});

it('filters and paginates promotional campaigns independently of the ledger', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    foreach (range(1, 21) as $number) {
        adminCommissionManagementCampaign($admin, [
            'name' => 'Campus discount '.$number,
            'audience' => 'student',
            'is_active' => true,
        ]);
    }

    adminCommissionManagementCampaign($admin, [
        'name' => 'Inactive campus offer',
        'audience' => 'student',
        'is_active' => false,
    ]);

    $this->withToken($admin->createToken('campaign-pagination')->plainTextToken)
        ->getJson('/api/v1/admin/commissions?'.http_build_query([
            'campaign_search' => 'Campus',
            'campaign_status' => 'active',
            'campaign_page' => 2,
        ]))
        ->assertOk()
        ->assertJsonPath('data.campaigns.current_page', 2)
        ->assertJsonPath('data.campaigns.last_page', 2)
        ->assertJsonPath('data.campaigns.total', 21)
        ->assertJsonPath('data.campaigns.data.0.audience', 'student');
});

it('filters commission ledger entries by status, search and date range', function (): void {
    $owner = User::factory()->owner()->create();
    $payer = User::factory()->create([
        'role' => 'tenant',
        'full_name' => 'Ledger Search Payer',
        'email' => 'ledger-search@example.test',
        'phone' => '+201011122233',
    ]);
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Ledger Search Apartment',
    ]);

    $matching = adminCommissionManagementEntry([
        'property_id' => $property->id,
        'payer_user_id' => $payer->id,
        'status' => 'due',
        'created_at' => now()->subDays(2),
    ]);
    adminCommissionManagementEntry([
        'status' => 'paid',
        'created_at' => now()->subDay(),
    ]);

    $this->withToken(adminCommissionManagementToken())
        ->getJson('/api/v1/admin/commissions/entries?'.http_build_query([
            'status' => 'due',
            'search' => 'ledger-search@example.test',
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->toDateString(),
        ]))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $matching->id)
        ->assertJsonPath('data.data.0.property_title', 'Ledger Search Apartment')
        ->assertJsonPath('data.data.0.property_code', $property->code)
        ->assertJsonPath('data.data.0.payer_name', 'Ledger Search Payer')
        ->assertJsonPath('data.data.0.payer_phone', '+201011122233');
});

it('rejects invalid ledger filters and reversed date ranges', function (): void {
    $token = adminCommissionManagementToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/commissions/entries?status=unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/commissions/entries?from=2026-11-14&to=2026-11-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->withToken($token)
        ->getJson('/api/v1/admin/commissions?campaign_status=deleted')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('campaign_status');
});

it('validates an effective campaign date range during partial updates', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);
    $campaign = adminCommissionManagementCampaign($admin, [
        'starts_at' => now()->addDays(5),
        'ends_at' => now()->addDays(10),
    ]);

    $this->withToken($admin->createToken('campaign-date-validation')->plainTextToken)
        ->patchJson('/api/v1/admin/commissions/campaigns/'.$campaign->id, [
            'ends_at' => now()->addDay()->toISOString(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ends_at');

    expect($campaign->fresh()->ends_at->toDateString())->toBe(now()->addDays(10)->toDateString());
});

it('calculates one-time commission on the full contract value and leaves the ledger untouched', function (): void {
    CommissionCampaign::query()->update(['is_active' => false]);

    CommissionSetting::query()->firstOrCreate(['id' => 1])->update([
        'is_enabled' => true,
        'calculation_type' => 'percentage',
        'rate' => 10,
        'basis' => 'contract_value',
        'frequency' => 'one_time',
        'payer' => 'owner',
        'currency' => 'EGP',
    ]);

    $this->withToken(adminCommissionManagementToken())
        ->postJson('/api/v1/admin/commissions/preview', [
            'monthly_rent' => 1000,
            'duration_months' => 6,
            'role' => 'tenant',
        ])
        ->assertOk()
        ->assertJsonPath('data.commission_base', 6000)
        ->assertJsonPath('data.calculation_units', 1)
        ->assertJsonPath('data.gross_commission', 600)
        ->assertJsonPath('data.discount_percentage', 0)
        ->assertJsonPath('data.net_commission', 600);

    $this->assertDatabaseCount('commission_entries', 0);
});

it('calculates monthly commission once per rental month and never creates entries from preview', function (): void {
    CommissionCampaign::query()->update(['is_active' => false]);

    CommissionSetting::query()->firstOrCreate(['id' => 1])->update([
        'is_enabled' => true,
        'calculation_type' => 'percentage',
        'rate' => 5,
        'basis' => 'first_month_rent',
        'frequency' => 'monthly',
        'payer' => 'split',
        'currency' => 'EGP',
    ]);

    $this->withToken(adminCommissionManagementToken())
        ->postJson('/api/v1/admin/commissions/preview', [
            'monthly_rent' => 2000,
            'duration_months' => 3,
            'role' => 'student',
        ])
        ->assertOk()
        ->assertJsonPath('data.commission_base', 2000)
        ->assertJsonPath('data.calculation_units', 3)
        ->assertJsonPath('data.gross_commission', 300)
        ->assertJsonPath('data.payer', 'split');

    $this->assertDatabaseCount('commission_entries', 0);
});

it('keeps commission settings and ledger endpoints administrator-only', function (): void {
    $this->getJson('/api/v1/admin/commissions')->assertUnauthorized();
    $this->getJson('/api/v1/admin/commissions/entries')->assertUnauthorized();

    $owner = User::factory()->owner()->create([
        'status' => 'approved',
    ]);
    $token = $owner->createToken('non-admin-commission-access')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/admin/commissions')
        ->assertForbidden();

    $this->withToken($token)
        ->getJson('/api/v1/admin/commissions/entries')
        ->assertForbidden();
});
