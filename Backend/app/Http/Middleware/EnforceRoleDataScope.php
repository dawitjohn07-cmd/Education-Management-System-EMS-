<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceRoleDataScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->hasRole('system_admin')) {
            $allowedRoutes = [
                'auth.me',
                'auth.profile.update',
                'auth.password.update',
                'auth.email.verification-notification',
                'auth.logout',
            ];

            if (! $request->routeIs('admin.accounts.*') && ! $request->routeIs(...$allowedRoutes)) {
                return new JsonResponse(['message' => 'System Admin accounts are limited to account and access management.'], 403);
            }
        }

        if ($user instanceof User && $user->hasRole('record_officer')) {
            $schoolIds = $user->schools()
                ->wherePivot('status', 'active')
                ->orderBy('schools.id')
                ->pluck('schools.id');

            if ($schoolIds->count() !== 1) {
                return new JsonResponse(['message' => 'Your account must have exactly one active school assignment. Contact the System Admin.'], 403);
            }

            $assignedSchoolId = (int) $schoolIds->first();
            if ($request->filled('school_id') && (int) $request->input('school_id') !== $assignedSchoolId) {
                abort(404);
            }

            $routeSchool = $request->route('school');
            $isTransferDestinationLookup = $request->routeIs('student-mobility.destinations.academic-options');
            if (! $isTransferDestinationLookup && $routeSchool instanceof School && (int) $routeSchool->id !== $assignedSchoolId) {
                abort(404);
            }

            $request->attributes->set('record_officer_school_id', $assignedSchoolId);
            if (! $request->routeIs(
                'students.index',
                'students.store',
                'students.parent-registration-options',
                'students.school-parents.index',
                'students.school-parents.update',
                'students.school-parents.destroy',
                'students.school-parents.students.store',
                'students.parents.store',
                'schools.parents.store',
                'students.update',
                'students.destroy',
                'teachers.store',
                'teachers.index',
                'teachers.update',
                'teachers.destroy',
            )) {
                $request->merge(['school_id' => $assignedSchoolId]);
            }
        }

        return $next($request);
    }
}
