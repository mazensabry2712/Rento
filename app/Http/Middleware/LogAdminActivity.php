<?php

namespace App\Http\Middleware;

use App\Models\AdminActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LogAdminActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || $response->getStatusCode() >= 400
            || ! $request->user()) {
            return $response;
        }

        try {
            AdminActivityLog::query()->create([
                'admin_user_id' => $request->user()->id,
                'action' => strtolower($request->method()),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
                'method' => strtoupper($request->method()),
                'status_code' => $response->getStatusCode(),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Logging must never interrupt a successful administrative action.
        }

        return $response;
    }
}
