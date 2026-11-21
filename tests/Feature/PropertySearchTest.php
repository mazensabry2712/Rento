<?php

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(LazilyRefreshDatabase::class);

/**
 * Titles of the returned properties, in response order.
 *
 * @return list<string>
 */
function searchTitles(TestResponse $response): array
{
    return collect($response->json('data'))->pluck('title')->all();
}

it('is public and returns only approved, available properties', function () {
    Property::factory()->create(['title' => 'Approved flat']);
    Property::factory()->pending()->create(['title' => 'Pending flat']);
    Property::factory()->rented()->create(['title' => 'Rented flat']);
    Property::factory()->create(['title' => 'Archived flat'])->delete();
    Property::factory()->create(['title' => 'Cancelled flat', 'status' => 'cancelled', 'is_approved' => false]);
    Property::factory()->create(['title' => 'Inconsistent cancelled flat', 'status' => 'cancelled', 'is_approved' => true]);

    $response = $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(searchTitles($response))->toBe(['Approved flat']);
});

it('returns and searches properties by their permanent code', function () {
    $property = Property::factory()->create(['title' => 'Code searchable apartment']);

    $this->getJson('/api/v1/properties?q='.rawurlencode($property->code))
        ->assertOk()
        ->assertJsonPath('data.0.id', $property->id)
        ->assertJsonPath('data.0.code', $property->code);
});

it('can include rented properties when asked', function () {
    Property::factory()->create(['title' => 'Open flat']);
    Property::factory()->rented()->create(['title' => 'Rented flat']);

    $response = $this->getJson('/api/v1/properties?include_rented=1')->assertOk();

    expect(searchTitles($response))->toContain('Open flat', 'Rented flat');
});

it('shows the owner name in public search results without exposing contact or identity details', function () {
    $owner = User::factory()->owner()->create([
        'email' => 'private.owner@example.com',
        'phone' => '+201011112222',
    ]);
    Property::factory()->create(['user_id' => $owner->id]);

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('data.0.owner.full_name', $owner->full_name)
        ->assertJsonMissingPath('data.0.owner.id')
        ->assertJsonMissingPath('data.0.owner.phone')
        ->assertJsonMissingPath('data.0.owner.email')
        ->assertJsonMissingPath('data.0.cancellation_reason');
});

it('allows guests to view approved property details without exposing private owner or exact location data', function () {
    $owner = User::factory()->owner()->create([
        'email' => 'private.guest.owner@example.com',
        'phone' => '+201011112233',
    ]);
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Guest visible apartment',
        'address_description' => 'Building 12, Apartment 4',
        'latitude' => 31.034,
        'longitude' => 30.468,
    ]);

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $property->id)
        ->assertJsonPath('data.title', 'Guest visible apartment')
        ->assertJsonPath('data.owner.full_name', $owner->full_name)
        ->assertJsonMissingPath('data.owner.id')
        ->assertJsonMissingPath('data.owner.phone')
        ->assertJsonMissingPath('data.owner.email')
        ->assertJsonPath('data.address_description', null)
        ->assertJsonPath('data.latitude', null)
        ->assertJsonPath('data.longitude', null)
        ->assertJsonPath('data.location_visible', false);
});

