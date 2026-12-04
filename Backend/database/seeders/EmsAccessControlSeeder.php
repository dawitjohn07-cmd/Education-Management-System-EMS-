<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class EmsAccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'teacher', 'label' => 'Teacher'],
            ['name' => 'record_officer', 'label' => 'Record Officer'],
            ['name' => 'director', 'label' => 'Director'],
            ['name' => 'student', 'label' => 'Student'],
            ['name' => 'parent', 'label' => 'Parent'],
            ['name' => 'education_officer', 'label' => 'Education Officer'],
            ['name' => 'system_admin', 'label' => 'System Admin'],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(['name' => $role['name']], $role);
        }

        $permissions = [
            ['name' => 'accounts.manage', 'label' => 'Manage staff accounts and access', 'module' => 'accounts'],
            ['name' => 'teachers.create', 'label' => 'Create teacher accounts for assigned school', 'module' => 'accounts'],
            ['name' => 'teachers.manage', 'label' => 'Manage teacher accounts for assigned school', 'module' => 'accounts'],
            ['name' => 'regional_periods.manage', 'label' => 'Manage regional reporting periods', 'module' => 'reports'],
            ['name' => 'regional_periods.map_school_terms', 'label' => 'Map school terms to regional periods', 'module' => 'reports'],
            ['name' => 'regional_subjects.manage', 'label' => 'Manage regional subject catalog', 'module' => 'reports'],
            ['name' => 'regional_subjects.map_school_subjects', 'label' => 'Map school subjects to regional subjects', 'module' => 'reports'],
            ['name' => 'students.view', 'label' => 'View students', 'module' => 'students'],
            ['name' => 'students.manage', 'label' => 'Manage students', 'module' => 'students'],
            ['name' => 'students.promote', 'label' => 'Promote students', 'module' => 'students'],
            ['name' => 'students.transfer', 'label' => 'Request student transfers', 'module' => 'students'],
            ['name' => 'students.transfer.review', 'label' => 'Review student transfers', 'module' => 'students'],
            ['name' => 'students.documents.manage', 'label' => 'Upload student documents', 'module' => 'students'],
            ['name' => 'students.documents.review', 'label' => 'Review student documents', 'module' => 'students'],
            ['name' => 'students.id_cards.manage', 'label' => 'Issue student ID cards', 'module' => 'students'],
            ['name' => 'academics.manage', 'label' => 'Manage academic setup', 'module' => 'academics'],
            ['name' => 'timetables.manage', 'label' => 'Manage timetables', 'module' => 'timetables'],
            ['name' => 'timetables.review', 'label' => 'Review timetables', 'module' => 'timetables'],
            ['name' => 'timetables.view', 'label' => 'View assigned timetable', 'module' => 'timetables'],
            ['name' => 'assignments.manage', 'label' => 'Manage assigned work', 'module' => 'assignments'],
            ['name' => 'assignments.view_school', 'label' => 'View school assignments', 'module' => 'assignments'],
            ['name' => 'announcements.manage', 'label' => 'Publish school announcements', 'module' => 'communication'],
            ['name' => 'attendance.manage', 'label' => 'Manage attendance', 'module' => 'attendance'],
            ['name' => 'attendance.review', 'label' => 'Review attendance', 'module' => 'attendance'],
            ['name' => 'assessments.manage', 'label' => 'Manage assessments', 'module' => 'assessments'],
            ['name' => 'results.manage', 'label' => 'Manage results', 'module' => 'results'],
            ['name' => 'results.view', 'label' => 'View school results', 'module' => 'results'],
            ['name' => 'results.approve', 'label' => 'Approve results', 'module' => 'results'],
            ['name' => 'results.publish', 'label' => 'Publish results', 'module' => 'results'],
            ['name' => 'results.correct', 'label' => 'Review result corrections', 'module' => 'results'],
            ['name' => 'grading.manage', 'label' => 'Manage grading scales', 'module' => 'results'],
            ['name' => 'reports.view_school', 'label' => 'View school reports', 'module' => 'reports'],
            ['name' => 'reports.view_region', 'label' => 'View regional reports', 'module' => 'reports'],
        ];

        foreach ($permissions as $permission) {
            Permission::query()->updateOrCreate(['name' => $permission['name']], $permission);
        }

        $rolePermissions = [
            'teacher' => [
                'students.view',
                'attendance.manage',
                'timetables.view',
                'assignments.manage',
                'assessments.manage',
                'results.manage',
            ],
            'record_officer' => [
                'teachers.create',
                'teachers.manage',
                'students.view',
                'students.manage',
                'students.promote',
                'students.transfer',
                'students.documents.manage',
                'students.id_cards.manage',
                'academics.manage',
                'timetables.manage',
                'announcements.manage',
                'results.view',
                'grading.manage',
                'reports.view_school',
            ],
            'director' => [
                'students.view',
                'students.transfer.review',
                'students.documents.review',
                'academics.manage',
                'timetables.review',
                'assignments.view_school',
                'announcements.manage',
                'assessments.manage',
                'results.view',
                'attendance.review',
                'results.approve',
                'results.publish',
                'results.correct',
                'grading.manage',
                'reports.view_school',
                'regional_periods.map_school_terms',
                'regional_subjects.map_school_subjects',
            ],
            'student' => [],
            'parent' => [],
            'education_officer' => ['results.view', 'reports.view_region', 'regional_periods.manage', 'regional_subjects.manage'],
            'system_admin' => ['accounts.manage'],
        ];

        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->firstOrFail();
            $permissionIds = Permission::query()->whereIn('name', $permissionNames)->pluck('id');
            if ($roleName === 'system_admin') {
                $role->permissions()->sync($permissionIds);
            } else {
                $role->permissions()->syncWithoutDetaching($permissionIds);
                if ($roleName === 'record_officer') {
                    $revokedIds = Permission::query()
                        ->whereIn('name', [
                            'attendance.manage',
                            'attendance.review',
                            'assignments.view_school',
                            'assignments.manage',
                        ])
                        ->pluck('id');
                    $role->permissions()->detach($revokedIds);
                }
            }
        }
    }
}
