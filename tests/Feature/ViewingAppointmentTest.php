<?php

use App\Models\Property;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Models\ViewingSlot;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function viewingAppointmentToken(User $user, string $name): string
{
    return $user->createToken($name)->plainTextToken;
}

function viewingAppointmentWindow(int $days, int $hour): array
{
    $startsAt = now()->addDays($days)->setTime($hour, 0)->seconds(0);
    $endsAt = $startsAt->copy()->addMinutes(30);

    return [
        'starts_at' => $startsAt->toIso8601String(),
        'ends_at' => $endsAt->toIso8601String(),
    ];
}

it('lets an approved renter request a public viewing slot that the owner confirms or rejects', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved', 'religion' => 'muslim']);
    $anotherTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = Property::factory()->create(['user_id' => $owner->id]);

    $ownerToken = viewingAppointmentToken($owner, 'viewing-owner');
    $tenantToken = viewingAppointmentToken($tenant, 'viewing-tenant');
    $anotherTenantToken = viewingAppointmentToken($anotherTenant, 'viewing-other-tenant');

    $slotResponse = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/viewing-slots', viewingAppointmentWindow(2, 12))
        ->assertCreated()
        ->assertJsonPath('data.slot.status', 'open');

    $slotId = $slotResponse->json('data.slot.id');

    $this->app['auth']->forgetGuards();
    $this->flushHeaders();

    $this->getJson('/api/v1/properties/'.$property->id.'/viewing-slots')
        ->assertOk()
        ->assertJsonPath('data.0.id', $slotId)
        ->assertJsonPath('data.0.is_available', true);

    $this->app['auth']->forgetGuards();

    $appointmentResponse = $this->withToken($tenantToken)
        ->postJson('/api/v1/viewing-slots/'.$slotId.'/appointments', [
            'notes' => 'I would like to see the kitchen and bedroom.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.appointment.status', 'pending')
        ->assertJsonPath('data.appointment.requester.id', $tenant->id)
        ->assertJsonPath('data.appointment.requester.religion', 'muslim');

    $appointmentId = $appointmentResponse->json('data.appointment.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($anotherTenantToken)
        ->postJson('/api/v1/viewing-slots/'.$slotId.'/appointments')
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/viewing-appointments/'.$appointmentId.'/approve')
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'confirmed');

    expect(ViewingAppointment::query()->findOrFail($appointmentId)->status)->toBe('confirmed');

    $this->app['auth']->forgetGuards();

    $this->withToken($tenantToken)
        ->postJson('/api/v1/viewing-appointments/'.$appointmentId.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'cancelled');

    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/properties/'.$property->id.'/viewing-slots')
        ->assertOk()
        ->assertJsonPath('data.0.is_available', true);
});

it('prevents overlapping owner slots and requires owner approval before a requested reschedule takes effect', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $otherTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = Property::factory()->create(['user_id' => $owner->id]);

    $ownerToken = viewingAppointmentToken($owner, 'viewing-reschedule-owner');
    $tenantToken = viewingAppointmentToken($tenant, 'viewing-reschedule-tenant');
    $otherTenantToken = viewingAppointmentToken($otherTenant, 'viewing-reschedule-other');

    $firstSlot = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/viewing-slots', viewingAppointmentWindow(3, 10))
        ->assertCreated()
        ->json('data.slot.id');

    $this->app['auth']->forgetGuards();

    $secondSlot = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/viewing-slots', viewingAppointmentWindow(3, 12))
        ->assertCreated()
        ->json('data.slot.id');

    $this->app['auth']->forgetGuards();

    $overlap = viewingAppointmentWindow(3, 10);
    $overlap['starts_at'] = now()->addDays(3)->setTime(10, 15)->toIso8601String();
    $overlap['ends_at'] = now()->addDays(3)->setTime(11, 15)->toIso8601String();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/viewing-slots', $overlap)
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $appointmentId = $this->withToken($tenantToken)
        ->postJson('/api/v1/viewing-slots/'.$firstSlot.'/appointments')
        ->assertCreated()
        ->json('data.appointment.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/viewing-appointments/'.$appointmentId.'/approve')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $rescheduleId = $this->withToken($tenantToken)
        ->postJson('/api/v1/viewing-appointments/'.$appointmentId.'/reschedules', [
            'target_slot_id' => $secondSlot,
            'notes' => 'The original time no longer works for me.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.reschedule.status', 'pending')
        ->json('data.reschedule.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($otherTenantToken)
        ->postJson('/api/v1/viewing-slots/'.$secondSlot.'/appointments')
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/viewing-appointments/'.$appointmentId.'/reschedules/'.$rescheduleId.'/approve')
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'confirmed');

    expect(ViewingAppointment::query()->findOrFail($appointmentId)->viewing_slot_id)->toBe($secondSlot)
        ->and(ViewingSlot::query()->findOrFail($firstSlot)->status)->toBe('open');
});

it('does not allow users to request slots for another audience or a property they manage', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $student = User::factory()->student()->create(['gender' => 'male', 'status' => 'approved']);
    $studentProperty = Property::factory()->student('boys', 2)->create(['user_id' => $owner->id]);
    $tenantProperty = Property::factory()->create(['user_id' => $owner->id]);

    $ownerToken = viewingAppointmentToken($owner, 'viewing-audience-owner');
    $tenantToken = viewingAppointmentToken($tenant, 'viewing-audience-tenant');
    $studentToken = viewingAppointmentToken($student, 'viewing-audience-student');

    $studentSlot = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$studentProperty->id.'/viewing-slots', viewingAppointmentWindow(4, 11))
        ->assertCreated()
        ->json('data.slot.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($tenantToken)
        ->getJson('/api/v1/properties/'.$studentProperty->id.'/viewing-slots')
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->getJson('/api/v1/properties/'.$studentProperty->id.'/viewing-slots')
        ->assertOk()
        ->assertJsonPath('data.0.id', $studentSlot);

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->postJson('/api/v1/viewing-slots/'.$studentSlot.'/appointments')
        ->assertCreated()
        ->assertJsonPath('data.appointment.requester.id', $student->id);

    $this->app['auth']->forgetGuards();

    $tenantSlot = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$tenantProperty->id.'/viewing-slots', viewingAppointmentWindow(4, 13))
        ->assertCreated()
        ->json('data.slot.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/viewing-slots/'.$tenantSlot.'/appointments')
        ->assertStatus(403);
});

it('rejects a viewing confirmation if the property becomes unavailable after the request', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = Property::factory()->create(['user_id' => $owner->id]);
    $ownerToken = viewingAppointmentToken($owner, 'viewing-unavailable-owner');
    $tenantToken = viewingAppointmentToken($tenant, 'viewing-unavailable-tenant');

    $slotId = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/viewing-slots', viewingAppointmentWindow(2, 14))
        ->assertCreated()
        ->json('data.slot.id');

    $this->app['auth']->forgetGuards();

    $appointmentId = $this->withToken($tenantToken)
        ->postJson('/api/v1/viewing-slots/'.$slotId.'/appointments')
        ->assertCreated()
        ->json('data.appointment.id');

    $property->forceFill(['availability_status' => 'rented'])->save();

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/viewing-appointments/'.$appointmentId.'/approve')
        ->assertStatus(409);

    expect(ViewingAppointment::query()->findOrFail($appointmentId)->status)->toBe('pending');
});