it('shows company identity on company listings without exposing staff contact details', function () {
    $company = Company::query()->create([
        'name' => 'Al Noor Real Estate',
        'slug' => 'al-noor-real-estate',
        'contact_phone' => '+201055551111',
        'status' => 'active',
    ]);
    $manager = User::factory()->create([
        'role' => UserRole::Business,
        'status' => 'approved',
        'full_name' => 'Internal Company Manager',
        'phone' => '+201099991111',
    ]);
    $property = Property::factory()->create([
        'user_id' => $manager->id,
        'title' => 'Company managed apartment',
    ]);
    $property->forceFill(['company_id' => $company->id])->save();

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('data.0.company.id', $company->id)
        ->assertJsonPath('data.0.company.name', 'Al Noor Real Estate')
        ->assertJsonPath('data.0.owner.full_name', 'Al Noor Real Estate')
        ->assertJsonMissingPath('data.0.owner.phone')
        ->assertJsonMissingPath('data.0.owner.id')
        ->assertJsonMissingPath('data.0.company.contact_phone');

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.company.id', $company->id)
        ->assertJsonPath('data.company.name', 'Al Noor Real Estate')
        ->assertJsonMissingPath('data.company.contact_phone')
        ->assertJsonPath('data.owner.full_name', 'Al Noor Real Estate')
        ->assertJsonMissingPath('data.owner.id')
        ->assertJsonMissingPath('data.owner.phone');

    $student = User::factory()->student()->create();
    $this->withToken($student->createToken('company-property-details')->plainTextToken)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonMissingPath('data.company.contact_phone')
        ->assertJsonPath('data.owner.full_name', 'Al Noor Real Estate')
        ->assertJsonMissingPath('data.owner.phone');

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($student->createToken('company-property-approved-booking')->plainTextToken)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.company.contact_phone', '+201055551111')
        ->assertJsonPath('data.owner.full_name', 'Al Noor Real Estate')
        ->assertJsonPath('data.owner.phone', '+201055551111');
});

it('removes company listings from discovery while the company is suspended', function () {
    $company = Company::query()->create([
        'name' => 'Suspended Realty',
        'slug' => 'suspended-realty',
        'contact_phone' => '+201055552222',
        'status' => 'suspended',
    ]);
    $manager = User::factory()->create([
        'role' => UserRole::Business,
        'status' => 'approved',
    ]);
    $property = Property::factory()->create([
        'user_id' => $manager->id,
        'title' => 'Suspended company apartment',
    ]);
    $property->forceFill(['company_id' => $company->id])->save();
    $student = User::factory()->student()->create();
    $token = $student->createToken('suspended-company-discovery')->plainTextToken;

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonMissing(['id' => $property->id]);

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertNotFound();
});

it('limits tenant discovery to regular apartments even when student housing is requested', function () {
    $tenant = User::factory()->create();
    Property::factory()->create(['title' => 'Regular apartment']);
    Property::factory()->student('girls')->create(['title' => 'Student beds']);
    $token = $tenant->createToken('tenant-search')->plainTextToken;

    $response = $this->withToken($token)
        ->getJson('/api/v1/properties')
        ->assertOk();

    expect(searchTitles($response))->toBe(['Regular apartment']);

    $this->app['auth']->forgetGuards();

    expect(searchTitles(
        $this->withToken($token)->getJson('/api/v1/properties?property_type=student')->assertOk(),
    ))->toBe([]);
});

it('hides an owner\'s own listings from public apartment discovery', function () {
    $owner = User::factory()->owner()->create();
    $anotherOwner = User::factory()->owner()->create();

    $ownProperty = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'My own apartment',
    ]);
    Property::factory()->create([
        'user_id' => $anotherOwner->id,
        'title' => 'Another owner apartment',
    ]);
    Property::factory()->student('girls')->create([
        'user_id' => $anotherOwner->id,
        'title' => 'Another owner student housing',
    ]);

    $token = $owner->createToken('owner-discovery')->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/properties')->assertOk();

    expect(searchTitles($response))
        ->toContain('Another owner apartment', 'Another owner student housing')
        ->not->toContain('My own apartment')
        ->and(searchTitles($response))->toHaveCount(2);
    expect($response->json('data.0.owner.full_name'))->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$ownProperty->id)
        ->assertNotFound();
});

it('hides a broker\'s own listings from public apartment discovery', function () {
    $broker = User::factory()->broker()->create();
    $anotherBroker = User::factory()->broker()->create();

    Property::factory()->create([
        'user_id' => $broker->id,
        'title' => 'Broker own apartment',
    ]);
    Property::factory()->create([
        'user_id' => $anotherBroker->id,
        'title' => 'Another broker apartment',
    ]);

    $response = $this->withToken($broker->createToken('broker-discovery')->plainTextToken)
        ->getJson('/api/v1/properties')
        ->assertOk();

    expect(searchTitles($response))
        ->toContain('Another broker apartment')
        ->not->toContain('Broker own apartment');
});

