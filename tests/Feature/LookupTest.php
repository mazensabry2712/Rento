<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('returns the Egypt governorates used by the registration dropdown', function () {
    $this->getJson('/api/v1/lookups/governorates')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonFragment([
            'value' => 'Asyut',
            'label' => 'أسيوط',
        ])
        ->assertJsonFragment([
            'value' => 'Cairo',
            'label' => 'القاهرة',
        ]);
});

it('returns only the cities and administrative centres for the selected governorate', function () {
    $this->getJson('/api/v1/lookups/cities?governorate=Asyut')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonFragment([
            'value' => 'Assuit',
            'label' => 'مركز أسيوط',
        ])
        ->assertJsonMissing([
            'value' => 'Damanhour',
            'label' => 'مركز دمنهور',
        ]);
});

it('requires a valid governorate for the city lookup', function () {
    $this->getJson('/api/v1/lookups/cities')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate');

    $this->getJson('/api/v1/lookups/cities?governorate=Not-A-Governorate')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate');
});

it('returns Arabic governorate labels in the authenticated profile and keeps the canonical value', function () {
    $user = User::factory()->create([
        'governorate' => 'Cairo',
    ]);

    $this->withToken($user->createToken('profile-location-test')->plainTextToken)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.user.governorate', 'القاهرة')
        ->assertJsonPath('data.user.governorate_value', 'Cairo');
});

it('returns Assiut colleges and supports search filtering', function () {
    $this->getJson('/api/v1/lookups/colleges?search=حاسبات')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonFragment([
            'value' => 'كلية الحاسبات والمعلومات',
            'university' => 'جامعة أسيوط',
        ]);
});
