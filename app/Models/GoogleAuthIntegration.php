<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'client_id',
    'is_enabled',
    'last_tested_at',
    'last_test_status',
    'last_test_message',
    'updated_by_admin_id',
])]
class GoogleAuthIntegration extends Model
{
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }
}
