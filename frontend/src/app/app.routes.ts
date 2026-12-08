import { Routes } from '@angular/router';
import { authenticatedGuard } from './core/auth/authenticated.guard';
import { roleGuard } from './core/auth/role.guard';

export const routes: Routes = [
  {
    path: 'home',
    loadComponent: () => import('./features/home/landing-page.component').then((module) => module.LandingPageComponent),
  },
  {
    path: 'login',
    loadComponent: () => import('./features/auth/login-page.component').then((module) => module.LoginPageComponent),
  },
  {
    path: 'forgot-password',
    loadComponent: () => import('./features/auth/password-reset.component').then((module) => module.PasswordResetComponent),
  },
  {
    path: 'reset-password',
    loadComponent: () => import('./features/auth/password-reset.component').then((module) => module.PasswordResetComponent),
  },
  {
    path: 'account/first-login',
    canActivate: [authenticatedGuard],
    loadComponent: () => import('./features/auth/first-login-password.component').then((module) => module.FirstLoginPasswordComponent),
  },
  {
    path: 'account/profile',
    canActivate: [authenticatedGuard],
    loadComponent: () => import('./features/auth/profile-page.component').then((module) => module.ProfilePageComponent),
  },
  {
    path: 'admin/accounts',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['system_admin'] },
    loadComponent: () => import('./features/admin/account-management.component').then((module) => module.AccountManagementComponent),
  },
  {
    path: 'admin/accounts/create',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['system_admin'] },
    loadComponent: () => import('./features/admin/account-create.component').then((module) => module.CreateAccountComponent),
  },
  {
    path: 'admin/audit-log',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['system_admin'] },
    loadComponent: () => import('./features/admin/account-audit-log.component').then((module) => module.AccountAuditLogComponent),
  },
  {
    path: 'regional-reporting',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['education_officer', 'director'] },
    loadComponent: () => import('./features/reports/regional-reporting.component').then((module) => module.RegionalReportingComponent),
  },
  {
    path: 'workspace',
    canActivate: [authenticatedGuard],
    loadComponent: () =>
      import('./features/workspace/workspace-page.component').then((module) => module.WorkspacePageComponent),
  },
  {
    path: 'assessments',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'director', 'record_officer', 'education_officer', 'student', 'parent'] },
    loadComponent: () => import('./features/assessments/assessment-workspace.component').then((module) => module.AssessmentWorkspaceComponent),
  },
  {
    path: 'students',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'director', 'record_officer'] },
    loadComponent: () => import('./features/students/student-operations.component').then((module) => module.StudentOperationsComponent),
  },
  {
    path: 'parent-registration',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer'] },
    loadComponent: () => import('./features/students/student-parent-registration.component').then((module) => module.StudentParentRegistrationComponent),
  },
  {
    path: 'teachers',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer'] },
    loadComponent: () => import('./features/students/teacher-management.component').then((module) => module.TeacherManagementComponent),
  },
  {
    path: 'classes',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer', 'director'] },
    loadComponent: () => import('./features/students/class-management.component').then((module) => module.ClassManagementComponent),
  },
  {
    path: 'student-mobility',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer', 'director'] },
    loadComponent: () => import('./features/students/student-mobility.component').then((module) => module.StudentMobilityComponent),
  },
  {
    path: 'student-records',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer', 'director', 'student', 'parent'] },
    loadComponent: () => import('./features/students/student-records.component').then((module) => module.StudentRecordsComponent),
  },
  {
    path: 'attendance',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'director', 'education_officer', 'student', 'parent'] },
    loadComponent: () => import('./features/attendance/attendance-workspace.component').then((module) => module.AttendanceWorkspaceComponent),
  },
  {
    path: 'timetable',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'record_officer', 'director', 'education_officer', 'student', 'parent'] },
    loadComponent: () => import('./features/timetables/timetable-workspace.component').then((module) => module.TimetableWorkspaceComponent),
  },
  {
    path: 'exam-schedules',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'record_officer', 'director', 'student', 'parent'] },
    loadComponent: () => import('./features/timetables/exam-schedule-workspace.component').then((module) => module.ExamScheduleWorkspaceComponent),
  },
  {
    path: 'rankings',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['record_officer', 'director'] },
    loadComponent: () => import('./features/assessments/ranking-workspace.component').then((module) => module.RankingWorkspaceComponent),
  },
  {
    path: 'assignments',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'director', 'student', 'parent'] },
    loadComponent: () => import('./features/assignments/assignment-workspace.component').then((module) => module.AssignmentWorkspaceComponent),
  },
  {
    path: 'communication',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
    loadComponent: () => import('./features/communication/communication-workspace.component').then((module) => module.CommunicationWorkspaceComponent),
  },
  {
    path: 'announcements',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
    loadComponent: () => import('./features/communication/announcements-workspace.component').then((module) => module.AnnouncementsWorkspaceComponent),
  },
  {
    path: 'notifications',
    canActivate: [authenticatedGuard, roleGuard],
    data: { roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
    loadComponent: () => import('./features/communication/notifications-workspace.component').then((module) => module.NotificationsWorkspaceComponent),
  },
  { path: '', pathMatch: 'full', redirectTo: 'home' },
  { path: '**', redirectTo: 'workspace' },
];