it('allows students to discover both student housing and regular apartments', function () {
    $student = User::factory()->student()->create(['gender' => 'female']);
    Property::factory()->create(['title' => 'Regular apartment']);
    Property::factory()->student('girls')->create(['title' => 'Student beds']);
    $token = $student->createToken('student-search')->plainTextToken;

    $response = $this->withToken($token)
        ->getJson('/api/v1/properties')
        ->assertOk();

    expect(searchTitles($response))->toContain('Regular apartment', 'Student beds')
        ->and(searchTitles($response))->toHaveCount(2);
});

it('prevents tenants from opening student property details and public photos directly', function () {
    Storage::fake('all_photos');
    $tenant = User::factory()->create();
    $property = Property::factory()->student('girls')->create(['title' => 'Private student beds']);
    $photoPath = 'properties/'.$property->id.'/student-room.jpg';
    $photo = $property->photos()->create([
        'category' => 'room',
        'disk' => 'all_photos',
        'storage_path' => $photoPath,
        'sort_order' => 0,
        'is_cover' => true,
    ]);
    Storage::disk('all_photos')->put($photoPath, 'test-image-content');
    $token = $tenant->createToken('tenant-property-access')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->get(route('api.v1.properties.photos.show', [$property->slug, $photo->id]))
        ->assertNotFound();
});

it('filters by budget range on monthly price', function () {
    Property::factory()->create(['title' => 'Cheap', 'monthly_price' => 1000]);
    Property::factory()->create(['title' => 'Mid', 'monthly_price' => 2500]);
    Property::factory()->create(['title' => 'Pricey', 'monthly_price' => 6000]);

    expect(searchTitles($this->getJson('/api/v1/properties?min_price=2000&max_price=3000')))->toBe(['Mid']);
    expect(searchTitles($this->getJson('/api/v1/properties?max_price=2500&sort=price_asc')))->toBe(['Cheap', 'Mid']);
    expect(searchTitles($this->getJson('/api/v1/properties?min_price=2500&sort=price_asc')))->toBe(['Mid', 'Pricey']);
});

it('filters public properties by governorate and its dependent city', function () {
    Property::factory()->create([
        'title' => 'Damanhur apartment',
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'created_at' => now()->subDay(),
    ]);
    Property::factory()->create([
        'title' => 'Kafr El Dawwar apartment',
        'governorate' => 'Beheira',
        'city' => 'Kafr Al-Dawwar',
        'created_at' => now()->subDays(2),
    ]);
    Property::factory()->create([
        'title' => 'Assiut apartment',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
    ]);

    expect(searchTitles($this->getJson('/api/v1/properties?governorate=Beheira')))
        ->toBe(['Damanhur apartment', 'Kafr El Dawwar apartment']);

    expect(searchTitles($this->getJson('/api/v1/properties?governorate=Beheira&city=Damanhur')))
        ->toBe(['Damanhur apartment']);

    expect(searchTitles($this->getJson('/api/v1/properties?governorate=Asyut&city=Assuit')))
        ->toBe(['Assiut apartment']);
});

it('filters public properties by Arabic governorate and city labels', function () {
    Property::factory()->create([
        'title' => 'Minshat Nasir apartment',
        'governorate' => 'Cairo',
        'city' => 'Minshat Nasir',
    ]);
    Property::factory()->create([
        'title' => 'Maadi apartment',
        'governorate' => 'Cairo',
        'city' => 'Maadi',
    ]);
    Property::factory()->create([
        'title' => 'Damanhur apartment',
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
    ]);

    $cairoOnly = http_build_query(['governorate' => 'القاهرة']);
    expect(searchTitles($this->getJson('/api/v1/properties?'.$cairoOnly)))
        ->toBe(['Maadi apartment', 'Minshat Nasir apartment']);

    $arabicLocation = http_build_query([
        'governorate' => 'القاهرة',
        'city' => 'منشأة ناصر',
    ]);
    expect(searchTitles($this->getJson('/api/v1/properties?'.$arabicLocation)))
        ->toBe(['Minshat Nasir apartment']);

    $mixedLocation = http_build_query([
        'governorate' => 'Cairo',
        'city' => 'منشأة ناصر',
    ]);
    expect(searchTitles($this->getJson('/api/v1/properties?'.$mixedLocation)))
        ->toBe(['Minshat Nasir apartment']);
});

