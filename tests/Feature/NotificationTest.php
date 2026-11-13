<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use App\Notifications\RentoNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function notificationTestProperty(User $owner, array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => $owner->id,
        'title' => 'Notification test apartment',
        'monthly_price' => 3000,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
    ], $overrides));
}

function notificationTestToken(User $user): string
{
    return $user->createToken('notification-test')->plainTextToken;
}

it('requires an authenticated approved account for notification endpoints', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $this->patchJson('/api/v1/notifications/read-all')->assertUnauthorized();
    $this->patchJson('/api/v1/notifications/00000000-0000-4000-8000-000000000000/read')->assertUnauthorized();
});

it('lists only the current users notifications with unread count and read filtering', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $unread = new RentoNotification('booking_received', 'New booking', 'A new booking arrived.', [
        'booking_id' => '10',
        'property_id' => '20',
    ]);
    $read = new RentoNotification('booking_approved', 'Booking approved', 'Your booking was approved.');
    $user->notify($unread);
    $user->notify($read);
    $user->notifications()->where('data->type', 'booking_approved')->firstOrFail()->markAsRead();
    $otherUser->notify(new RentoNotification('property_approved', 'Property approved', 'Your property was approved.'));

    $token = notificationTestToken($user);

    $this->withToken($token)
        ->getJson('/api/v1/notifications?is_read=0')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('unread_count', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'booking_received')
        ->assertJsonPath('data.0.is_read', false)
        ->assertJsonPath('data.0.data.booking_id', '10')
        ->assertJsonPath('meta.total', 1);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/notifications?is_read=1')
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_read', true);

    $this->assertDatabaseCount('notifications', 3);
});

it('normalizes legacy brand text in notifications returned to all user dashboards', function (): void {
    $user = User::factory()->create();

    \\Illuminate\\Support\\Facades\\DB::table('notifications')->insert([
        'id' => (string) \\Illuminate\\Support\\Str::uuid(),
        'type' => 'booking_received',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => json_encode([
            'title' => 'تنبيه من سمسارك',
            'body' => 'SMS Ark و SEMSARK',
            'type' => 'booking_received',
            'metadata' => ['brand' => 'سمسارك'],
        ], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->withToken(notificationTestToken($user))
        ->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'تنبيه من RENTO')
        ->assertJsonPath('data.0.body', 'RENTO و RENTO')
        ->assertJsonPath('data.0.data.title', 'تنبيه من RENTO')
        ->assertJsonPath('data.0.data.body', 'RENTO و RENTO')
        ->assertJsonPath('data.0.data.metadata.brand', 'RENTO');
});

it('marks one notification as read only when it belongs to the current user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $user->notify(new RentoNotification('booking_received', 'New booking', 'A new booking arrived.'));
    $otherUser->notify(new RentoNotification('booking_received', 'New booking', 'Another new booking arrived.'));

    $ownNotification = $user->notifications()->firstOrFail();
    $otherNotification = $otherUser->notifications()->firstOrFail();
    $token = notificationTestToken($user);

    $this->withToken($token)
        ->patchJson('/api/v1/notifications/'.$ownNotification->id.'/read')
        ->assertOk()
        ->assertJsonPath('data.id', $ownNotification->id)
        ->assertJsonPath('data.is_read', true);

    $this->withToken($token)
        ->patchJson('/api/v1/notifications/'.$otherNotification->id.'/read')
        ->assertNotFound();

    expect($ownNotification->fresh()->read_at)->not->toBeNull()
        ->and($otherNotification->fresh()->read_at)->toBeNull();
});

it('marks all and only the current users unread notifications as read', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $user->notify(new RentoNotification('booking_received', 'First', 'First notification.'));
    $user->notify(new RentoNotification('booking_cancelled', 'Second', 'Second notification.'));
    $otherUser->notify(new RentoNotification('property_approved', 'Other', 'Other notification.'));

    $otherNotification = $otherUser->notifications()->firstOrFail();

    $this->withToken(notificationTestToken($user))
        ->patchJson('/api/v1/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('data.unread_count', 0)
        ->assertJsonPath('data.updated_count', 2);

    expect($user->fresh()->unreadNotifications()->count())->toBe(0)
        ->and($otherNotification->fresh()->read_at)->toBeNull();
});

it('creates notifications for booking received, approved, rejected and cancelled events', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $tenant = User::factory()->create();
    $property = notificationTestProperty($owner);

    $studentToken = notificationTestToken($student);
    $ownerToken = notificationTestToken($owner);

    $response = $this->withToken($studentToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated();
    $bookingId = $response->json('data.booking.id');

    expect($owner->notifications()->where('data->type', 'booking_received')->exists())->toBeTrue();

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$bookingId.'/approve')
        ->assertOk();

    expect($student->notifications()->where('data->type', 'booking_approved')->exists())->toBeTrue();

    $rejectedBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending',
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$rejectedBooking->id.'/reject')
        ->assertOk();

    expect($tenant->notifications()->where('data->type', 'booking_rejected')->exists())->toBeTrue();

    $cancelledBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->deleteJson('/api/v1/bookings/'.$cancelledBooking->id)
        ->assertOk();

    expect($owner->notifications()->where('data->type', 'booking_cancelled')->exists())->toBeTrue();
});

it('creates notifications for property approval and rejection events', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $adminToken = notificationTestToken($admin);

    $approvedProperty = notificationTestProperty($owner, [
        'status' => 'pending',
        'is_approved' => false,
        'submitted_at' => now(),
        'reviewed_at' => null,
    ]);

    $this->withToken($adminToken)
        ->postJson('/api/v1/admin/properties/'.$approvedProperty->id.'/approve')
        ->assertOk();

    expect($owner->notifications()->where('data->type', 'property_approved')->exists())->toBeTrue();

    $rejectedProperty = notificationTestProperty($owner, [
        'title' => 'Property awaiting rejection',
        'status' => 'pending',
        'is_approved' => false,
        'submitted_at' => now(),
        'reviewed_at' => null,
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($adminToken)
        ->postJson('/api/v1/admin/properties/'.$rejectedProperty->id.'/reject', [
            'reason' => 'The property information needs correction.',
        ])
        ->assertOk();

    expect($owner->notifications()->where('data->type', 'property_rejected')->exists())->toBeTrue();
});
