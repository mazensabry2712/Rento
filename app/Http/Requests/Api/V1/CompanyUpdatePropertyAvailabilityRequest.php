<?php

namespace App\Http\Requests\Api\V1;

use App\Services\Workspaces\PermissionTeamContext;

class CompanyUpdatePropertyAvailabilityRequest extends UpdatePropertyAvailabilityRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user || ! $this->route('company')) {
            return false;
        }

        return app(PermissionTeamContext::class)->isPlatformSuperAdmin($user)
            || $user->can('company.properties.update');
    }
}
