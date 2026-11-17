<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('counts the first property detail view and preserves the existing response shape', function () {
    $viewer = User::factory()->student()->create();
    $property = Property::factory()->create(['views_count' => 4]);
    $token = $viewer->createToken('property-view-test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $property->id)
        ->assertJsonPath('data.views_count', 5)
        ->assertJsonStructure([
            'success',
            'data' => ['id', 'views_count', 'owner', 'photos', 'amenities'],
        ]);

    $this->assertDatabaseHas('property_views', [
        'property_id' => $property->id,
        'user_id' => $viewer->id,
    ]);

    $this->assertDatabaseCount('property_views', 1);
});

it('does not count repeated views by the same user inside the deduplication window', function () {
    config()->set('rento.views.dedup_minutes', 60);

    $viewer = User::factory()->create();
    $property = Property::factory()->create(['views_count' => 2]);
    $token = $viewer->createToken('property-view-test')->plainTextToken;

    $this->travelTo(now()->startOfSecond());

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 3);

    $firstViewedAt = DB::table('property_views')
        ->where('property_id', $property->id)
        ->where('user_id', $viewer->id)
        ->value('last_viewed_at');

    $this->travel(59)->minutes();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 3);

    expect(DB::table('property_views')
        ->where('property_id', $property->id)
        ->where('user_id', $viewer->id)
        ->value('last_viewed_at'))->toBe($firstViewedAt);

    $this->assertDatabaseCount('property_views', 1);
});

it('counts a new view after the deduplication window expires without creating another row', function () {
    config()->set('rento.views.dedup_minutes', 60);

    $viewer = User::factory()->create();
    $property = Property::factory()->create(['views_count' => 0]);
    $token = $viewer->createToken('property-view-test')->plainTextToken;

    $this->travelTo(now()->startOfSecond());

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 1);

    $this->travel(61)->minutes();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 2);

    expect($property->fresh()->views_count)->toBe(2)
        ->and(DB::table('property_views')
            ->where('property_id', $property->id)
            ->where('user_id', $viewer->id)
            ->count())->toBe(1);
});

it('counts views separately for different users of the same property', function () {
    $firstViewer = User::factory()->student()->create();
    $secondViewer = User::factory()->create();
    $property = Property::factory()->create(['views_count' => 0]);

    $this->withToken($firstViewer->createToken('first-viewer')->plainTextToken)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 1);

    $this->app['auth']->forgetGuards();

    $this->withToken($secondViewer->createToken('second-viewer')->plainTextToken)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 2);

    $this->assertDatabaseCount('property_views', 2);
});

it('does not count a view when the request is unauthenticated', function () {
    $property = Property::factory()->create();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.views_count', 0);

    expect($property->fresh()->views_count)->toBe(0);
    $this->assertDatabaseCount('property_views', 0);
});

it('does not count a property that is not publicly approved', function () {
    $viewer = User::factory()->create();
    $property = Property::factory()->pending()->create();
    $token = $viewer->createToken('property-view-test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertNotFound();

    expect($property->fresh()->views_count)->toBe(0);
    $this->assertDatabaseCount('property_views', 0);
});
