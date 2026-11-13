<?php

use App\Enums\UserRole;
use App\Models\CmsContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->adminToken = $this->admin->createToken('admin-content-test')->plainTextToken;
});

it('searches CMS content by title, body, or numeric content ID and returns filtered summaries', function (): void {
    $matching = CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'إعلان سكن جديد',
        'body' => 'تفاصيل حول الأمان والخدمات المتاحة.',
        'locale' => 'ar',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'Summer housing offer',
        'body' => 'Find your next home.',
        'locale' => 'en',
        'is_active' => false,
        'sort_order' => 2,
    ]);

    CmsContent::query()->create([
        'content_type' => 'legal_tip',
        'title' => 'راجع عقد الإيجار',
        'body' => 'تأكد من بيانات المالك.',
        'locale' => 'ar',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/content?type=ad&locale=ar&search=الأمان')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('summary.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/content?type=ad&locale=ar&search='.$matching->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);
});

it('filters CMS content by its effective publication state and reports summary counts', function (): void {
    $now = now()->startOfMinute();
    $this->travelTo($now);

    $published = CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'منشور الآن',
        'locale' => 'ar',
        'is_active' => true,
        'starts_at' => $now->copy()->subHour(),
        'ends_at' => $now->copy()->addHour(),
    ]);

    $scheduled = CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'سيُنشر لاحقًا',
        'locale' => 'ar',
        'is_active' => true,
        'starts_at' => $now->copy()->addDay(),
    ]);

    CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'انتهى موعده',
        'locale' => 'ar',
        'is_active' => true,
        'ends_at' => $now->copy()->subSecond(),
    ]);

    CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'متوقف',
        'locale' => 'ar',
        'is_active' => false,
    ]);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/content?type=ad&locale=ar&status=published')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $published->id)
        ->assertJsonPath('summary.total', 4)
        ->assertJsonPath('summary.published', 1)
        ->assertJsonPath('summary.scheduled', 1)
        ->assertJsonPath('summary.expired', 1)
        ->assertJsonPath('summary.inactive', 1);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/content?type=ad&locale=ar&status=scheduled')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $scheduled->id);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/content?type=ad&locale=ar&status=expired')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('validates the effective date range when only one publication date is updated', function (): void {
    $startsAt = now()->addDays(5)->startOfMinute();
    $endsAt = now()->addDays(10)->startOfMinute();

    $content = CmsContent::query()->create([
        'content_type' => 'ad',
        'title' => 'محتوى مجدول',
        'locale' => 'ar',
        'is_active' => true,
        'starts_at' => $startsAt,
        'ends_at' => $endsAt,
    ]);

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/admin/content/'.$content->id, [
            'ends_at' => now()->addDays(4)->toISOString(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ends_at');

    expect($content->fresh()->ends_at->equalTo($endsAt))->toBeTrue();

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/admin/content/'.$content->id, [
            'starts_at' => now()->addDays(11)->toISOString(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ends_at');

    expect($content->fresh()->starts_at->equalTo($startsAt))->toBeTrue();

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/admin/content/'.$content->id, [
            'ends_at' => now()->addDays(12)->toISOString(),
        ])
        ->assertOk()
        ->assertJsonPath('data.item.id', $content->id);
});

it('keeps scheduled and inactive CMS items out of the public content feed', function (): void {
    $now = now()->startOfMinute();
    $this->travelTo($now);

    CmsContent::query()->create([
        'content_type' => 'legal_tip',
        'title' => 'نصيحة ظاهرة',
        'locale' => 'ar',
        'is_active' => true,
    ]);

    CmsContent::query()->create([
        'content_type' => 'legal_tip',
        'title' => 'نصيحة مجدولة',
        'locale' => 'ar',
        'is_active' => true,
        'starts_at' => $now->copy()->addDay(),
    ]);

    CmsContent::query()->create([
        'content_type' => 'legal_tip',
        'title' => 'نصيحة متوقفة',
        'locale' => 'ar',
        'is_active' => false,
    ]);

    $this->getJson('/api/v1/content?type=legal_tip&locale=ar')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'نصيحة ظاهرة');
});
