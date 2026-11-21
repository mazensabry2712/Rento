<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property string $title
 * @property string $slug
 * @property bool $is_approved
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reviewed_at
 */
#[Fillable([
    'user_id',
    'title',
    'monthly_price',
    'air_conditioning',
    'has_elevator',
    'floor_number',
    'deposit_amount',
    'deposit_terms',
    'deposit_is_offer',
    'is_hidden',
    'rooms_count',
    'bathrooms_count',
    'property_type',
    'district',
    'governorate',
    'city',
    'address_description',
    'notes',
    'latitude',
    'longitude',
    'capacity',
    'housing_type',
    'is_approved',
    'status',
    'cancellation_reason',
    'cancelled_at',
    'cancelled_by_user_id',
    'submitted_at',
    'rejection_reason',
    'reviewed_by_admin_id',
    'reviewed_at',
    'availability_status',
    'slug',
])]
class Property extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Sort keys accepted by the public search, mapped to their ordering columns.
     *
     * @var array<string, list<array{0: string, 1: string}>>
     */
    public const SEARCH_SORTS = [
        'newest' => [['properties.created_at', 'desc']],
        'price_asc' => [['properties.monthly_price', 'asc'], ['properties.created_at', 'desc']],
        'price_desc' => [['properties.monthly_price', 'desc'], ['properties.created_at', 'desc']],
        'most_viewed' => [['properties.views_count', 'desc'], ['properties.created_at', 'desc']],
    ];

    /** Fixed SQL expression for the count of occupied (approved) beds across legacy property-only bookings. */
    public const APPROVED_BOOKINGS_COUNT_SQL = "(select coalesce(sum(bookings.beds_count), 0) from bookings where bookings.property_id = properties.id and bookings.status = 'approved' and bookings.occupancy_released_at is null)";

    /** Fixed SQL expression for whether a property has any active room inventory. */
    public const ACTIVE_ROOM_EXISTS_SQL = 'exists (select 1 from property_rooms where property_rooms.property_id = properties.id and property_rooms.is_active = 1)';

    /** Fixed SQL expression for whether a property has a room inventory, even if all rooms are inactive. */
    public const ROOM_INVENTORY_EXISTS_SQL = 'exists (select 1 from property_rooms where property_rooms.property_id = properties.id)';

    /** Fixed SQL expression for the total capacity of active rooms. */
    public const ACTIVE_ROOM_CAPACITY_SQL = '(select coalesce(sum(property_rooms.beds_count), 0) from property_rooms where property_rooms.property_id = properties.id and property_rooms.is_active = 1)';

    /** Fixed SQL expression for the approved occupied beds in active rooms only. */
    public const ACTIVE_ROOM_OCCUPIED_BEDS_SQL = "(select coalesce(sum(bookings.beds_count), 0) from bookings where bookings.property_id = properties.id and bookings.status = 'approved' and bookings.occupancy_released_at is null and bookings.room_id in (select property_rooms.id from property_rooms where property_rooms.property_id = properties.id and property_rooms.is_active = 1))";

    /** Remaining capacity for room-based listings, falling back to the legacy property capacity. */
    public const REMAINING_SPOTS_SQL = '(case when '.self::ROOM_INVENTORY_EXISTS_SQL.' then '.self::ACTIVE_ROOM_CAPACITY_SQL.' - '.self::ACTIVE_ROOM_OCCUPIED_BEDS_SQL.' else (properties.capacity - '.self::APPROVED_BOOKINGS_COUNT_SQL.') end)';

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'has_elevator' => 'boolean',
            'floor_number' => 'integer',
            'deposit_amount' => 'decimal:2',
            'deposit_is_offer' => 'boolean',
            'is_hidden' => 'boolean',
            'is_approved' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Property $property): void {
            // One permanent code belongs to this listing record only.
            // Capacity never creates child codes.
            $registryId = DB::table('property_code_registry')->insertGetId([
                'property_id' => null,
                'code' => 'TMP-'.Str::random(20),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $property->setAttribute('code', self::formatPropertyCode($registryId));

            DB::table('property_code_registry')
                ->where('id', $registryId)
                ->update([
                    'code' => $property->code,
                    'updated_at' => now(),
                ]);

            if (! filled($property->slug)) {
                $baseSlug = Str::slug($property->title) ?: 'property';
                $property->slug = $baseSlug.'-'.Str::lower(Str::random(8));
            }
        });

        static::created(function (Property $property): void {
            DB::table('property_code_registry')
                ->where('code', $property->code)
                ->whereNull('property_id')
                ->update([
                    'property_id' => $property->getKey(),
                    'updated_at' => now(),
                ]);
        });
    }

    private static function formatPropertyCode(int $registryId): string
    {
        return 'RNT-'.str_pad((string) $registryId, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Get the owner of the property.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the company workspace that owns this listing, when it is company-managed.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get the administrator who last reviewed the property.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_admin_id');
    }

    /**
     * Get the individually priced rooms attached to this property.
     *
     * @return HasMany<PropertyRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(PropertyRoom::class)
            ->withSum([
                'bookings as approved_booked_beds_count' => fn (Builder $bookings) => $bookings
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at'),
                'bookings as reserved_booked_beds_count' => fn (Builder $bookings) => $bookings
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at'),
            ], 'beds_count')
            ->with('beds')
            ->orderBy('id');
    }

    /**
     * Get the photos attached to this property.
     *
     * @return HasMany<PropertyPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('sort_order');
    }

    /**
     * Get the amenities attached to this property.
     *
     * @return BelongsToMany<Amenity, $this>
     */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)->withTimestamps();
    }

    /**
     * Get the deduplicated view records for this property.
     *
     * @return HasMany<PropertyView, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(PropertyView::class);
    }

    /**
     * Get booking requests submitted for this property.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get every review submitted for this property.
     *
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get only reviews approved for public display.
     *
     * @return HasMany<Review, $this>
     */
    public function approvedReviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('status', 'approved');
    }

    /**
     * Include an aggregate based only on publicly approved reviews.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function withApprovedReviewSummary(Builder $query): void
    {
        $approved = fn (Builder $reviews) => $reviews->where('status', 'approved');

        $query
            ->withAvg(['reviews as rating_average' => $approved], 'rating')
            ->withCount(['reviews as reviews_count' => $approved]);
    }

    public function getApprovalStatusAttribute(): string
    {
        return $this->status;
    }

    /**
     * Limit the query to properties an admin has approved for public display.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('properties.is_approved', true)
            ->where('properties.status', 'approved');
    }

    /**
     * Limit the query to properties that are still open for new tenants.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('properties.availability_status', 'available');
    }

    /**
     * Individual listings remain unchanged. Company listings are public only while
     * their workspace is active; soft-deleted companies are excluded as well.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function activeCompany(Builder $query): void
    {
        $query->where(function (Builder $companyQuery): void {
            $companyQuery->whereNull('properties.company_id')
                ->orWhereHas('company', fn (Builder $company) => $company
                    ->where('companies.status', 'active'));
        });
    }

    /**
     * Add approved booking record and occupied-bed totals to each property result.
     * Pending, rejected and cancelled requests do not consume capacity.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function withApprovedBookingsCount(Builder $query): void
    {
        $approved = fn (Builder $bookings) => $bookings->where('status', 'approved');
        $occupying = fn (Builder $bookings) => $bookings
            ->where('status', 'approved')
            ->whereNull('occupancy_released_at');

        $query
            ->withCount(['bookings as approved_bookings_count' => $approved])
            ->withSum(['bookings as approved_booked_beds_count' => $occupying], 'beds_count');
    }

    /**
     * Hide student properties that have no remaining places.
     * Regular tenant apartments have no numeric capacity and remain unaffected.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function hasAvailableSpots(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->where(function (Builder $roomBased): void {
                $roomBased->whereRaw(self::ROOM_INVENTORY_EXISTS_SQL)
                    ->whereRaw(self::REMAINING_SPOTS_SQL.' > 0');
            })->orWhere(function (Builder $legacy): void {
                $legacy->whereRaw('not '.self::ROOM_INVENTORY_EXISTS_SQL)
                    ->where(function (Builder $capacity): void {
                        $capacity->whereNull('properties.capacity')
                            ->orWhereRaw('(properties.capacity - '.self::APPROVED_BOOKINGS_COUNT_SQL.') > 0');
                    });
            });
        });
    }

    /**
     * Restrict property discovery to listings available to the authenticated role.
     * Students can browse both categories; regular tenants can browse apartments only.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $viewer): void
    {
        if ($viewer?->role === UserRole::Tenant) {
            $query->where('properties.property_type', 'tenant');
        }

        if ($viewer?->role?->canManageProperties()) {
            $query->where('properties.user_id', '!=', $viewer->id);
        }
    }

    /**
     * Apply the validated public search filters.
     *
     * @param  Builder<Property>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function applySearchFilters(Builder $query, array $filters): void
    {
        $minimumAvailableSpots = max(
            (int) ($filters['capacity'] ?? 0),
            (int) ($filters['min_capacity'] ?? 0),
        );
        $remainingSpotsSql = self::REMAINING_SPOTS_SQL;

        $query
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.self::escapeLikeWildcards(trim((string) $filters['q'])).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->whereRaw("properties.title like ? escape '!'", [$term])
                        ->orWhereRaw("properties.code like ? escape '!'", [$term])
                        ->orWhereRaw("properties.district like ? escape '!'", [$term])
                        ->orWhereRaw("properties.notes like ? escape '!'", [$term]);
                });
            })
            ->when(filled($filters['district'] ?? null), function (Builder $query) use ($filters): void {
                $query->whereRaw("properties.district like ? escape '!'", [
                    '%'.self::escapeLikeWildcards(trim((string) $filters['district'])).'%',
                ]);
            })
            ->when(filled($filters['governorate'] ?? null), fn (Builder $query) => $query->where('properties.governorate', $filters['governorate']))
            ->when(filled($filters['city'] ?? null), fn (Builder $query) => $query->where('properties.city', $filters['city']))
            ->when(isset($filters['min_price']), fn (Builder $query) => $query->where('properties.monthly_price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $query) => $query->where('properties.monthly_price', '<=', $filters['max_price']))
            ->when(isset($filters['min_rooms']), fn (Builder $query) => $query->where('properties.rooms_count', '>=', $filters['min_rooms']))
            ->when(
                $minimumAvailableSpots > 0,
                fn (Builder $query) => $query->whereRaw($remainingSpotsSql.' >= ?', [$minimumAvailableSpots]),
            )
            ->when(isset($filters['property_type']), fn (Builder $query) => $query->where('properties.property_type', $filters['property_type']))
            ->when(isset($filters['housing_type']), fn (Builder $query) => $query->where('properties.housing_type', $filters['housing_type']))
            ->when(isset($filters['air_conditioning']), function (Builder $query) use ($filters): void {
                $activeRooms = fn (Builder $rooms) => $rooms->where('is_active', true);
                $roomsWithAc = fn (Builder $rooms) => $rooms
                    ->where('is_active', true)
                    ->where('has_ac', true);

                if ($filters['air_conditioning'] === 'air_conditioned') {
                    $query->where(function (Builder $query) use ($activeRooms, $roomsWithAc): void {
                        $query->whereHas('rooms', $roomsWithAc)
                            ->orWhere(function (Builder $propertyQuery) use ($activeRooms): void {
                                $propertyQuery->whereDoesntHave('rooms', $activeRooms)
                                    ->where('properties.air_conditioning', 'air_conditioned');
                            });
                    });

                    return;
                }

                $query->where(function (Builder $query) use ($activeRooms, $roomsWithAc): void {
                    $query->where(function (Builder $roomQuery) use ($activeRooms, $roomsWithAc): void {
                        $roomQuery->whereHas('rooms', $activeRooms)
                            ->whereDoesntHave('rooms', $roomsWithAc);
                    })->orWhere(function (Builder $propertyQuery) use ($activeRooms): void {
                        $propertyQuery->whereDoesntHave('rooms', $activeRooms)
                            ->where('properties.air_conditioning', 'normal');
                    });
                });
            });
    }

    /**
     * Escape SQL LIKE wildcards using the same character declared by ESCAPE '!'.
     */
    private static function escapeLikeWildcards(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Order by one of the whitelisted search sorts; unknown keys fall back to newest.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function applySearchSort(Builder $query, ?string $sort): void
    {
        $orderings = self::SEARCH_SORTS[$sort] ?? self::SEARCH_SORTS['newest'];

        foreach ($orderings as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        $query->orderByDesc('properties.id');
    }
}
