<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id', 'property_id', 'payer_user_id', 'rent_amount', 'commission_base',
    'commission_rate', 'gross_amount', 'discount_percentage', 'discount_amount',
    'net_amount', 'currency', 'settings_snapshot', 'status', 'accrued_at', 'paid_at',
])]
class CommissionEntry extends Model
{
    protected function casts(): array
    {
        return [
            'rent_amount' => 'decimal:2',
            'commission_base' => 'decimal:2',
            'commission_rate' => 'decimal:4',
            'gross_amount' => 'decimal:2',
            'discount_percentage' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'settings_snapshot' => 'array',
            'accrued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }
}
