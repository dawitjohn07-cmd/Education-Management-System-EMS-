import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../../app';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssignmentApiService } from '../assignments/assignment-api.service';
import { FirstLoginPasswordComponent } from '../auth/first-login-password.component';
import { LoginPageComponent } from '../auth/login-page.component';
import { PasswordResetComponent } from '../auth/password-reset.component';
import { CommunicationApiService } from '../communication/communication-api.service';
import { LandingPageComponent } from '../home/landing-page.component';
import { StudentApiService } from '../students/student-api.service';
import { TimetableApiService } from '../timetables/timetable-api.service';
import { RegionalReportingService } from '../reports/regional-reporting.service';
import { WorkspacePageComponent } from './workspace-page.component';

describe('EMS brand logo and dashboard welcome illustration', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('uses images/ems-logo.svg across sidebar, landing page, sign-in, first-login, and password reset brand areas', async () => {
    // 1. Sidebar (App)
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [
        provideRouter([{ path: 'workspace', component: LandingPageComponent }]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 101,
              name: 'Record Officer',
              email: 'ro@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['record_officer'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
            logout: vi.fn(() => of(void 0)),
          },
        },
      ],
    }).compileComponents();

    const router = TestBed.inject(Router);
    await router.navigateByUrl('/workspace');
    const appFixture = TestBed.createComponent(App);
    appFixture.detectChanges();

    const sidebarLogo = appFixture.nativeElement.querySelector('.drawer-brand-mark img') as HTMLImageElement | null;
    expect(sidebarLogo).not.toBeNull();
    expect(sidebarLogo?.getAttribute('src')).toBe('images/ems-logo.svg');
    expect(appFixture.nativeElement.querySelector('.drawer-brand-mark')?.textContent?.trim()).toBe('');

    // 2. Landing page (header, footer)
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [LandingPageComponent],
      providers: [provideRouter([])],
    }).compileComponents();

    const landingFixture = TestBed.createComponent(LandingPageComponent);
    landingFixture.detectChanges();
    const landingLogos = Array.from(
      landingFixture.nativeElement.querySelectorAll('img[src="images/ems-logo.svg"]') as NodeListOf<HTMLImageElement>,
    );
    expect(landingLogos.length).toBe(2);
    expect(landingFixture.nativeElement.querySelector('.scene svg')).not.toBeNull();
    expect(landingFixture.nativeElement.querySelectorAll('.feats .fc').length).toBe(4);
    expect(landingFixture.nativeElement.querySelectorAll('.roles li').length).toBe(7);

    // 3. Sign-in page
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [LoginPageComponent],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: { login: vi.fn() } },
      ],
    }).compileComponents();

    const loginFixture = TestBed.createComponent(LoginPageComponent);
    loginFixture.detectChanges();
    expect(loginFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.svg');

    // 4. First-login password page
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [FirstLoginPasswordComponent],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: { updatePassword: vi.fn() } },
      ],
    }).compileComponents();

    const firstLoginFixture = TestBed.createComponent(FirstLoginPasswordComponent);
    firstLoginFixture.detectChanges();
    expect(firstLoginFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.svg');

    // 5. Password reset page
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [PasswordResetComponent],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: { requestPasswordReset: vi.fn(), resetPassword: vi.fn() } },
      ],
    }).compileComponents();

    const resetFixture = TestBed.createComponent(PasswordResetComponent);
    resetFixture.detectChanges();
    expect(resetFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.svg');
  });

  it('renders the decorative open-book illustration in the welcome card for every role dashboard', async () => {
    const roles = [
      'record_officer',
      'teacher',
      'director',
      'student',
      'parent',
      'education_officer',
      'system_admin',
    ];

    for (const role of roles) {
      TestBed.resetTestingModule();
      await TestBed.configureTestingModule({
        imports: [WorkspacePageComponent],
        providers: [
          provideRouter([]),
          provideHttpClient(),
          provideHttpClientTesting(),
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 1,
                name: 'Alex Tesfaye',
                email: `${role}@example.test`,
                email_verified: true,
                must_change_password: false,
                roles: [role],
                schools: [{ id: 5, name: 'Menelik' }],
              }),
            },
          },
          { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [], assessment_types: [] } })), assessments: vi.fn(() => of({ data: [], meta: { total: 0 } })), reviewQueue: vi.fn(() => of({ data: [], meta: { total: 0 } })), myResults: vi.fn(() => of({ data: { assessment_results: [], subject_results: [] } })), children: vi.fn(() => of({ data: [] })) } },
          { provide: AssignmentApiService, useValue: { index: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
          { provide: CommunicationApiService, useValue: { announcements: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
          { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })), mobility: vi.fn(() => of({ data: [], meta: { total: 0 } })), schoolParents: vi.fn(() => of({ data: [] })), schoolTeachers: vi.fn(() => of({ data: [] })) } },
          { provide: TimetableApiService, useValue: { index: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        ],
      }).compileComponents();

      const fixture = TestBed.createComponent(WorkspacePageComponent);
      fixture.detectChanges();

      const artContainer = fixture.nativeElement.querySelector('.welcome-banner .welcome-art') as HTMLElement | null;
      const img = fixture.nativeElement.querySelector('.welcome-banner .welcome-art img.welcome-illustration') as HTMLImageElement | null;
      expect(artContainer, `welcome-art missing for ${role}`).not.toBeNull();
      expect(artContainer?.getAttribute('aria-hidden')).toBe('true');
      expect(img, `book illustration missing for ${role}`).not.toBeNull();
      expect(img?.getAttribute('src')).toBe('images/dashboard-book.svg');
      expect(img?.getAttribute('alt')).toBe('');
    }
  });

  it('renders Education Officer statistical dashboard KPIs, access level, and academic/attendance analytics cards', async () => {
    await TestBed.configureTestingModule({
      imports: [WorkspacePageComponent],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 800,
              name: 'Samrawit Kebede',
              email: 'eo@region5.test',
              email_verified: true,
              must_change_password: false,
              roles: ['education_officer'],
              schools: [],
              education_officer_scope: {
                access_level: 'regional',
                region_id: 5,
                region_name: 'Addis Ababa',
                school_id: null,
                school_name: null,
              },
            }),
          },
        },
        { provide: AssessmentApiService, useValue: { options: vi.fn(), assessments: vi.fn(), reviewQueue: vi.fn(), myResults: vi.fn(), children: vi.fn() } },
        { provide: AssignmentApiService, useValue: { index: vi.fn() } },
        { provide: CommunicationApiService, useValue: { announcements: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        { provide: StudentApiService, useValue: { list: vi.fn(), mobility: vi.fn(), schoolParents: vi.fn(), schoolTeachers: vi.fn() } },
        { provide: TimetableApiService, useValue: { index: vi.fn(() => of({ data: [], meta: { total: 36 } })) } },
        {
          provide: RegionalReportingService,
          useValue: {
            periods: vi.fn(() => of({
              data: {
                access_level: 'regional',
                can_manage: true,
                regions: [{ id: 5, name: 'Addis Ababa' }],
                schools: [{ id: 5, name: 'Menelik', region_id: 5 }, { id: 6, name: 'Entoto', region_id: 5 }],
                periods: [
                  { id: 2, region_id: 5, label: '2027-2028 Term 1', starts_on: '2027-09-01', ends_on: '2028-01-31', status: 'active' },
                  { id: 1, region_id: 5, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2027-01-31', status: 'active' },
                ],
              },
            })),
            summary: vi.fn(() => of({
              data: {
                period: { id: 1, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
                regional_subjects: [{ regional_subject_id: 1, subject_name: 'Mathematics', subject_code: 'REG-MATH', student_count: 20, represented_school_count: 2, average_percent: 82.5 }],
                schools: [],
                coverage: { interpretation: '', mapped_term_school_count: 2, schools_with_published_results: 2, unresolved_transfer_student_count: 0 },
                enrollment: { total: 120, unresolved_transfer_student_count: 0, snapshot_note: '', schools: [] },
                unmapped_terms: [],
                unmapped_subjects: [],
              },
            })),
            attendanceSummary: vi.fn(() => of({
              data: {
                period: { id: 1, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
                scope: 'region',
                aggregation: 'Approved sessions',
                totals: { approved_session_count: 14, attendance_record_count: 200, records_by_status: { present: 160, absent: 20, late: 10, excused: 10, other: 0 } },
                schools: [],
              },
            })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(WorkspacePageComponent);
    fixture.detectChanges();
    const text = fixture.nativeElement.textContent as string;

    expect(text).toContain('Regional · Addis Ababa');
    expect(text).toContain('Enrolled students');
    expect(text).toContain('120');
    expect(text).toContain('Authorized schools');
    expect(text).toContain('82.5%');
    expect(text).toContain('Academic analytics');
    expect(text).toContain('Attendance analytics');
    expect(text).toContain('Mathematics');
    expect(text).toContain('160 (80%)');
    expect(text).toContain('Open academic report');
  });

  it('clears stale Education Officer dashboard metrics and displays an error when regional periods fail', async () => {
    await TestBed.configureTestingModule({
      imports: [WorkspacePageComponent],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 801,
              name: 'Officer Error',
              email: 'eo.err@region5.test',
              email_verified: true,
              must_change_password: false,
              roles: ['education_officer'],
              schools: [],
              education_officer_scope: { access_level: 'regional', region_id: 5, region_name: 'Addis Ababa', school_id: null, school_name: null },
            }),
          },
        },
        { provide: AssessmentApiService, useValue: { options: vi.fn(), assessments: vi.fn(), reviewQueue: vi.fn(), myResults: vi.fn(), children: vi.fn() } },
        { provide: AssignmentApiService, useValue: { index: vi.fn() } },
        { provide: CommunicationApiService, useValue: { announcements: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        { provide: StudentApiService, useValue: { list: vi.fn(), mobility: vi.fn(), schoolParents: vi.fn(), schoolTeachers: vi.fn() } },
        { provide: TimetableApiService, useValue: { index: vi.fn() } },
        { provide: RegionalReportingService, useValue: { periods: vi.fn(() => throwError(() => new Error('Network error'))) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(WorkspacePageComponent);
    fixture.detectChanges();
    expect(fixture.componentInstance.dashboardMetrics()).toEqual([]);
    expect(fixture.componentInstance.officerAnalytics()).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Some dashboard data could not be loaded.');
  });

  it('preserves real login validation, password toggle, and AuthService sign-in on the redesigned login page', async () => {
    const loginMock = vi.fn(() =>
      of({
        id: 7,
        name: 'Teacher QA',
        email: 'qa.teacher@ems-demo.test',
        email_verified: true,
        must_change_password: false,
        roles: ['teacher'],
        schools: [{ id: 1, name: 'Menelik' }],
      }),
    );

    await TestBed.configureTestingModule({
      imports: [LoginPageComponent],
      providers: [
        provideRouter([{ path: 'workspace', component: LandingPageComponent }]),
        { provide: AuthService, useValue: { login: loginMock } },
      ],
    }).compileComponents();

    const router = TestBed.inject(Router);
    const navSpy = vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);

    const fixture = TestBed.createComponent(LoginPageComponent);
    fixture.detectChanges();

    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelector('aside.side .book')).not.toBeNull();
    expect(el.querySelectorAll('aside.side s').length).toBe(16);

    const passwordInput = el.querySelector('#password') as HTMLInputElement;
    const eyeBtn = el.querySelector('button.eye') as HTMLButtonElement;
    expect(passwordInput.type).toBe('password');
    expect(eyeBtn.textContent?.trim()).toBe('Show');

    eyeBtn.click();
    fixture.detectChanges();
    expect(passwordInput.type).toBe('text');
    expect(eyeBtn.textContent?.trim()).toBe('Hide');

    const submitBtn = el.querySelector('button[type="submit"]') as HTMLButtonElement;
    submitBtn.click();
    fixture.detectChanges();
    expect(loginMock).not.toHaveBeenCalled();
    expect(el.querySelector('#email-err')?.classList.contains('show')).toBe(true);
    expect(el.querySelector('#pw-err')?.classList.contains('show')).toBe(true);

    fixture.componentInstance.form.setValue({
      email: 'qa.teacher@ems-demo.test',
      password: 'Password#123',
      remember: true,
    });
    fixture.detectChanges();

    submitBtn.click();
    fixture.detectChanges();
    expect(loginMock).toHaveBeenCalledWith({
      email: 'qa.teacher@ems-demo.test',
      password: 'Password#123',
      remember: true,
    });
    expect(navSpy).toHaveBeenCalledWith('/workspace');
  });

  it('renders a continuous sidebar menu with zero category headings and exact authorized items/routes for every EMS role', async () => {
    const expectedByRole: Record<string, Array<{ title: string; path: string }>> = {
      system_admin: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Accounts & Access', path: '/admin/accounts' },
        { title: 'Create Account', path: '/admin/accounts/create' },
        { title: 'Audit Log', path: '/admin/audit-log' },
        { title: 'My profile', path: '/account/profile' },
      ],
      director: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Regional reporting', path: '/regional-reporting' },
        { title: 'Provisional rankings', path: '/rankings' },
        { title: 'Assessments & results', path: '/assessments' },
        { title: 'Attendance', path: '/attendance' },
        { title: 'Timetable', path: '/timetable' },
        { title: 'Exam schedules', path: '/exam-schedules' },
        { title: 'Students', path: '/students' },
        { title: 'Promotions & transfers', path: '/student-mobility' },
        { title: 'Documents & ID cards', path: '/student-records' },
        { title: 'Messages', path: '/communication' },
        { title: 'Announcements', path: '/announcements' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
      education_officer: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Regional reporting', path: '/regional-reporting' },
        { title: 'Messages', path: '/communication' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
      record_officer: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Assessments & results', path: '/assessments' },
        { title: 'Timetable', path: '/timetable' },
        { title: 'Exam schedules', path: '/exam-schedules' },
        { title: 'Students', path: '/students' },
        { title: 'Parent accounts', path: '/parent-registration' },
        { title: 'Teachers', path: '/teachers' },
        { title: 'Classes', path: '/classes' },
        { title: 'Promotions & transfers', path: '/student-mobility' },
        { title: 'Documents & ID cards', path: '/student-records' },
        { title: 'Provisional rankings', path: '/rankings' },
        { title: 'Announcements', path: '/announcements' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
      teacher: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Assessments & results', path: '/assessments' },
        { title: 'Attendance', path: '/attendance' },
        { title: 'Assignments', path: '/assignments' },
        { title: 'Timetable', path: '/timetable' },
        { title: 'Exam schedules', path: '/exam-schedules' },
        { title: 'Students', path: '/students' },
        { title: 'Messages', path: '/communication' },
        { title: 'Announcements', path: '/announcements' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
      student: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Assessments & results', path: '/assessments' },
        { title: 'Attendance', path: '/attendance' },
        { title: 'Assignments', path: '/assignments' },
        { title: 'Timetable', path: '/timetable' },
        { title: 'Exam schedules', path: '/exam-schedules' },
        { title: 'Documents & ID cards', path: '/student-records' },
        { title: 'Messages', path: '/communication' },
        { title: 'Announcements', path: '/announcements' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
      parent: [
        { title: 'Overview', path: '/workspace' },
        { title: 'Assessments & results', path: '/assessments' },
        { title: 'Attendance', path: '/attendance' },
        { title: 'Assignments', path: '/assignments' },
        { title: 'Timetable', path: '/timetable' },
        { title: 'Exam schedules', path: '/exam-schedules' },
        { title: 'Documents & ID cards', path: '/student-records' },
        { title: 'Messages', path: '/communication' },
        { title: 'Announcements', path: '/announcements' },
        { title: 'Notifications', path: '/notifications' },
        { title: 'My profile', path: '/account/profile' },
      ],
    };

    const allPaths = Array.from(new Set(Object.values(expectedByRole).flat().map((entry) => entry.path)));

    for (const [role, expected] of Object.entries(expectedByRole)) {
      TestBed.resetTestingModule();
      await TestBed.configureTestingModule({
        imports: [App],
        providers: [
          provideRouter(allPaths.map((p) => ({ path: p.slice(1), component: LandingPageComponent }))),
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 500,
                name: `Test ${role}`,
                email: `${role}@example.test`,
                email_verified: true,
                must_change_password: false,
                roles: [role],
                schools: [{ id: 5, name: 'Menelik' }],
              }),
              logout: vi.fn(() => of(void 0)),
            },
          },
          {
            provide: CommunicationApiService,
            useValue: {
              unreadMessagesCount: signal(0),
              unreadNotificationsCount: signal(0),
              resetUnreadCounts: vi.fn(),
              refreshUnreadCounts: vi.fn(() => of(void 0)),
            },
          },
        ],
      }).compileComponents();

      const router = TestBed.inject(Router);
      await router.navigateByUrl('/workspace');
      const fixture = TestBed.createComponent(App);
      fixture.detectChanges();

      const nav = fixture.nativeElement.querySelector('#ems-main-navigation') as HTMLElement;
      expect(nav, `nav missing for ${role}`).not.toBeNull();
      expect(nav.querySelectorAll('h1, h2, h3, .drawer-group').length, `unexpected sidebar headings/groups for ${role}`).toBe(0);

      const links = Array.from(nav.querySelectorAll('a.drawer-link') as NodeListOf<HTMLAnchorElement>);
      const rendered = links.map((a) => ({
        title: a.querySelector('.drawer-link-label')?.textContent?.trim() ?? '',
        path: a.getAttribute('href') ?? '',
      }));
      expect(rendered, `menu mismatch for ${role}`).toEqual(expected);

      // Verify every item keeps its icon SVG and navigating to the second item updates router URL
      for (const link of links) {
        expect(link.querySelector('.drawer-link-tile svg path')?.getAttribute('d')).toBeTruthy();
      }
      const secondLink = links[1];
      secondLink.click();
      await fixture.whenStable();
      fixture.detectChanges();
      expect(router.url, `navigation failed for ${role}`).toBe(expected[1].path);
    }
  });
});
