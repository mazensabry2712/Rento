<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'project_id',
    'service_account_json',
    'is_enabled',
    'last_tested_at',
    'last_test_status',
    'last_test_message',
    'updated_by_admin_id',
])]
class FirebaseIntegration extends Model
{
    protected $hidden = [
        'service_account_json',
    ];

    protected function casts(): array
    {
        return [
            'service_account_json' => 'encrypted',
            'is_enabled' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }
}
