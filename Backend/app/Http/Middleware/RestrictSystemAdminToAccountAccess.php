<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictSystemAdminToAccountAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowedRoutes = [
            'auth.me',
            'auth.profile.update',
            'auth.password.update',
            'auth.email.verification-notification',
            'auth.logout',
        ];

        if (
            $user instanceof User
            && $user->hasRole('system_admin')
            && ! $request->routeIs('admin.accounts.*')
            && ! $request->routeIs(...$allowedRoutes)
        ) {
            return new JsonResponse(['message' => 'System Admin accounts are limited to account and access management.'], 403);
        }

        return $next($request);
    }
}
