<?php

namespace App\Models;

use Database\Factories\StudentProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @use HasFactory<StudentProfileFactory>
 */
#[Fillable([
    'user_id',
    'college',
    'university',
    'academic_year',
    'smoking_status',
    'verification_status',
    'verified_at',
    'verified_by_admin_id',
    'rejection_reason',
])]
class StudentProfile extends Model
{
    use HasFactory;

    /**
     * Get the student who owns the profile.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the administrator who verified the profile.
     *
     * @return BelongsTo<User, $this>
     */
    public function verifiedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_admin_id');
    }
}
