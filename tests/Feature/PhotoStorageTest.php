<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('copies existing uploaded images into ALL_PHOTOS and updates their storage disks safely', function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('all_photos');

    $property = Property::factory()->create();
    $propertyPhotoPath = 'properties/'.$property->id.'/living-room.jpg';
    Storage::disk('local')->put($propertyPhotoPath, 'property image bytes');

    $propertyPhoto = $property->photos()->create([
        'category' => 'main',
        'disk' => 'local',
        'storage_path' => $propertyPhotoPath,
        'sort_order' => 0,
        'is_cover' => true,
    ]);

    $user = User::factory()->create();
    $avatarPath = 'avatars/'.$user->id.'/avatar.jpg';
    Storage::disk('public')->put($avatarPath, 'avatar image bytes');
    $user->forceFill(['avatar_path' => $avatarPath])->save();

    $student = User::factory()->student()->create();
    $verificationPath = 'verification-documents/'.$student->id.'/university-card.jpg';
    Storage::disk('local')->put($verificationPath, 'verification image bytes');
    $document = $student->documents()->create([
        'document_type' => 'student_verification',
        'disk' => 'local',
        'storage_path' => $verificationPath,
        'original_name' => 'university-card.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 24,
        'review_status' => 'pending',
    ]);

    $this->artisan('photos:migrate-to-all-photos', ['--dry-run' => true])
        ->assertExitCode(0);

    expect($propertyPhoto->fresh()->disk)->toBe('local')
        ->and($document->fresh()->disk)->toBe('local');

    Storage::disk('all_photos')->assertMissing($propertyPhotoPath);
    Storage::disk('all_photos')->assertMissing($avatarPath);
    Storage::disk('all_photos')->assertMissing($verificationPath);

    $this->artisan('photos:migrate-to-all-photos')->assertExitCode(0);

    expect($propertyPhoto->fresh()->disk)->toBe('all_photos')
        ->and($document->fresh()->disk)->toBe('all_photos');

    Storage::disk('all_photos')->assertExists($propertyPhotoPath);
    Storage::disk('all_photos')->assertExists($avatarPath);
    Storage::disk('all_photos')->assertExists($verificationPath);

    // Original files are kept as a rollback-safe copy.
    Storage::disk('local')->assertExists($propertyPhotoPath);
    Storage::disk('local')->assertExists($verificationPath);
    Storage::disk('public')->assertExists($avatarPath);
});
