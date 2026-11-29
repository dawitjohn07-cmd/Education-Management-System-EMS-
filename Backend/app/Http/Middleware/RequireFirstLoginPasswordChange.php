<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireFirstLoginPasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->is_active === false && ! $request->routeIs('auth.logout')) {
            return new JsonResponse([
                'message' => 'This account is inactive.',
                'code' => 'account_inactive',
            ], 403);
        }
        if (
            $user instanceof User
            && $user->must_change_password
            && ! $request->routeIs('auth.me', 'auth.password.update', 'auth.logout')
        ) {
            return new JsonResponse([
                'message' => 'Set a new password before using the EMS.',
                'code' => 'password_change_required',
            ], 423);
        }

        return $next($request);
    }
}
