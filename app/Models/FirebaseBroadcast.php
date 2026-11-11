<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'created_by_admin_id',
    'audience',
    'title',
    'body',
    'recipient_count',
    'processed_count',
    'status',
    'started_at',
    'completed_at',
])]
class FirebaseBroadcast extends Model
{
    protected function casts(): array
    {
        return [
            'recipient_count' => 'integer',
            'processed_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_admin_id');
    }
}
