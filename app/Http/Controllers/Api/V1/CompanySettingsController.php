<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Services\Workspaces\PermissionTeamContext;
use App\Services\Workspaces\CompanyWorkspaceMutationGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompanySettingsController extends Controller
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
        private readonly CompanyWorkspaceMutationGuard $mutationGuard,
    ) {}

    public function show(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.settings.view');

        return response()->json([
            'success' => true,
            'data' => [
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'status' => $company->status,
                    'contact_email' => $company->contact_email,
                    'contact_phone' => $company->contact_phone,
                ],
            ],
            'capabilities' => [
                'settings_update' => $this->hasPermission($actor, 'company.settings.update'),
            ],
        ]);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        $this->ensurePermission($actor, 'company.settings.update');

        foreach (['name', 'contact_email', 'contact_phone'] as $field) {
            if (! $request->exists($field) || ! is_string($request->input($field))) {
                continue;
            }

            $value = trim($request->input($field));
            if ($field !== 'name' && $value === '') {
                $value = null;
            }

            $request->merge([$field => $value]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:180'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);

        if ($validated === []) {
            return response()->json([
                'success' => false,
                'message' => 'لم يتم إرسال أي بيانات لتحديثها.',
            ], 422);
        }

        $updatedCompany = DB::transaction(function () use ($company, $validated, $actor, $request): Company {
            $this->mutationGuard->lockActiveWorkspace($company, $actor);
            $this->ensurePermission($actor, 'company.settings.update');

            $lockedCompany = Company::query()
                ->whereKey($company->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedCompany->fill($validated);
            $changedFields = array_values(array_keys($lockedCompany->getDirty()));

            if ($changedFields !== []) {
                $lockedCompany->save();

                WorkspaceAuditLog::query()->create([
                    'company_id' => $lockedCompany->id,
                    'actor_user_id' => $actor->id,
                    'event' => 'company.settings_updated',
                    'metadata' => ['changed_fields' => $changedFields],
                    'ip_address' => $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                    'created_at' => now(),
                ]);
            }

            return $lockedCompany->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ إعدادات الشركة.',
            'data' => [
                'company' => [
                    'id' => $updatedCompany->id,
                    'name' => $updatedCompany->name,
                    'slug' => $updatedCompany->slug,
                    'status' => $updatedCompany->status,
                    'contact_email' => $updatedCompany->contact_email,
                    'contact_phone' => $updatedCompany->contact_phone,
                ],
            ],
        ]);
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return $this->teamContext->isPlatformSuperAdmin($user)
            || $user->can($permission);
    }

    private function ensurePermission(User $user, string $permission): void
    {
        abort_unless($this->hasPermission($user, $permission), 403);
    }
}
