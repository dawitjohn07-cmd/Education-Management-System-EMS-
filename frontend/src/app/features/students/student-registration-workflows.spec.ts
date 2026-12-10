import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Observable, Subject, of, throwError } from 'rxjs';
import { ActivatedRouteSnapshot, Router, RouterStateSnapshot, UrlTree, provideRouter } from '@angular/router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../../app';
import { routes } from '../../app.routes';
import { AuthService } from '../../core/auth/auth.service';
import { roleGuard } from '../../core/auth/role.guard';
import { AssignmentApiService } from '../assignments/assignment-api.service';
import { AssignmentWorkspaceComponent } from '../assignments/assignment-workspace.component';
import { AttendanceWorkspaceComponent } from '../attendance/attendance-workspace.component';
import { CommunicationWorkspaceComponent } from '../communication/communication-workspace.component';
import { CommunicationApiService } from '../communication/communication-api.service';
import { AccountManagementComponent } from '../admin/account-management.component';
import { AccountManagementService } from '../admin/account-management.service';
import type { ManagedAccount } from '../admin/account-management.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { RegionalReportingService } from '../reports/regional-reporting.service';
import { TimetableApiService } from '../timetables/timetable-api.service';
import { WorkspacePageComponent } from '../workspace/workspace-page.component';
import { AcademicOptions, ParentRegistrationStudentOption, StudentApiService, StudentView } from './student-api.service';
import { StudentOperationsComponent } from './student-operations.component';
import { StudentParentRegistrationComponent } from './student-parent-registration.component';
import { TeacherManagementComponent } from './teacher-management.component';
import { ClassManagementComponent } from './class-management.component';

const eligibleStudent: ParentRegistrationStudentOption = {
  id: 3,
  registration_number: 'ST-003',
  first_name: 'Alemu',
  middle_name: null,
  last_name: 'Bekele',
};
const secondEligibleStudent: ParentRegistrationStudentOption = {
  id: 4,
  registration_number: 'ST-004',
  first_name: 'Hana',
  middle_name: null,
  last_name: 'Abebe',
};

const registeredParent = {
  data: {
    id: 5,
    student_ids: [eligibleStudent.id],
    first_name: 'Marta',
    last_name: 'Bekele',
    email: 'marta@example.test',
  },
  message: 'Parent account registered and linked to the selected students.',
};

function recordOfficerAuth() {
  return {
    currentUser: signal({
      id: 1,
      name: 'Record Officer',
      email: 'officer@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['record_officer'],
      schools: [{ id: 2, name: 'Menelik' }],
    }),
  };
}



