<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'booking_id',
    'provider',
    'purpose',
    'status',
    'base_amount',
    'discount_amount',
    'amount',
    'refunded_amount',
    'currency',
    'mode',
    'merchant_order_id',
    'provider_session_id',
    'provider_order_id',
    'transaction_id',
    'payment_method',
    'provider_status',
    'checkout_url',
    'provider_metadata',
    'paid_at',
    'expires_at',
])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'provider_metadata' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
