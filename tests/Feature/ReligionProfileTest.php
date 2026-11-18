<?php

use App\Enums\UserRole;
use App\Models\LookupOption;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('allows administrators to add religion options and exposes them to the app', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/admin/lookups', [
        'type' => 'religion',
        'value' => 'muslim',
        'label' => 'مسلم',
    ])
        ->assertCreated()
        ->assertJsonPath('data.option.type', 'religion')
        ->assertJsonPath('data.option.value', 'muslim')
        ->assertJsonPath('data.option.label', 'مسلم');

    $this->getJson('/api/v1/lookups/religions')
        ->assertOk()
        ->assertJsonPath('data.0.value', 'muslim')
        ->assertJsonPath('data.0.label', 'مسلم');
});

it('allows a user to save and read their own religion in the profile', function (): void {
    LookupOption::query()->create([
        'type' => 'religion',
        'value' => 'muslim',
        'label' => 'مسلم',
        'parent_value' => '',
        'sort_order' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/profile', ['religion' => 'muslim'])
        ->assertOk()
        ->assertJsonPath('data.user.religion', 'muslim');

    $this->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.user.religion', 'muslim');

    expect($user->fresh()->religion)->toBe('muslim')
        ->and(DB::table('users')->where('id', $user->id)->value('religion'))
        ->not->toBe('muslim');
});

it('rejects religion values that were not added by the administration', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/profile', ['religion' => 'unknown-religion'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('religion');

    expect($user->fresh()->religion)->toBeNull();
});