describe('Record Officer school-scoped workspaces', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('loads a student own attendance history without requesting staff attendance sessions', async () => {
    const studentAuth = {
      currentUser: signal({
        id: 33,
        name: 'Student User',
        email: 'student@example.test',
        email_verified: true,
        must_change_password: false,
        roles: ['student'],
        schools: [],
      }),
    };
    const http = { get: vi.fn((url: string) => of({ data: url.endsWith('/records') ? [] : [] })) };
    const assessmentsApi = { myResults: vi.fn(() => of({ data: { student: { id: 33 } } })) };
    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: studentAuth },
        { provide: StudentApiService, useValue: {} },
        { provide: AssessmentApiService, useValue: assessmentsApi },
        { provide: HttpClient, useValue: http },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    fixture.detectChanges();

    expect(assessmentsApi.myResults).toHaveBeenCalledTimes(1);
    expect(http.get).toHaveBeenCalledTimes(1);
    expect(http.get).toHaveBeenCalledWith(expect.stringMatching(/\/attendance\/students\/33\/records$/));
    expect(http.get).not.toHaveBeenCalledWith(expect.stringMatching(/\/attendance\/sessions/), expect.anything());
    expect(fixture.componentInstance.error()).toBeNull();
  });

  it('loads only a parent linked child attendance history and blocks unlinked child IDs', async () => {
    const parentAuth = {
      currentUser: signal({
        id: 44,
        name: 'Parent User',
        email: 'parent@example.test',
        email_verified: true,
        must_change_password: false,
        roles: ['parent'],
        schools: [],
      }),
    };
    const children = [
      { id: 51, registration_number: 'ST-051', first_name: 'A', middle_name: '', last_name: 'One' },
      { id: 52, registration_number: 'ST-052', first_name: 'B', middle_name: '', last_name: 'Two' },
    ];
    const http = { get: vi.fn((_url: string) => of({ data: [] })) };
    const assessmentsApi = { children: vi.fn(() => of({ data: children })) };
    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: parentAuth },
        { provide: StudentApiService, useValue: {} },
        { provide: AssessmentApiService, useValue: assessmentsApi },
        { provide: HttpClient, useValue: http },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(assessmentsApi.children).toHaveBeenCalledTimes(1);
    expect(http.get).toHaveBeenCalledTimes(1);
    expect(http.get).toHaveBeenLastCalledWith(expect.stringMatching(/\/attendance\/students\/51\/records$/));
    expect(http.get).not.toHaveBeenCalledWith(expect.stringMatching(/\/attendance\/sessions/), expect.anything());

    component.loadHistory(999);
    expect(http.get).toHaveBeenCalledTimes(1);
    expect(component.error()).toContain('child linked to your parent account');

    component.loadHistory(52);
    expect(http.get).toHaveBeenCalledTimes(2);
    expect(http.get).toHaveBeenLastCalledWith(expect.stringMatching(/\/attendance\/students\/52\/records$/));
  });

  it('removes Attendance from Record Officer navigation and denies direct /attendance route access while keeping authorized roles', async () => {
    const authMock = {
      ...recordOfficerAuth(),
      loadCurrentUser: vi.fn(() => of(recordOfficerAuth().currentUser())),
    };
    await TestBed.configureTestingModule({
      imports: [App, AttendanceWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: authMock },
        { provide: StudentApiService, useValue: {} },
        { provide: AssessmentApiService, useValue: {} },
        { provide: HttpClient, useValue: { get: vi.fn(), post: vi.fn() } },
        provideRouter(routes),
      ],
    }).compileComponents();

    const appFixture = TestBed.createComponent(App);
    appFixture.detectChanges();
    const recordOfficerMenuPaths = appFixture.componentInstance.menuGroups()
      .flatMap((group) => group.items.map((item) => item.path));
    expect(recordOfficerMenuPaths).not.toContain('/attendance');
    expect(recordOfficerMenuPaths).toContain('/students');
    expect(recordOfficerMenuPaths).toContain('/rankings');
    expect(recordOfficerMenuPaths).toContain('/timetable');
    expect(recordOfficerMenuPaths).toContain('/student-records');

    const attendanceRoute = routes.find((route) => route.path === 'attendance');
    expect(attendanceRoute).toBeDefined();
    expect(attendanceRoute?.data?.['roles']).not.toContain('record_officer');
    expect(attendanceRoute?.data?.['roles']).not.toContain('education_officer');
    expect(attendanceRoute?.data?.['roles']).toEqual(
      expect.arrayContaining(['teacher', 'director', 'student', 'parent']),
    );

    const guardResult = await new Promise<boolean | UrlTree>((resolve) => {
      const obs = TestBed.runInInjectionContext(() =>
        roleGuard(
          { data: attendanceRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
          { url: '/attendance' } as RouterStateSnapshot,
        ),
      ) as Observable<boolean | UrlTree>;
      obs.subscribe((result) => resolve(result));
    });
    const router = TestBed.inject(Router);
    expect(guardResult).toBeInstanceOf(UrlTree);
    expect(router.serializeUrl(guardResult as UrlTree)).toBe('/workspace');

    const http = TestBed.inject(HttpClient) as unknown as { get: ReturnType<typeof vi.fn>; post: ReturnType<typeof vi.fn> };
    http.get.mockClear();
    http.post.mockClear();
    const attendanceFixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    attendanceFixture.detectChanges();
    expect(http.get).not.toHaveBeenCalled();
    expect(http.post).not.toHaveBeenCalled();
    expect(attendanceFixture.componentInstance.error()).toContain('not available for the Record Officer role');

    // Authorized roles remain permitted by the route guard
    for (const allowedRole of ['teacher', 'director', 'student', 'parent']) {
      authMock.loadCurrentUser.mockReturnValueOnce(of({
        ...recordOfficerAuth().currentUser(),
        roles: [allowedRole],
      }));
      const allowedResult = await new Promise<boolean | UrlTree>((resolve) => {
        const obs = TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: attendanceRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: '/attendance' } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>;
        obs.subscribe((result) => resolve(result));
      });
      expect(allowedResult).toBe(true);
    }
  });

  it('removes Assignments from Record Officer navigation and denies direct /assignments route access while keeping authorized roles', async () => {
    const authMock = {
      ...recordOfficerAuth(),
      loadCurrentUser: vi.fn(() => of(recordOfficerAuth().currentUser())),
    };
    const assignmentApi = { index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })) };

    await TestBed.configureTestingModule({
      imports: [App, AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: authMock },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: assignmentApi },
        provideRouter(routes),
      ],
    }).compileComponents();

    const appFixture = TestBed.createComponent(App);
    appFixture.detectChanges();
    const recordOfficerMenuPaths = appFixture.componentInstance.menuGroups()
      .flatMap((group) => group.items.map((item) => item.path));
    expect(recordOfficerMenuPaths).not.toContain('/assignments');

    const assignmentsRoute = routes.find((route) => route.path === 'assignments');
    expect(assignmentsRoute).toBeDefined();
    expect(assignmentsRoute?.data?.['roles']).not.toContain('record_officer');
    expect(assignmentsRoute?.data?.['roles']).toEqual(
      expect.arrayContaining(['teacher', 'student', 'parent']),
    );

    const guardResult = await new Promise<boolean | UrlTree>((resolve) => {
      const obs = TestBed.runInInjectionContext(() =>
        roleGuard(
          { data: assignmentsRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
          { url: '/assignments' } as RouterStateSnapshot,
        ),
      ) as Observable<boolean | UrlTree>;
      obs.subscribe((result) => resolve(result));
    });
    const router = TestBed.inject(Router);
    expect(guardResult).toBeInstanceOf(UrlTree);
    expect(router.serializeUrl(guardResult as UrlTree)).toBe('/workspace');

    const assignmentFixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    assignmentFixture.detectChanges();
    expect(assignmentApi.index).not.toHaveBeenCalled();
    expect(assignmentFixture.componentInstance.error()).toContain('not available for the Record Officer role');

    for (const allowedRole of ['teacher', 'student', 'parent']) {
      authMock.loadCurrentUser.mockReturnValueOnce(of({
        ...recordOfficerAuth().currentUser(),
        roles: [allowedRole],
      }));
      const allowedResult = await new Promise<boolean | UrlTree>((resolve) => {
        const obs = TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: assignmentsRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: '/assignments' } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>;
        obs.subscribe((result) => resolve(result));
      });
      expect(allowedResult).toBe(true);
    }
  });

  it('removes Assignments and Classes from Director navigation and route access while preserving authorized roles', async () => {
    const directorUser = {
      id: 81,
      name: 'School Director',
      email: 'director@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['director'],
      schools: [{ id: 1, name: 'Menelik' }],
      regions: [{ id: 1, name: 'Addis Ababa' }],
    };
    const authMock = {
      currentUser: signal(directorUser),
      loadCurrentUser: vi.fn(() => of(directorUser)),
      isAuthenticated: vi.fn(() => true),
      hasRole: vi.fn((role: string) => directorUser.roles.includes(role)),
    };
    const assignmentApi = { index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })) };
    const studentApi = {
      academicOptions: vi.fn(() => of({
        data: {
          school: { id: 1, name: 'Menelik' },
          academic_years: [],
          grade_levels: [],
          subjects: [],
          class_subjects: [],
          teachers: [],
          classes: [],
        } as AcademicOptions,
      })),
    };

    await TestBed.configureTestingModule({
      imports: [App, AssignmentWorkspaceComponent, ClassManagementComponent],
      providers: [
        { provide: AuthService, useValue: authMock },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: assignmentApi },
        { provide: StudentApiService, useValue: studentApi },
        {
          provide: CommunicationApiService,
          useValue: {
            unreadMessagesCount: signal(0),
            unreadNotificationsCount: signal(0),
            refreshUnreadCounts: vi.fn(() => of({ unread_messages: 0, unread_notifications: 0 })),
            resetUnreadCounts: vi.fn(),
          },
        },
        provideRouter(routes),
      ],
    }).compileComponents();

    const appFixture = TestBed.createComponent(App);
    appFixture.detectChanges();
    const directorMenuPaths = appFixture.componentInstance.menuItems().map((item) => item.path);
    expect(directorMenuPaths).not.toContain('/assignments');
    expect(directorMenuPaths).not.toContain('/classes');
    expect(directorMenuPaths).toEqual(expect.arrayContaining([
      '/regional-reporting',
      '/assessments',
      '/attendance',
      '/timetable',
      '/exam-schedules',
      '/students',
      '/student-mobility',
      '/student-records',
      '/rankings',
      '/communication',
      '/announcements',
      '/notifications',
      '/account/profile',
    ]));

    const assignmentsRoute = routes.find((route) => route.path === 'assignments');
    const classesRoute = routes.find((route) => route.path === 'classes');
    expect(assignmentsRoute?.data?.['roles']).not.toContain('director');
    expect(classesRoute?.data?.['roles']).not.toContain('director');
    expect(assignmentsRoute?.data?.['roles']).toEqual(expect.arrayContaining(['teacher', 'student', 'parent']));
    expect(classesRoute?.data?.['roles']).toEqual(['record_officer']);

    const router = TestBed.inject(Router);
    for (const [routeConfig, url] of [
      [assignmentsRoute, '/assignments'],
      [classesRoute, '/classes'],
    ] as const) {
      const guardResult = await new Promise<boolean | UrlTree>((resolve) => {
        const obs = TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: routeConfig?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>;
        obs.subscribe((result) => resolve(result));
      });
      expect(guardResult).toBeInstanceOf(UrlTree);
      expect(router.serializeUrl(guardResult as UrlTree)).toBe('/workspace');
    }

    const assignmentFixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    assignmentFixture.detectChanges();
    expect(assignmentApi.index).not.toHaveBeenCalled();
    expect(assignmentFixture.componentInstance.error()).toContain('not available for the Director role');

    const classFixture = TestBed.createComponent(ClassManagementComponent);
    classFixture.detectChanges();
    expect(studentApi.academicOptions).not.toHaveBeenCalled();
    expect(classFixture.componentInstance.optionsError()).toContain('not available for the Director role');

    for (const allowedRole of ['teacher', 'student', 'parent']) {
      authMock.loadCurrentUser.mockReturnValueOnce(of({ ...directorUser, roles: [allowedRole] }));
      const allowedResult = await new Promise<boolean | UrlTree>((resolve) => {
        const obs = TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: assignmentsRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: '/assignments' } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>;
        obs.subscribe((result) => resolve(result));
      });
      expect(allowedResult).toBe(true);
    }

    authMock.loadCurrentUser.mockReturnValueOnce(of({ ...directorUser, roles: ['record_officer'] }));
    const recordOfficerClassResult = await new Promise<boolean | UrlTree>((resolve) => {
      const obs = TestBed.runInInjectionContext(() =>
        roleGuard(
          { data: classesRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
          { url: '/classes' } as RouterStateSnapshot,
        ),
      ) as Observable<boolean | UrlTree>;
      obs.subscribe((result) => resolve(result));
    });
    expect(recordOfficerClassResult).toBe(true);
  });

  it('removes Assessments & results, Attendance, and Timetable from Education Officer navigation and route access while keeping authorized roles', async () => {
    const educationOfficerUser = {
      id: 71,
      name: 'Education Officer',
      email: 'eo@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['education_officer'],
      schools: [] as Array<{ id: number; name: string }>,
      regions: [{ id: 1, name: 'Addis Ababa' }] as Array<{ id: number; name: string }>,
    };
    const authMock = {
      currentUser: signal(educationOfficerUser),
      loadCurrentUser: vi.fn(() => of(educationOfficerUser)),
      isAuthenticated: vi.fn(() => true),
      hasRole: vi.fn((role: string) => educationOfficerUser.roles.includes(role)),
    };
    const timetableApi = { index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })) };

    await TestBed.configureTestingModule({
      imports: [App, WorkspacePageComponent],
      providers: [
        { provide: AuthService, useValue: authMock },
        { provide: StudentApiService, useValue: {} },
        { provide: AssessmentApiService, useValue: {} },
        { provide: AssignmentApiService, useValue: {} },
        {
          provide: CommunicationApiService,
          useValue: {
            unreadMessagesCount: signal(0),
            unreadNotificationsCount: signal(0),
            refreshUnreadCounts: vi.fn(() => of({ unread_messages: 0, unread_notifications: 0 })),
            resetUnreadCounts: vi.fn(),
            announcements: vi.fn(() => of({ data: [], meta: { total: 0 } })),
          },
        },
        {
          provide: RegionalReportingService,
          useValue: {
            periods: vi.fn(() => of({ data: { periods: [], access_level: 'regional', regions: [{ id: 1, name: 'Addis Ababa' }], schools: [] } })),
          },
        },
        { provide: TimetableApiService, useValue: timetableApi },
        { provide: HttpClient, useValue: { get: vi.fn(), post: vi.fn() } },
        provideRouter(routes),
      ],
    }).compileComponents();

    const appFixture = TestBed.createComponent(App);
    appFixture.detectChanges();
    const eoMenuItems = appFixture.componentInstance.menuGroups().flatMap((group) => group.items);
    const eoMenuPaths = eoMenuItems.map((item) => item.path);
    const eoMenuTitles = eoMenuItems.map((item) => item.title);

    expect(eoMenuPaths).not.toContain('/assessments');
    expect(eoMenuPaths).not.toContain('/attendance');
    expect(eoMenuPaths).not.toContain('/timetable');
    expect(eoMenuPaths).not.toContain('/announcements');
    expect(eoMenuTitles).not.toContain('Assessments & results');
    expect(eoMenuTitles).not.toContain('Attendance');
    expect(eoMenuTitles).not.toContain('Timetable');
    expect(eoMenuTitles).not.toContain('Announcements');
    expect(eoMenuPaths).toContain('/regional-reporting');
    expect(eoMenuPaths).toContain('/communication');

    const renderedNavLinks = Array.from(
      (appFixture.nativeElement as HTMLElement).querySelectorAll('a.drawer-link'),
    ).map((anchor) => anchor.textContent?.trim() ?? '');
    expect(renderedNavLinks.length).toBeGreaterThan(0);
    expect(renderedNavLinks.join(' ')).toContain('Regional reporting');
    expect(renderedNavLinks.join(' ')).not.toContain('Announcements');
    expect(renderedNavLinks.join(' ')).not.toContain('Assessments & results');
    expect(renderedNavLinks.join(' ')).not.toContain('Attendance');
    expect(renderedNavLinks.join(' ')).not.toContain('Timetable');

    // Non-Education-Officer role (teacher) still sees the three links in rendered navigation
    authMock.currentUser.set({
      ...educationOfficerUser,
      roles: ['teacher'],
      schools: [{ id: 2, name: 'Menelik' }],
      regions: [],
    });
    appFixture.detectChanges();
    const teacherRenderedNav = Array.from(
      (appFixture.nativeElement as HTMLElement).querySelectorAll('a.drawer-link'),
    ).map((anchor) => anchor.textContent?.trim() ?? '');
    expect(teacherRenderedNav.join(' ')).toContain('Assessments & results');
    expect(teacherRenderedNav.join(' ')).toContain('Attendance');
    expect(teacherRenderedNav.join(' ')).toContain('Timetable');

    authMock.currentUser.set(educationOfficerUser);
    appFixture.detectChanges();

    const workspaceFixture = TestBed.createComponent(WorkspacePageComponent);
    workspaceFixture.detectChanges();
    const shortcutPaths = workspaceFixture.componentInstance.dashboardLinks(['education_officer']).map((link) => link.path);
    expect(shortcutPaths).not.toContain('/assessments');
    expect(shortcutPaths).not.toContain('/attendance');
    expect(shortcutPaths).not.toContain('/timetable');
    expect(shortcutPaths).not.toContain('/announcements');
    expect(shortcutPaths).toContain('/regional-reporting');
    expect(shortcutPaths).toContain('/communication');
    expect(timetableApi.index).not.toHaveBeenCalled();

    const router = TestBed.inject(Router);
    for (const blockedPath of ['assessments', 'attendance', 'timetable', 'announcements']) {
      const route = routes.find((entry) => entry.path === blockedPath);
      expect(route).toBeDefined();
      expect(route?.data?.['roles']).not.toContain('education_officer');

      const guardResult = await new Promise<boolean | UrlTree>((resolve) => {
        const obs = TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: route?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: `/${blockedPath}` } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>;
        obs.subscribe((result) => resolve(result));
      });
      expect(guardResult).toBeInstanceOf(UrlTree);
      expect(router.serializeUrl(guardResult as UrlTree)).toBe('/workspace');
    }

    const expectedRolesByPath: Record<string, string[]> = {
      assessments: ['teacher', 'director', 'record_officer', 'student', 'parent'],
      attendance: ['teacher', 'director', 'student', 'parent'],
      timetable: ['teacher', 'record_officer', 'director', 'student', 'parent'],
    };

    for (const [path, allowedRoles] of Object.entries(expectedRolesByPath)) {
      const route = routes.find((entry) => entry.path === path);
      for (const allowedRole of allowedRoles) {
        authMock.loadCurrentUser.mockReturnValueOnce(of({
          ...educationOfficerUser,
          roles: [allowedRole],
        }));
        const allowedResult = await new Promise<boolean | UrlTree>((resolve) => {
          const obs = TestBed.runInInjectionContext(() =>
            roleGuard(
              { data: route?.data ?? {} } as unknown as ActivatedRouteSnapshot,
              { url: `/${path}` } as RouterStateSnapshot,
            ),
          ) as Observable<boolean | UrlTree>;
          obs.subscribe((result) => resolve(result));
        });
        expect(allowedResult).toBe(true);
      }
    }
  });

  it('loads teacher-message roster without sending the Record Officer school id', async () => {
    const studentApi = {
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
    };
    const communicationApi = {
      announcements: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
      messages: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
      notifications: vi.fn(() => of([])),
    };
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: {} },
        { provide: CommunicationApiService, useValue: communicationApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.assignments.set([{
      teacher_assignment_id: 14,
      class_subject_id: 15,
      section_id: 9,
      section: 'A',
      school_class_id: 8,
      school_class: 'Grade 4',
      grade: '4',
      school_id: 2,
      academic_year_id: 4,
      academic_year: '2025/2026',
      subject_id: 11,
      subject: 'Math',
      subject_code: 'MTH',
      terms: [],
    }]);
    component.selectedAssignmentKey = '9:11';
    component.loadTeacherRoster();

    expect(studentApi.list).toHaveBeenCalledWith({ section_id: 9, per_page: 100 });
  });
});

