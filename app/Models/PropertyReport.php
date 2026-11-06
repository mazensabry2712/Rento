<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int|null $reporter_id
 * @property int|null $created_by_admin_id
 * @property string $reason
 * @property string|null $description
 * @property string $status
 * @property string|null $admin_note
 */
#[Fillable([
    'property_id',
    'reporter_id',
    'created_by_admin_id',
    'reason',
    'description',
    'status',
    'admin_note',
    'resolved_by_admin_id',
    'resolved_at',
])]
class PropertyReport extends Model
{
    /**
     * Property being reported.
     *
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /**
     * User who submitted the report, or null for an admin-created flag.
     *
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * Administrator who created a manual report, if applicable.
     *
     * @return BelongsTo<User, $this>
     */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_admin_id');
    }

    /**
     * Administrator who resolved or dismissed the report.
     *
     * @return BelongsTo<User, $this>
     */
    public function resolvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_admin_id');
    }
}
