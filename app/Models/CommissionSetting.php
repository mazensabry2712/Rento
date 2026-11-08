<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['is_enabled', 'calculation_type', 'rate', 'basis', 'frequency', 'payer', 'currency'])]
class CommissionSetting extends Model
{
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'rate' => 'decimal:4',
        ];
    }
}
