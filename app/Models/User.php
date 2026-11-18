<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'full_name',
    'email',
    'password',
    'role',
    'gender',
    'phone',
    'guardian_phone',
    'secondary_phone',
    'identity_verification_status',
    'avatar_path',
    'national_id',
    'governorate',
    'religion',
    'status',
])]
#[Hidden(['password', 'remember_token', 'national_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'password' => 'hashed',
            'national_id' => 'encrypted',
            'religion' => 'encrypted',
            'role' => UserRole::class,
        ];
    }

    /**
     * Get the student's profile when the user is a student.
     *
     * @return HasOne<StudentProfile, $this>
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /**
     * Get the administrator who last changed this account's moderation status.
     *
     * @return BelongsTo<User, $this>
     */
    public function statusChangedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by_admin_id');
    }

    /**
     * Get the private documents owned by the user.
     *
     * @return HasMany<UserDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(UserDocument::class);
    }

    /**
     * Get properties created by this owner.
     *
     * @return HasMany<Property, $this>
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /**
     * Get the properties this user saved as favorites.
     *
     * @return BelongsToMany<Property, $this>
     */
    public function favoriteProperties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'favorites')->withPivot('created_at');
    }

    /**
     * Company workspaces available to this user.
     *
     * @return HasMany<CompanyMembership, $this>
     */
    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    /**
     * Explicit central RENTO access. Existing Admin users are not promoted automatically.
     *
     * @return HasOne<PlatformMembership, $this>
     */
    public function platformMembership(): HasOne
    {
        return $this->hasOne(PlatformMembership::class);
    }

    /**
     * Company workspace audit events performed by this user.
     *
     * @return HasMany<WorkspaceAuditLog, $this>
     */
    public function workspaceAuditEvents(): HasMany
    {
        return $this->hasMany(WorkspaceAuditLog::class, 'actor_user_id');
    }

    /**
     * Get reviews submitted by this student or tenant.
     *
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