it('rejects an Arabic city that does not belong to the selected governorate', function () {
    $query = http_build_query([
        'governorate' => 'القاهرة',
        'city' => 'قسم دمنهور',
    ]);

    $this->getJson('/api/v1/properties?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('city');
});

it('filters regular apartments by property-level air conditioning', function (): void {
    Property::factory()->create([
        'title' => 'Air-conditioned family flat',
        'property_type' => 'tenant',
        'air_conditioning' => 'air_conditioned',
    ]);
    Property::factory()->create([
        'title' => 'Regular family flat',
        'property_type' => 'tenant',
        'air_conditioning' => 'normal',
    ]);
    Property::factory()->create([
        'title' => 'Unknown cooling flat',
        'property_type' => 'tenant',
        'air_conditioning' => null,
    ]);

    expect(searchTitles($this->getJson('/api/v1/properties?air_conditioning=air_conditioned')))
        ->toBe(['Air-conditioned family flat']);

    expect(searchTitles($this->getJson('/api/v1/properties?air_conditioning=normal')))
        ->toBe(['Regular family flat']);
});

it('filters by number of occupants', function () {
    Property::factory()->student('boys', 2)->create(['title' => 'Two', 'monthly_price' => 1000]);
    Property::factory()->student('boys', 4)->create(['title' => 'Four', 'monthly_price' => 2000]);
    Property::factory()->student('boys', 6)->create(['title' => 'Six', 'monthly_price' => 3000]);

    expect(searchTitles($this->getJson('/api/v1/properties?capacity=4&sort=price_asc')))
        ->toBe(['Four', 'Six']);
    expect(searchTitles($this->getJson('/api/v1/properties?min_capacity=4&sort=price_asc')))
        ->toBe(['Four', 'Six']);
    expect(searchTitles($this->getJson('/api/v1/properties?min_capacity=3&max_capacity=5')))->toBe(['Four']);
});

it('filters by remaining spots after approved bookings, not by the original total capacity', function () {
    $one = Property::factory()->student('boys', 1)->create(['title' => 'Total one', 'monthly_price' => 1000]);
    $two = Property::factory()->student('boys', 2)->create(['title' => 'Total two', 'monthly_price' => 2000]);
    $three = Property::factory()->student('boys', 3)->create(['title' => 'Total three', 'monthly_price' => 3000]);
    $five = Property::factory()->student('boys', 5)->create(['title' => 'Total five', 'monthly_price' => 5000]);
    $fiveAvailable = Property::factory()->student('boys', 5)->create(['title' => 'Five available', 'monthly_price' => 6000]);
    $full = Property::factory()->student('boys', 4)->create(['title' => 'Already full']);
    Property::factory()->student('boys', 8)->rented()->create(['title' => 'Manually rented']);

    $occupant = fn () => User::factory()->student()->create()->id;

    Booking::query()->create(['property_id' => $two->id, 'tenant_id' => $occupant(), 'status' => 'approved']);
    Booking::query()->create(['property_id' => $three->id, 'tenant_id' => $occupant(), 'status' => 'approved']);
    Booking::query()->create(['property_id' => $five->id, 'tenant_id' => $occupant(), 'status' => 'approved']);
    Booking::query()->create(['property_id' => $five->id, 'tenant_id' => $occupant(), 'status' => 'approved']);
    Booking::query()->create(['property_id' => $five->id, 'tenant_id' => $occupant(), 'status' => 'pending']);

    foreach (range(1, 4) as $_) {
        Booking::query()->create(['property_id' => $full->id, 'tenant_id' => $occupant(), 'status' => 'approved']);
    }

    $noMinimum = $this->getJson('/api/v1/properties?capacity=0&sort=price_asc&per_page=50')->assertOk();

    expect(searchTitles($noMinimum))
        ->toHaveCount(5)
        ->toContain('Total one', 'Total two', 'Total three', 'Total five', 'Five available')
        ->not->toContain('Already full', 'Manually rented');

    $noMinimum
        ->assertJsonPath('data.0.available_spots', 1)
        ->assertJsonPath('data.1.available_spots', 1)
        ->assertJsonPath('data.2.available_spots', 2)
        ->assertJsonPath('data.3.available_spots', 3)
        ->assertJsonPath('data.4.available_spots', 5);

    $minimumOne = $this->getJson('/api/v1/properties?capacity=1&per_page=50')->assertOk();
    expect(searchTitles($minimumOne))->toHaveCount(5);

    $minimumThree = $this->getJson('/api/v1/properties?min_capacity=3&sort=price_asc&per_page=50')->assertOk();
    expect(searchTitles($minimumThree))->toBe(['Total five', 'Five available']);

    $minimumFour = $this->getJson('/api/v1/properties?capacity=4&per_page=50')->assertOk();
    expect(searchTitles($minimumFour))->toBe(['Five available']);

    $maximumTwo = $this->getJson('/api/v1/properties?max_capacity=2&per_page=50')->assertOk();
    expect(searchTitles($maximumTwo))->toContain('Total one', 'Total two', 'Total three')
        ->not->toContain('Total five', 'Five available');
});

it('filters by minimum room count', function () {
    Property::factory()->create(['title' => 'Studio', 'rooms_count' => 0]);
    Property::factory()->create(['title' => 'Two rooms', 'rooms_count' => 2]);
    Property::factory()->create(['title' => 'Four rooms', 'rooms_count' => 4]);

    $matches = searchTitles($this->getJson('/api/v1/properties?min_rooms=2'));

    expect($matches)->toHaveCount(2)->toContain('Two rooms', 'Four rooms');
});

it('shows governorate and city publicly but locks exact location until a booking is approved', function () {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'address_description' => 'Next to the university gate.',
        'latitude' => 31.034,
        'longitude' => 30.468,
    ]);
    $student = User::factory()->student()->create();
    $token = $student->createToken('location-access')->plainTextToken;

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('data.0.governorate', 'البحيرة')
        ->assertJsonPath('data.0.governorate_value', 'Beheira')
        ->assertJsonPath('data.0.city', 'قسم دمنهور')
        ->assertJsonPath('data.0.city_value', 'Damanhur')
        ->assertJsonPath('data.0.address_description', null)
        ->assertJsonPath('data.0.latitude', null)
        ->assertJsonPath('data.0.longitude', null)
        ->assertJsonPath('data.0.location_visible', false);

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.governorate', 'البحيرة')
        ->assertJsonPath('data.governorate_value', 'Beheira')
        ->assertJsonPath('data.city', 'قسم دمنهور')
        ->assertJsonPath('data.city_value', 'Damanhur')
        ->assertJsonPath('data.address_description', null)
        ->assertJsonPath('data.latitude', null)
        ->assertJsonPath('data.longitude', null)
        ->assertJsonPath('data.location_visible', false);

    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.property.address_description', null)
        ->assertJsonPath('data.booking.property.latitude', null)
        ->assertJsonPath('data.booking.property.longitude', null)
        ->assertJsonPath('data.booking.property.location_visible', false);

    $booking->forceFill(['status' => 'approved'])->save();

    $this->withToken($token)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.address_description', 'Next to the university gate.')
        ->assertJsonPath('data.latitude', 31.034)
        ->assertJsonPath('data.longitude', 30.468)
        ->assertJsonPath('data.location_visible', true);

    $this->withToken($token)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.property.address_description', 'Next to the university gate.')
        ->assertJsonPath('data.booking.property.latitude', 31.034)
        ->assertJsonPath('data.booking.property.longitude', 30.468)
        ->assertJsonPath('data.booking.property.location_visible', true);
});

