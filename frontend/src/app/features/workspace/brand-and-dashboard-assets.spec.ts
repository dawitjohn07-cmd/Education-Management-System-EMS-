import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { of } from 'rxjs';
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
import { WorkspacePageComponent } from './workspace-page.component';

describe('EMS brand logo and dashboard welcome illustration', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('uses images/ems-logo.png across sidebar, landing page, sign-in, first-login, and password reset brand areas', async () => {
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
    expect(sidebarLogo?.getAttribute('src')).toBe('images/ems-logo.png');
    expect(appFixture.nativeElement.querySelector('.drawer-brand-mark')?.textContent?.trim()).toBe('');

    // 2. Landing page (header, hero preview, footer)
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [LandingPageComponent],
      providers: [provideRouter([])],
    }).compileComponents();

    const landingFixture = TestBed.createComponent(LandingPageComponent);
    landingFixture.detectChanges();
    const landingLogos = Array.from(
      landingFixture.nativeElement.querySelectorAll('img[src="images/ems-logo.png"]') as NodeListOf<HTMLImageElement>,
    );
    expect(landingLogos.length).toBe(3);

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
    expect(loginFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.png');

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
    expect(firstLoginFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.png');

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
    expect(resetFixture.nativeElement.querySelector('.auth-brand .brand-mark img')?.getAttribute('src')).toBe('images/ems-logo.png');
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
      expect(img?.getAttribute('src')).toBe('images/dashboard-book.png');
      expect(img?.getAttribute('alt')).toBe('');
    }
  });
});
