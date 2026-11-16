<?php

use App\Http\Middleware\EnsureAdminWebAccess;
use App\Http\Middleware\EnsureApprovedUser;
use App\Http\Middleware\EnsureCompanyWorkspaceAccess;
use App\Http\Middleware\EnsurePlatformPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\LogAdminActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('admin.login'),
        );

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'account.approved' => EnsureApprovedUser::class,
            'admin.web' => EnsureAdminWebAccess::class,
            'admin.activity' => LogAdminActivity::class,
            'platform.permission' => EnsurePlatformPermission::class,
            'company.workspace' => EnsureCompanyWorkspaceAccess::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], $exception->status);
        });
    })->create();