it('returns Arabic governorate and city labels with canonical values for Flutter forms', function () {
    $property = Property::factory()->create([
        'governorate' => 'Cairo',
        'city' => 'Minshat Nasir',
    ]);

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('data.0.id', $property->id)
        ->assertJsonPath('data.0.governorate', 'القاهرة')
        ->assertJsonPath('data.0.governorate_value', 'Cairo')
        ->assertJsonPath('data.0.city', 'منشأة ناصر')
        ->assertJsonPath('data.0.city_value', 'Minshat Nasir');
});

it('returns owner phone but never exposes owner email in property details', function () {
    $owner = User::factory()->owner()->create([
        'email' => 'private.owner@example.com',
        'phone' => '+201011112222',
    ]);
    $property = Property::factory()->create(['user_id' => $owner->id]);
    $student = User::factory()->student()->create();
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);

    $this->withToken($student->createToken('property-details')->plainTextToken)
        ->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.owner.id', $owner->id)
        ->assertJsonPath('data.owner.full_name', $owner->full_name)
        ->assertJsonPath('data.owner.phone', '+201011112222')
        ->assertJsonMissingPath('data.owner.email');
});

it('filters student housing by category for men or women', function () {
    Property::factory()->student('boys')->create(['title' => 'Boys housing']);
    Property::factory()->student('girls')->create(['title' => 'Girls housing']);
    Property::factory()->create(['title' => 'Family flat']);

    expect(searchTitles($this->getJson('/api/v1/properties?property_type=student&housing_type=boys')))->toBe(['Boys housing']);
    expect(searchTitles($this->getJson('/api/v1/properties?housing_type=girls')))->toBe(['Girls housing']);
    expect(searchTitles($this->getJson('/api/v1/properties?property_type=tenant')))->toBe(['Family flat']);
});

