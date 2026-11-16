<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyWorkspaceAccess
{
    public function __construct(
        private readonly PermissionTeamContext $teamContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication is required.',
            ], 401);
        }

        $company = $request->route('company');

        if (! $company instanceof Company) {
            $company = Company::query()->where('slug', (string) $company)->firstOrFail();
        }

        $isPlatformSuperAdmin = $this->teamContext->isPlatformSuperAdmin($user);

        if (! $isPlatformSuperAdmin) {
            abort_unless($user->role === UserRole::Business, Response::HTTP_FORBIDDEN);
            abort_unless($company->status === 'active', Response::HTTP_FORBIDDEN);
            abort_unless(
                $company->memberships()
                    ->where('user_id', $user->id)
                    ->where('status', 'active')
                    ->exists(),
                Response::HTTP_FORBIDDEN,
            );
        }

        $request->attributes->set('companyWorkspace', $company);
        $request->attributes->set('companyWorkspaceIsPlatformSuperAdmin', $isPlatformSuperAdmin);

        return $this->teamContext->runInCompany(
            (int) $company->id,
            fn (): Response => $next($request),
            $user,
        );
    }
}
