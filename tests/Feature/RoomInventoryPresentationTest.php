<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('assigns stable sequential room numbers and returns separate A/C and window details', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create(['user_id' => $owner->id, 'is_hidden' => false]);
    $token = $owner->createToken('room-inventory-test')->plainTextToken;
    $endpoint = '/api/v1/owner/properties/'.$property->id.'/rooms';

    $first = $this->withToken($token)
        ->postJson($endpoint, [
            'name' => 'Main bedroom',
            'monthly_price' => 2800,
            'pricing_unit' => 'bed',
            'beds_count' => 3,
            'has_ac' => true,
            'has_window' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.room.room_number', 1)
        ->assertJsonPath('data.room.beds_count', 3)
        ->assertJsonPath('data.room.has_ac', true)
        ->assertJsonPath('data.room.has_window', true);

    $this->app['auth']->forgetGuards();

    $second = $this->withToken($token)
        ->postJson($endpoint, [
            'name' => 'Second bedroom',
            'monthly_price' => 2400,
            'pricing_unit' => 'bed',
            'beds_count' => 2,
            'has_ac' => false,
            'has_window' => false,
        ])
        ->assertCreated()
        ->assertJsonPath('data.room.room_number', 2)
        ->assertJsonPath('data.room.has_ac', false)
        ->assertJsonPath('data.room.has_window', false);

    expect($first->json('data.room.id'))->not->toBe($second->json('data.room.id'));

    // Adding or changing room inventory intentionally returns submitted listings to moderation.
    // Re-approve here because this test is specifically checking the public presentation after review.
    $property->refresh()->forceFill([
        'status' => 'approved',
        'is_approved' => true,
        'is_hidden' => false,
        'reviewed_at' => now(),
    ])->save();

    $this->app['auth']->forgetGuards();
    $this->flushHeaders(); // Public property details must be requested as a guest, not by its owner.

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.rooms.0.room_number', 1)
        ->assertJsonPath('data.rooms.0.has_ac', true)
        ->assertJsonPath('data.rooms.1.room_number', 2)
        ->assertJsonPath('data.rooms.1.has_window', false);
});

it('filters public properties by whether any active room has air conditioning', function (): void {
    $owner = User::factory()->owner()->create();
    $airConditioned = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Air conditioned apartment',
    ]);
    $normal = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Normal apartment',
    ]);

    $airConditioned->rooms()->create([
        'room_number' => 1,
        'name' => 'Room 1',
        'monthly_price' => 3000,
        'pricing_unit' => 'bed',
        'beds_count' => 2,
        'has_ac' => true,
        'has_window' => true,
    ]);
    $normal->rooms()->create([
        'room_number' => 1,
        'name' => 'Room 1',
        'monthly_price' => 2500,
        'pricing_unit' => 'bed',
        'beds_count' => 2,
        'has_ac' => false,
        'has_window' => true,
    ]);

    $this->getJson('/api/v1/properties?air_conditioning=air_conditioned')
        ->assertOk()
        ->assertJsonPath('data.0.id', $airConditioned->id)
        ->assertJsonPath('data.0.air_conditioning', 'air_conditioned')
        ->assertJsonMissing(['id' => $normal->id]);

    $this->getJson('/api/v1/properties?air_conditioning=normal')
        ->assertOk()
        ->assertJsonPath('data.0.id', $normal->id)
        ->assertJsonPath('data.0.air_conditioning', 'normal')
        ->assertJsonMissing(['id' => $airConditioned->id]);
});