it('searches text in title, district and notes and treats wildcards literally', function () {
    Property::factory()->create(['title' => 'Sunny flat near campus', 'district' => 'Al Walidiya']);
    Property::factory()->create(['title' => 'Quiet room', 'district' => 'Hamra', 'notes' => 'Close to the university gate']);
    Property::factory()->create(['title' => '100% furnished', 'district' => 'Other']);

    expect(searchTitles($this->getJson('/api/v1/properties?q=campus')))->toBe(['Sunny flat near campus']);
    expect(searchTitles($this->getJson('/api/v1/properties?q=walidiya')))->toBe(['Sunny flat near campus']);
    expect(searchTitles($this->getJson('/api/v1/properties?q=university')))->toBe(['Quiet room']);
    expect(searchTitles($this->getJson('/api/v1/properties?q=%25')))->toBe(['100% furnished']);
    expect(searchTitles($this->getJson('/api/v1/properties?q=_')))->toBe([]);
});

it('escapes LIKE wildcards and the escape character in search and district filters', function () {
    Property::factory()->create([
        'title' => 'Bang! studio',
        'district' => 'Block_10',
    ]);
    Property::factory()->create([
        'title' => 'Other flat',
        'district' => 'Block 10',
    ]);

    expect(searchTitles($this->getJson('/api/v1/properties?q=%21')))->toBe(['Bang! studio']);
    expect(searchTitles($this->getJson('/api/v1/properties?district=Block_10')))->toBe(['Bang! studio']);
    expect(searchTitles($this->getJson('/api/v1/properties?district=Block%2010')))->toBe(['Other flat']);
});

it('filters by district text', function () {
    Property::factory()->create(['title' => 'A', 'district' => 'Al Walidiya']);
    Property::factory()->create(['title' => 'B', 'district' => 'Hamra']);

    expect(searchTitles($this->getJson('/api/v1/properties?district=hamra')))->toBe(['B']);
});