describe('separate student and parent registration workflows', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('keeps the student registration form free of parent information and submits only student data', async () => {
    const registeredStudent = {
      id: 10,
      user_id: null,
      school_id: 2,
      registration_number: 'ST-010',
      first_name: 'Hana',
      middle_name: null,
      last_name: 'Kebede',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const academicOptions = {
      school: { id: 2, name: 'Menelik' },
      academic_years: [{ id: 4, name: '2025/2026', is_current: true, status: 'active' }],
      grade_levels: [],
      subjects: [],
      class_subjects: [],
      teachers: [],
      classes: [{
        id: 8,
        name: 'Grade 4',
        grade_level_id: 4,
        academic_year_id: 4,
        grade_level: { id: 4, name: 'Grade 4', sequence: 4 },
        academic_year: { id: 4, name: '2025/2026' },
        sections: [{ id: 9, name: 'A', capacity: null }],
      }],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: academicOptions })),
      list: vi.fn(() => of({
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
      })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      registerStudent: vi.fn(() => of({
        data: registeredStudent,
        message: 'Student registered and enrolled.',
      })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();
    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const studentRegistrationText = fixture.nativeElement.querySelector('#student-registration')?.textContent ?? '';
    expect(studentRegistrationText).not.toMatch(/parent|guardian/i);
    expect(fixture.nativeElement.querySelector('#parent-registration')).toBeNull();
    expect(fixture.nativeElement.querySelector('a[routerLink="/parent-registration"]')?.textContent.trim()).toBe('Register parent');
    expect(fixture.nativeElement.querySelector('h1')?.textContent).toBe('Students');
    expect(fixture.nativeElement.querySelector('.page-description')?.textContent).toContain('student roster');
    expect(fixture.nativeElement.querySelectorAll('.student-quick-actions a')).toHaveLength(1);
    expect(fixture.nativeElement.querySelectorAll('.student-quick-actions button[type=button]')).toHaveLength(1);
    expect(fixture.nativeElement.querySelector('#teacher-account-form')).toBeNull();
    expect(fixture.nativeElement.querySelector('[name="class_name"]')).toBeNull();
    expect(fixture.nativeElement.querySelector('[name="section_class_id"]')).toBeNull();
    const targetIds = ['student-registration'];
    const navigationSpies = targetIds.map((targetId) => {
      const target = fixture.nativeElement.querySelector(`#${targetId}`) as HTMLElement;
      const scrollSpy = vi.fn();
      target.scrollIntoView = scrollSpy;
      const firstField = target.querySelector<HTMLElement>('input:not([disabled]), select:not([disabled])');
      expect(firstField).not.toBeNull();
      const focusSpy = vi.spyOn(firstField as HTMLElement, 'focus');
      return { scrollSpy, focusSpy };
    });
    const initialHash = window.location.hash;
    const quickActionButtons = fixture.nativeElement.querySelectorAll('.student-quick-actions button');
    quickActionButtons.forEach((button: HTMLButtonElement) => button.click());
    navigationSpies.forEach(({ scrollSpy, focusSpy }) => {
      expect(scrollSpy).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });
      expect(focusSpy).toHaveBeenCalledOnce();
    });
    expect(window.location.hash).toBe(initialHash);

    const component = fixture.componentInstance;
    component.registration = {
      ...component.registration,
      registration_number: 'ST-010',
      first_name: 'Hana',
      last_name: 'Kebede',
      school_class_id: 8,
      section_id: 9,
    };
    component.register();
    fixture.detectChanges();

    expect(api.registerStudent).toHaveBeenCalledWith({
      registration_number: 'ST-010',
      first_name: 'Hana',
      middle_name: null,
      last_name: 'Kebede',
      date_of_birth: null,
      gender: null,
      academic_year_id: 4,
      school_class_id: 8,
      section_id: 9,
      enrolled_on: component.registration.enrolled_on,
      student_account_email: null,
    });
    expect(api.parentRegistrationStudents).not.toHaveBeenCalled();
  });

  it('creates a teacher without client school scope and refreshes the school teacher list', async () => {
    const teacher = {
      id: 44,
      user_id: 45,
      name: 'Saba Alemu',
      email: 'saba@example.test',
      first_name: 'Saba',
      last_name: 'Alemu',
      employee_number: 'T-044',
      phone: null,
      status: 'active',
      is_active: true,
      must_change_password: true,
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      schoolTeachers: vi.fn()
        .mockReturnValueOnce(of({ data: [] }))
        .mockReturnValueOnce(of({ data: [teacher] })),
      createTeacherAccount: vi.fn(() => of({ data: { ...teacher, school_id: 2 }, message: 'Teacher account created.' })),
    };
    await TestBed.configureTestingModule({
      imports: [TeacherManagementComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(TeacherManagementComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    expect(fixture.nativeElement.querySelector('#teacher-account-form')).not.toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Assigned school: Menelik');
    component.draft = {
      name: teacher.name,
      email: teacher.email,
      first_name: teacher.first_name,
      last_name: teacher.last_name,
      employee_number: teacher.employee_number,
      phone: '',
    };
    component.saveTeacher();
    fixture.detectChanges();

    expect(api.createTeacherAccount).toHaveBeenCalledWith({
      name: 'Saba Alemu',
      email: 'saba@example.test',
      first_name: 'Saba',
      last_name: 'Alemu',
      employee_number: 'T-044',
      phone: '',
    });
    expect(api.schoolTeachers).toHaveBeenCalledTimes(2);
    expect(component.teachers()).toEqual([teacher]);
    expect(fixture.nativeElement.textContent).toContain('saba@example.test');
  });

  it('hosts class, section, and subject setup on the scoped Classes page', async () => {
    const academicOptions: AcademicOptions = {
      school: { id: 2, name: 'Menelik' },
      academic_years: [{ id: 4, name: '2025/2026', is_current: true, status: 'active' }],
      grade_levels: [{ id: 6, name: 'Grade 4', sequence: 4 }],
      subjects: [{ id: 7, name: 'Mathematics', code: 'MATH' }],
      class_subjects: [],
      teachers: [{ id: 44, employee_number: 'T-044', first_name: 'Saba', last_name: 'Alemu' }],
      classes: [{
        id: 8,
        name: 'Class A',
        grade_level_id: 6,
        academic_year_id: 4,
        grade_level: { id: 6, name: 'Grade 4', sequence: 4 },
        academic_year: { id: 4, name: '2025/2026' },
        sections: [{ id: 9, name: 'A', capacity: 30 }],
      }],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: academicOptions })),
      createClass: vi.fn(() => of({ data: {} })),
      createSection: vi.fn(() => of({ data: {} })),
      assignSubject: vi.fn(() => of({ data: {} })),
    };
    await TestBed.configureTestingModule({
      imports: [ClassManagementComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(ClassManagementComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    expect(fixture.nativeElement.querySelector('h1')?.textContent).toBe('Classes and sections');
    expect(fixture.nativeElement.textContent).toContain('Assigned school: Menelik');
    expect(fixture.nativeElement.querySelector('select[name="school"]')).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Class A');
    expect(fixture.nativeElement.textContent).toContain('Section A');

    component.classDraft = { grade_level_id: 6, academic_year_id: 4, name: 'Class B' };
    component.createClass();
    component.sectionDraft = { school_class_id: 8, name: 'B', capacity: 25 };
    component.createSection();
    component.subjectDraft = { section_id: 9, subject_id: 7, teacher_id: 44 };
    component.assignSubject();

    expect(api.createClass).toHaveBeenCalledWith(2, { grade_level_id: 6, academic_year_id: 4, name: 'Class B' });
    expect(api.createSection).toHaveBeenCalledWith(8, { school_class_id: 8, name: 'B', capacity: 25 });
    expect(api.assignSubject).toHaveBeenCalledWith(9, { section_id: 9, subject_id: 7, teacher_id: 44 });
    expect(api.academicOptions).toHaveBeenCalledTimes(4);
  });

  it('opens and saves roster edits through the student update endpoint', async () => {
    const student: StudentView = {
      id: 21,
      user_id: 31,
      school_id: 2,
      registration_number: 'ST-021',
      first_name: 'Dawit',
      middle_name: null,
      last_name: 'Gebre',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [student], meta: { current_page: 1, last_page: 1, total: 1 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      update: vi.fn(() => of({ data: student })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.editStudent(student);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('#student-edit-panel')).not.toBeNull();
    component.studentEditDraft.first_name = 'Updated';
    component.saveStudentEdit();

    expect(api.update).toHaveBeenCalledWith(student.id, {
      first_name: 'Updated',
      middle_name: null,
      last_name: 'Gebre',
      date_of_birth: null,
      gender: null,
      status: 'active',
    });
  });

  it('requires an explicit in-page selection before permanently deleting a student login', async () => {
    const student: StudentView = {
      id: 22,
      user_id: 32,
      school_id: 2,
      registration_number: 'ST-022',
      first_name: 'Marta',
      middle_name: null,
      last_name: 'Bekele',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [student], meta: { current_page: 1, last_page: 1, total: 1 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      deleteStudent: vi.fn(() => of({ message: 'Student account deleted.' })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.deleteStudent(student);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('[name="student_delete_confirmation"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.confirmation-dialog button.danger').disabled).toBe(true);
    component.confirmStudentDelete();
    expect(api.deleteStudent).not.toHaveBeenCalled();

    component.studentDeleteChoice = 'delete';
    component.confirmStudentDelete();
    expect(api.deleteStudent).toHaveBeenCalledWith(student.id);
  });

  it('keeps the student form visible and offers a retry when school options fail to load', async () => {
    const api = {
      academicOptions: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 404, error: { message: 'Academic options were not found.' } }))),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('#student-registration')).not.toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Retry loading registration options');
    expect(fixture.nativeElement.textContent).toContain('Register parent');
    expect(fixture.nativeElement.querySelector('#parent-registration')).toBeNull();
    expect(fixture.nativeElement.querySelector('a[routerLink="/parent-registration"]')).not.toBeNull();
  });

  it('keeps the parent form visible and submission disabled when no eligible students are returned', async () => {
    const students = new Subject<{ data: ParentRegistrationStudentOption[] }>();
    const api = {
      parentRegistrationStudents: vi.fn((): Observable<{ data: ParentRegistrationStudentOption[] }> => students),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Loading eligible students');
    expect(fixture.nativeElement.querySelector('form')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="first_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="student_search"][role="combobox"]')).not.toBeNull();

    students.next({ data: [] });
    students.complete();
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('form')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="first_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="last_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="email"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('[role="status"]')?.textContent).toContain('No unlinked students currently available');
    expect(fixture.nativeElement.querySelector('button[type="submit"]').disabled).toBe(true);
  });

  it('submits a selected existing student with parent details and never exposes a password', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent, secondEligibleStudent] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    expect(fixture.nativeElement.querySelector('input[name="student_search"][role="combobox"]')).not.toBeNull();
    component.studentSearch = 'ST-004';
    expect(component.filteredEligibleStudents().map((student) => student.id)).toEqual([secondEligibleStudent.id]);
    component.toggleStudentSelection(secondEligibleStudent.id);
    component.studentSearch = '';
    component.toggleStudentSelection(eligibleStudent.id);
    expect(component.studentIds).toEqual([secondEligibleStudent.id, eligibleStudent.id]);
    component.parent = {
      first_name: ' Marta ',
      last_name: ' Bekele ',
      email: ' marta@example.test ',
      phone: ' 0911000000 ',
      relationship: ' Mother ',
    };
    component.registerParent();
    fixture.detectChanges();

    expect(api.registerParentAccount).toHaveBeenCalledWith({
      student_ids: [secondEligibleStudent.id, eligibleStudent.id],
      first_name: 'Marta',
      last_name: 'Bekele',
      email: 'marta@example.test',
      phone: '0911000000',
      relationship: 'Mother',
    });
    expect(fixture.nativeElement.textContent).toContain(registeredParent.message);
    expect(fixture.nativeElement.textContent).toContain('password is not shown');
    expect(fixture.nativeElement.textContent).not.toMatch(/password.{0,20}[A-Za-z0-9]{12,}/i);
  });

  it('refreshes eligible students after deleting a parent and supports linking one to an existing parent', async () => {
    const parentAccount = {
      id: 9,
      user_id: 10,
      first_name: 'Existing',
      last_name: 'Parent',
      email: 'existing.parent@example.test',
      phone: null,
      is_active: true,
      students: [],
    };
    const api = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [parentAccount] })),
      deleteSchoolParent: vi.fn(() => of({ message: 'Parent deleted; students remain available.' })),
      linkStudentToParent: vi.fn(() => of({ data: { ...parentAccount, students: [{
        id: eligibleStudent.id,
        registration_number: eligibleStudent.registration_number,
        first_name: eligibleStudent.first_name,
        last_name: eligibleStudent.last_name,
      }] }, message: 'Student linked to the parent account.' })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    const deletableParent = { ...parentAccount, students: [{
      id: eligibleStudent.id,
      registration_number: eligibleStudent.registration_number,
      first_name: eligibleStudent.first_name,
      last_name: eligibleStudent.last_name,
    }] };
    component.deleteParent(deletableParent);
    component.parentDeleteChoice = 'delete';
    component.confirmParentDelete();
    expect(api.deleteSchoolParent).toHaveBeenCalledWith(parentAccount.id);
    expect(api.parentRegistrationStudents).toHaveBeenCalledTimes(2);

    component.startLinkingStudent(parentAccount);
    component.parentLinkStudentId = eligibleStudent.id;
    component.linkSelectedStudent(parentAccount);
    fixture.detectChanges();

    expect(api.linkStudentToParent).toHaveBeenCalledWith(parentAccount.id, eligibleStudent.id);
    expect(api.parentRegistrationStudents).toHaveBeenCalledTimes(4);
    expect(fixture.nativeElement.textContent).toContain('Student linked to the parent account.');
  });

  it('rejects unlisted students and clearly reports duplicate parent email', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      registerParentAccount: vi.fn(() => throwError(() => new HttpErrorResponse({
        status: 422,
        error: { errors: { email: ['The email has already been taken.'] } },
      }))),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.studentIds = [999];
    component.registerParent();
    expect(component.registrationError()).toContain('eligible registered student');
    expect(api.registerParentAccount).not.toHaveBeenCalled();

    component.studentIds = [eligibleStudent.id];
    component.parent.email = 'existing@example.test';
    component.registerParent();
    fixture.detectChanges();

    expect(component.duplicateParent()).toBe(true);
    expect(fixture.nativeElement.textContent).toContain('An account with this email already exists');
  });

  it('shows a retryable error when the registered-student list cannot be loaded', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 0 }))),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Could not connect to EMS');
    expect(fixture.nativeElement.textContent).toContain('Try again');
  });

  it('requires in-page System Admin confirmation before permanent account deletion', async () => {
    const account: ManagedAccount = {
      id: 7,
      name: 'Staff Account',
      email: 'staff@example.test',
      is_active: true,
      roles: ['record_officer'],
      schools: [],
      must_change_password: false,
      scope: { school_ids: [], education_access_level: null, region_id: null, school_id: null },
      profile: { first_name: null, last_name: null, employee_number: null },
    };
    const api = {
      options: vi.fn(() => of({ data: { roles: [], create_roles: [], schools: [], regions: [] } })),
      accounts: vi.fn(() => of({ data: [account] })),
      audit: vi.fn(() => of({ data: [] })),
      deleteAccount: vi.fn(() => of({ message: 'Account deleted.' })),
    };
    await TestBed.configureTestingModule({
      imports: [AccountManagementComponent],
      providers: [
        { provide: AccountManagementService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        provideRouter([]),
      ],
    }).compileComponents();
    const fixture = TestBed.createComponent(AccountManagementComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Deactivate');
    fixture.componentInstance.deleteAccount(account);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();
    expect(fixture.nativeElement.textContent).toContain('credentials, and database records linked to this user');
    expect(fixture.nativeElement.textContent).toContain('Deactivate');
    fixture.componentInstance.confirmDelete();
    expect(api.deleteAccount).not.toHaveBeenCalled();

    fixture.componentInstance.deleteChoice = 'delete';
    api.deleteAccount.mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Cannot delete the last system admin.' } })) as never);
    fixture.componentInstance.confirmDelete();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')?.textContent).toContain('Cannot delete the last system admin.');

    fixture.componentInstance.confirmDelete();
    fixture.detectChanges();
    expect(api.deleteAccount).toHaveBeenCalledWith(account.id);
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Account deleted.');
  });

  it('orders the Record Officer Students page cards as registration -> search/filters -> authorized roster and renders registration feedback inline', async () => {
    const setupOptions: AcademicOptions = {
      school: { id: 5, name: 'Menelik' },
      academic_years: [{ id: 53, name: '2026-2027', is_current: true, status: 'active' }],
      grade_levels: [{ id: 56, name: 'Grade 6', sequence: 6 }],
      subjects: [],
      class_subjects: [],
      teachers: [],
      classes: [
        {
          id: 56,
          name: 'Class 6',
          grade_level_id: 56,
          academic_year_id: 53,
          grade_level: { id: 56, name: 'Grade 6', sequence: 6 },
          academic_year: { id: 53, name: '2026-2027' },
          sections: [{ id: 71, name: 'B', capacity: 40 }],
        },
      ],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: setupOptions })),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      registerStudent: vi.fn(() => of({ data: { id: 99 }, message: 'Student registered and enrolled.' })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [], assessment_types: [] } })) } },
        { provide: AuthService, useValue: recordOfficerAuth() },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();

    const regPanel = fixture.nativeElement.querySelector('#student-registration') as HTMLElement | null;
    const filterPanel = fixture.nativeElement.querySelector('#student-search-filters') as HTMLElement | null;
    const rosterPanel = fixture.nativeElement.querySelector('#student-roster-panel') as HTMLElement | null;
    expect(regPanel).not.toBeNull();
    expect(filterPanel).not.toBeNull();
    expect(rosterPanel).not.toBeNull();
    // Registration card precedes Search/Filter card, which precedes Authorized Roster card
    expect(Boolean((regPanel?.compareDocumentPosition(filterPanel as Node) ?? 0) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
    expect(Boolean((filterPanel?.compareDocumentPosition(rosterPanel as Node) ?? 0) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);

    // Registration validation error renders inside #student-registration
    fixture.componentInstance.register();
    fixture.detectChanges();
    expect(regPanel?.textContent).toContain('Choose a grade level and section before registering the student.');
  });

  it('loads all authorized students across pages for a director without forcing current-year filter', async () => {
    const directorAuth = {
      currentUser: signal({
        id: 532,
        name: 'Dawit Director',
        email: 'dawityohans2026@gmail.com',
        email_verified: true,
        must_change_password: false,
        roles: ['director'],
        schools: [{ id: 5, name: 'Menelik' }],
      }),
    };
    const setupOptions: AcademicOptions = {
      school: { id: 5, name: 'Menelik' },
      academic_years: [
        { id: 53, name: '2026-2027', is_current: true, status: 'active' },
        { id: 242, name: '2027-2028', is_current: false, status: 'active' },
      ],
      grade_levels: [{ id: 56, name: 'Grade 6', sequence: 6 }],
      subjects: [],
      class_subjects: [],
      teachers: [],
      classes: [
        {
          id: 56,
          name: 'Class 6',
          grade_level_id: 56,
          academic_year_id: 53,
          grade_level: { id: 56, name: 'Grade 6', sequence: 6 },
          academic_year: { id: 53, name: '2026-2027' },
          sections: [{ id: 71, name: 'B', capacity: 40 }],
        },
      ],
    };
    const makeStudent = (id: number, firstName: string): StudentView => ({
      id,
      user_id: null,
      school_id: 5,
      registration_number: `REG-${id}`,
      first_name: firstName,
      middle_name: null,
      last_name: 'Student',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    });

    const api = {
      academicOptions: vi.fn(() => of({ data: setupOptions })),
      list: vi.fn((params: { page?: number; per_page?: number; status?: string }) => {
        if (params.status === 'graduated') {
          return of({
            data: [makeStudent(99, 'Graduated')],
            meta: { current_page: 1, last_page: 1, per_page: params.per_page ?? 25, total: 1, from: 1, to: 1 },
          });
        }
        if (params.page === 2) {
          return of({
            data: [makeStudent(26, 'PageTwoStudent')],
            meta: { current_page: 2, last_page: 2, per_page: 25, total: 26, from: 26, to: 26 },
          });
        }
        return of({
          data: Array.from({ length: 25 }, (_, idx) => makeStudent(idx + 1, `Student${idx + 1}`)),
          meta: { current_page: 1, last_page: 2, per_page: 25, total: 26, from: 1, to: 25 },
        });
      }),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [], assessment_types: [] } })) } },
        { provide: AuthService, useValue: directorAuth },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();

    // Initial load fetches page 1 with academic_year_id omitted so all years/statuses are included
    expect(api.list).toHaveBeenCalledWith(expect.objectContaining({
      school_id: 5,
      academic_year_id: undefined,
      page: 1,
      per_page: 25,
    }));
    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('Showing 1–25 of 26 students');
    expect(text).toContain('Page 1 of 2');

    // Navigate to page 2
    const nextButton = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
      .find((button) => button.textContent?.trim() === 'Next');
    expect(nextButton?.disabled).toBe(false);
    nextButton?.click();
    fixture.detectChanges();

    expect(api.list).toHaveBeenLastCalledWith(expect.objectContaining({
      school_id: 5,
      page: 2,
      per_page: 25,
    }));
    expect(fixture.nativeElement.textContent).toContain('PageTwoStudent');
    expect(fixture.nativeElement.textContent).toContain('Showing 26–26 of 26 students');
    expect(fixture.nativeElement.textContent).toContain('Page 2 of 2');

    // Applying a filter resets back to page 1
    fixture.componentInstance.filters.status = 'graduated';
    fixture.componentInstance.loadStudents(1);
    fixture.detectChanges();
    expect(api.list).toHaveBeenLastCalledWith(expect.objectContaining({
      status: 'graduated',
      page: 1,
    }));
    expect(fixture.nativeElement.textContent).toContain('Graduated');
  });

  it('defaults multi-school director to all authorized schools', async () => {
    const multiSchoolDirectorAuth = {
      currentUser: signal({
        id: 600,
        name: 'Multi School Director',
        email: 'multi.director@example.test',
        email_verified: true,
        must_change_password: false,
        roles: ['director'],
        schools: [{ id: 5, name: 'Menelik' }, { id: 6, name: 'Tikur Anbessa' }],
      }),
    };
    const api = {
      academicOptions: vi.fn(),
      list: vi.fn(() => of({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null },
      })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [], assessment_types: [] } })) } },
        { provide: AuthService, useValue: multiSchoolDirectorAuth },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();

    expect(api.academicOptions).not.toHaveBeenCalled();
    expect(api.list).toHaveBeenCalledWith(expect.objectContaining({
      school_id: undefined,
      page: 1,
      per_page: 25,
    }));
  });

  it('opens Enroll for another year and Edit student in centered modals, keeps open on error, and closes on cancel or success', async () => {
    const student = {
      id: 41,
      user_id: 90,
      school_id: 5,
      registration_number: 'STD-041',
      first_name: 'Elias',
      middle_name: null,
      last_name: 'Assefa',
      date_of_birth: '2012-03-04',
      gender: 'male',
      status: 'active',
      enrollments: [{
        id: 11,
        academic_year_id: 1,
        academic_year: '2026-2027',
        school_class_id: 10,
        school_class: 'Class 9',
        class: 'Class 9 / A',
        grade: 'Grade 9',
        section_id: 100,
        section: 'A',
        enrolled_on: '2026-09-01',
        status: 'active',
      }],
    };
    const enrollOptions = {
      school: { id: 5, name: 'Menelik' },
      academic_years: [{ id: 2, name: '2027-2028', is_current: false, status: 'active' }],
      classes: [{
        id: 20,
        academic_year_id: 2,
        name: 'Class 10',
        grade_level: { id: 10, name: 'Grade 10', sequence: 10 },
        sections: [{ id: 200, name: 'A' }],
      }],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: enrollOptions })),
      list: vi.fn(() => of({ data: [student], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1 } })),
      enroll: vi.fn()
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Already enrolled in that year.' } })))
        .mockReturnValueOnce(of({ data: {} })),
      update: vi.fn()
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Invalid student name.' } })))
        .mockReturnValueOnce(of({ data: student })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [], assessment_types: [] } })) } },
        { provide: AuthService, useValue: recordOfficerAuth() },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    // 1. Enroll for another year modal
    component.openEnrollment(student);
    fixture.detectChanges();
    const enrollModal = fixture.nativeElement.querySelector('#student-enroll-modal') as HTMLElement | null;
    expect(enrollModal).not.toBeNull();
    expect(enrollModal?.getAttribute('role')).toBe('dialog');
    expect(enrollModal?.getAttribute('aria-modal')).toBe('true');

    component.enrollmentDraft.academic_year_id = enrollOptions.academic_years[0].id;
    component.enrollmentDraft.school_class_id = enrollOptions.classes[0].id;
    component.enrollmentDraft.section_id = enrollOptions.classes[0].sections[0].id;
    component.enrollStudent();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#student-enroll-modal')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('#student-enroll-modal')?.textContent).toContain('Already enrolled in that year.');

    component.enrollStudent();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#student-enroll-modal')).toBeNull();
    expect(component.rosterNotice()).toContain('Student enrolled');

    // 2. Edit student modal
    component.editStudent(student);
    fixture.detectChanges();
    const editModal = fixture.nativeElement.querySelector('#student-edit-panel') as HTMLElement | null;
    expect(editModal).not.toBeNull();
    expect(editModal?.getAttribute('role')).toBe('dialog');
    expect(editModal?.getAttribute('aria-modal')).toBe('true');

    component.saveStudentEdit();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#student-edit-panel')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('#student-edit-panel')?.textContent).toContain('Invalid student name.');

    component.saveStudentEdit();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#student-edit-panel')).toBeNull();
    expect(component.rosterNotice()).toContain('Student details updated.');
  });

  it('opens Teacher and Parent Edit forms in modals, keeps open on error, and closes on cancel or success without altering creation forms', async () => {
    const teacher = {
      id: 7,
      user_id: 70,
      name: 'Selam Teacher',
      email: 'selam@example.test',
      first_name: 'Selam',
      last_name: 'Teacher',
      employee_number: 'T-007',
      phone: '0911000000',
      is_active: true,
      must_change_password: false,
      status: 'active',
    };
    const teacherApi = {
      schoolTeachers: vi.fn(() => of({ data: [teacher] })),
      updateTeacherAccount: vi.fn()
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Employee number already exists.' } })))
        .mockReturnValueOnce(of({ data: teacher, message: 'Teacher updated.' })),
    };

    await TestBed.configureTestingModule({
      imports: [TeacherManagementComponent],
      providers: [
        { provide: StudentApiService, useValue: teacherApi },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const tFixture = TestBed.createComponent(TeacherManagementComponent);
    tFixture.detectChanges();
    const tComp = tFixture.componentInstance;

    expect(tFixture.nativeElement.querySelector('#teacher-edit-modal')).toBeNull();
    tComp.editTeacher(teacher);
    tFixture.detectChanges();
    const teacherModal = tFixture.nativeElement.querySelector('#teacher-edit-modal') as HTMLElement | null;
    expect(teacherModal).not.toBeNull();
    expect(teacherModal?.getAttribute('role')).toBe('dialog');
    expect(teacherModal?.getAttribute('aria-modal')).toBe('true');
    // Inline create form remains dedicated to creation
    expect(tFixture.nativeElement.querySelector('#teacher-account-form')).not.toBeNull();

    tComp.saveEditedTeacher();
    tFixture.detectChanges();
    expect(tFixture.nativeElement.querySelector('#teacher-edit-modal')).not.toBeNull();
    expect(tFixture.nativeElement.querySelector('#teacher-edit-modal')?.textContent).toContain('Employee number already exists.');

    tComp.saveEditedTeacher();
    tFixture.detectChanges();
    expect(tFixture.nativeElement.querySelector('#teacher-edit-modal')).toBeNull();
    expect(tComp.notice()).toContain('Teacher updated.');

    // Parent edit modal
    TestBed.resetTestingModule();
    const parentFixture = {
      id: 30,
      user_id: 300,
      first_name: 'Hanna',
      last_name: 'Tesfaye',
      email: 'hanna.parent@example.test',
      phone: '0911223344',
      is_active: true,
      must_change_password: false,
      students: [],
    };
    const parentApi = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      schoolParents: vi.fn(() => of({ data: [parentFixture] })),
      updateSchoolParent: vi.fn()
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Parent email is already used.' } })))
        .mockReturnValueOnce(of({ data: parentFixture, message: 'Parent updated.' })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: parentApi },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const pFixture = TestBed.createComponent(StudentParentRegistrationComponent);
    pFixture.detectChanges();
    const pComp = pFixture.componentInstance;

    pComp.editParent(parentFixture);
    pFixture.detectChanges();
    const parentModal = pFixture.nativeElement.querySelector('#parent-edit-panel') as HTMLElement | null;
    expect(parentModal).not.toBeNull();
    expect(parentModal?.getAttribute('role')).toBe('dialog');
    expect(parentModal?.getAttribute('aria-modal')).toBe('true');

    pComp.saveParent();
    pFixture.detectChanges();
    expect(pFixture.nativeElement.querySelector('#parent-edit-panel')).not.toBeNull();
    expect(pFixture.nativeElement.querySelector('#parent-edit-panel')?.textContent).toContain('Parent email is already used.');

    pComp.saveParent();
    pFixture.detectChanges();
    expect(pFixture.nativeElement.querySelector('#parent-edit-panel')).toBeNull();
    expect(pComp.parentManagementNotice()).toContain('Parent updated.');
  });
});