it('sorts by most recently added by default', function () {
    Property::factory()->create(['title' => 'Oldest', 'created_at' => now()->subDays(3)]);
    Property::factory()->create(['title' => 'Newest', 'created_at' => now()->subDay()]);
    Property::factory()->create(['title' => 'Middle', 'created_at' => now()->subDays(2)]);

    expect(searchTitles($this->getJson('/api/v1/properties')))->toBe(['Newest', 'Middle', 'Oldest']);
    expect(searchTitles($this->getJson('/api/v1/properties?sort=newest')))->toBe(['Newest', 'Middle', 'Oldest']);
});

it('sorts by price low to high and high to low', function () {
    Property::factory()->create(['title' => 'Mid', 'monthly_price' => 2500]);
    Property::factory()->create(['title' => 'Cheap', 'monthly_price' => 1000]);
    Property::factory()->create(['title' => 'Pricey', 'monthly_price' => 6000]);

    expect(searchTitles($this->getJson('/api/v1/properties?sort=price_asc')))->toBe(['Cheap', 'Mid', 'Pricey']);
    expect(searchTitles($this->getJson('/api/v1/properties?sort=price_desc')))->toBe(['Pricey', 'Mid', 'Cheap']);
});

it('sorts by most viewed', function () {
    Property::factory()->create(['title' => 'Quiet', 'views_count' => 3]);
    Property::factory()->create(['title' => 'Popular', 'views_count' => 250]);
    Property::factory()->create(['title' => 'Medium', 'views_count' => 40]);

    expect(searchTitles($this->getJson('/api/v1/properties?sort=most_viewed')))->toBe(['Popular', 'Medium', 'Quiet']);
});

it('combines filters with sorting', function () {
    Property::factory()->student('girls', 3)->create(['title' => 'Match B', 'monthly_price' => 2200]);
    Property::factory()->student('girls', 3)->create(['title' => 'Match A', 'monthly_price' => 1800]);
    Property::factory()->student('girls', 3)->create(['title' => 'Too pricey', 'monthly_price' => 5000]);
    Property::factory()->student('boys', 3)->create(['title' => 'Wrong category', 'monthly_price' => 2000]);

    $response = $this->getJson('/api/v1/properties?'.http_build_query([
        'property_type' => 'student',
        'housing_type' => 'girls',
        'capacity' => 3,
        'max_price' => 3000,
        'sort' => 'price_asc',
    ]))->assertOk();

    expect(searchTitles($response))->toBe(['Match A', 'Match B']);
});

it('paginates and keeps filters in page links', function () {
    Property::factory()->count(5)->create(['monthly_price' => 2000]);

    $this->getJson('/api/v1/properties?per_page=2&max_price=3000&sort=price_asc')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('links.next', fn (string $url): bool => str_contains($url, 'max_price=3000') && str_contains($url, 'sort=price_asc'));
});

it('rejects invalid filter values', function (string $query, string $field) {
    $this->getJson('/api/v1/properties?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown sort' => ['sort=monthly_price;drop', 'sort'],
    'unknown housing type' => ['housing_type=mixed', 'housing_type'],
    'unknown property type' => ['property_type=villa', 'property_type'],
    'unknown governorate' => ['governorate=Atlantis', 'governorate'],
    'city without governorate' => ['city=Damanhur', 'city'],
    'city outside selected governorate' => ['governorate=Beheira&city=Assuit', 'city'],
    'unknown city in selected governorate' => ['governorate=Beheira&city=UnknownCity', 'city'],
    'negative price' => ['min_price=-5', 'min_price'],
    'inverted budget' => ['min_price=3000&max_price=1000', 'max_price'],
    'inverted occupants' => ['min_capacity=5&max_capacity=2', 'max_capacity'],
    'inverted legacy capacity range' => ['capacity=5&max_capacity=2', 'max_capacity'],
    'negative occupants' => ['capacity=-1', 'capacity'],
    'negative minimum rooms' => ['min_rooms=-1', 'min_rooms'],
    'oversized page' => ['per_page=500', 'per_page'],
]);

it('accepts a lone upper bound without a lower bound', function () {
    $this->getJson('/api/v1/properties?max_price=1000&max_capacity=3')->assertOk();
});
