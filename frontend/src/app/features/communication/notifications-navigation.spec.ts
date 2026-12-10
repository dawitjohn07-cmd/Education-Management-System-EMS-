import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ActivatedRouteSnapshot, provideRouter, Router, RouterStateSnapshot, UrlTree } from '@angular/router';
import { firstValueFrom, Observable, of } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../../app';
import { routes } from '../../app.routes';
import { AuthService } from '../../core/auth/auth.service';
import { roleGuard } from '../../core/auth/role.guard';
import { environment } from '../../../environments/environment';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { StudentApiService } from '../students/student-api.service';
import { AnnouncementsWorkspaceComponent } from './announcements-workspace.component';
import { CommunicationApiService } from './communication-api.service';
import { CommunicationWorkspaceComponent } from './communication-workspace.component';
import { NotificationsWorkspaceComponent } from './notifications-workspace.component';

function authForRole(role: string) {
  const user = {
    id: 77,
    name: `${role} User`,
    email: `${role}@example.test`,
    email_verified: true,
    must_change_password: false,
    roles: [role],
    schools: role === 'system_admin' ? [] : [{ id: 5, name: 'Menelik' }],
  };

  return {
    currentUser: signal(user),
    loadCurrentUser: vi.fn(() => of(user)),
  };
}

describe('Separated Messages & Notifications navigation, badges, and pages', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('shows Messages and Notifications with red unread badges for all authorized roles and enforces Record Officer, Education Officer, and System Admin restrictions', async () => {
    const authorizedRoles = ['teacher', 'director', 'student', 'parent'];

    for (const role of authorizedRoles) {
      TestBed.resetTestingModule();
      await TestBed.configureTestingModule({
        imports: [App],
        providers: [
          provideHttpClient(),
          provideHttpClientTesting(),
          provideRouter(routes),
          { provide: AuthService, useValue: authForRole(role) },
        ],
      }).compileComponents();

      const httpMock = TestBed.inject(HttpTestingController);
      const fixture = TestBed.createComponent(App);
      fixture.detectChanges();

      const req = httpMock.expectOne(`${environment.apiUrl}/communication/unread-counts`);
      req.flush({ data: { unread_messages: 3, unread_notifications: 5 } });
      fixture.detectChanges();

      const links = Array.from(fixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>);
      const messagesLink = links.find((a) => a.getAttribute('href') === '/communication');
      const announcementsLink = links.find((a) => a.getAttribute('href') === '/announcements');
      const notificationsLink = links.find((a) => a.getAttribute('href') === '/notifications');

      expect(messagesLink).toBeTruthy();
      expect(messagesLink?.textContent).toContain('Messages');
      expect(messagesLink?.querySelector('.nav-unread-badge')?.textContent?.trim()).toBe('3');

      expect(announcementsLink).toBeTruthy();
      expect(announcementsLink?.textContent).toContain('Announcements');

      expect(notificationsLink).toBeTruthy();
      expect(notificationsLink?.textContent).toContain('Notifications');
      expect(notificationsLink?.querySelector('.nav-unread-badge')?.textContent?.trim()).toBe('5');

      // When unread counts become zero, badges disappear completely
      const api = TestBed.inject(CommunicationApiService);
      api.unreadMessagesCount.set(0);
      api.unreadNotificationsCount.set(0);
      fixture.detectChanges();
      expect(messagesLink?.querySelector('.nav-unread-badge')).toBeNull();
      expect(notificationsLink?.querySelector('.nav-unread-badge')).toBeNull();

      for (const allowedPath of ['communication', 'announcements', 'notifications']) {
        const route = routes.find((r) => r.path === allowedPath);
        const allowedGuardResult = await firstValueFrom(
          TestBed.runInInjectionContext(() =>
            roleGuard(
              { data: route?.data ?? {} } as unknown as ActivatedRouteSnapshot,
              { url: `/${allowedPath}` } as RouterStateSnapshot,
            ),
          ) as Observable<boolean | UrlTree>,
        );
        expect(allowedGuardResult).toBe(true);
      }

      httpMock.verify();
    }

    // Record Officer keeps Announcements and Notifications (with badge) while Messages link and /communication route access are blocked
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [App, CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter(routes),
        { provide: AuthService, useValue: authForRole('record_officer') },
        { provide: AssessmentApiService, useValue: {} },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    const roRouter = TestBed.inject(Router);
    const roHttpMock = TestBed.inject(HttpTestingController);
    const roFixture = TestBed.createComponent(App);
    roFixture.detectChanges();

    roHttpMock.expectOne(`${environment.apiUrl}/communication/unread-counts`).flush({ data: { unread_messages: 4, unread_notifications: 2 } });
    roFixture.detectChanges();

    const roLinks = Array.from(roFixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>);
    const roHrefs = roLinks.map((a) => a.getAttribute('href'));
    expect(roHrefs).not.toContain('/communication');
    expect(roHrefs).toContain('/announcements');
    expect(roHrefs).toContain('/notifications');
    const roNotificationsLink = roLinks.find((a) => a.getAttribute('href') === '/notifications');
    expect(roNotificationsLink?.querySelector('.nav-unread-badge')?.textContent?.trim()).toBe('2');

    const communicationRoute = routes.find((r) => r.path === 'communication');
    expect(communicationRoute?.data?.['roles']).not.toContain('record_officer');
    expect(communicationRoute?.data?.['roles']).toEqual(
      expect.arrayContaining(['teacher', 'director', 'student', 'parent', 'education_officer']),
    );
    const roMsgGuardResult = await firstValueFrom(
      TestBed.runInInjectionContext(() =>
        roleGuard(
          { data: communicationRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
          { url: '/communication' } as RouterStateSnapshot,
        ),
      ) as Observable<boolean | UrlTree>,
    );
    expect(roMsgGuardResult).toBeInstanceOf(UrlTree);
    expect(roRouter.serializeUrl(roMsgGuardResult as UrlTree)).toBe('/workspace');

    for (const allowedPath of ['announcements', 'notifications']) {
      const route = routes.find((r) => r.path === allowedPath);
      const allowedResult = await firstValueFrom(
        TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: route?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: `/${allowedPath}` } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>,
      );
      expect(allowedResult).toBe(true);
    }

    const roMsgFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    roMsgFixture.detectChanges();
    roHttpMock.expectNone(`${environment.apiUrl}/communication/messages`);
    expect(roMsgFixture.nativeElement.textContent).toContain('Messages are not available for the Record Officer role.');
    roHttpMock.verify();

    // Education Officer keeps Messages and Notifications (with badges) while Announcements link and route access are blocked
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [App, AnnouncementsWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter(routes),
        { provide: AuthService, useValue: authForRole('education_officer') },
      ],
    }).compileComponents();

    const eoRouter = TestBed.inject(Router);
    const eoHttpMock = TestBed.inject(HttpTestingController);
    const eoFixture = TestBed.createComponent(App);
    eoFixture.detectChanges();

    eoHttpMock.expectOne(`${environment.apiUrl}/communication/unread-counts`).flush({ data: { unread_messages: 2, unread_notifications: 1 } });
    eoFixture.detectChanges();

    const eoHrefs = Array.from(eoFixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>)
      .map((a) => a.getAttribute('href'));
    expect(eoHrefs).toContain('/communication');
    expect(eoHrefs).toContain('/notifications');
    expect(eoHrefs).not.toContain('/announcements');

    const announcementsRoute = routes.find((r) => r.path === 'announcements');
    const eoAnnResult = await firstValueFrom(
      TestBed.runInInjectionContext(() =>
        roleGuard(
          { data: announcementsRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
          { url: '/announcements' } as RouterStateSnapshot,
        ),
      ) as Observable<boolean | UrlTree>,
    );
    expect(eoAnnResult).toBeInstanceOf(UrlTree);
    expect(eoRouter.serializeUrl(eoAnnResult as UrlTree)).toBe('/workspace');

    const eoAnnFixture = TestBed.createComponent(AnnouncementsWorkspaceComponent);
    eoAnnFixture.detectChanges();
    eoHttpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    expect(eoAnnFixture.nativeElement.textContent).toContain('Announcements are not available for the Education Officer role.');
    eoHttpMock.verify();

    // System Admin has neither Messages nor Notifications in sidebar or via route guard
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter(routes),
        { provide: AuthService, useValue: authForRole('system_admin') },
      ],
    }).compileComponents();

    const router = TestBed.inject(Router);
    const httpMock = TestBed.inject(HttpTestingController);
    const adminFixture = TestBed.createComponent(App);
    adminFixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/unread-counts`);
    const adminHrefs = Array.from(adminFixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>)
      .map((a) => a.getAttribute('href'));
    expect(adminHrefs).not.toContain('/communication');
    expect(adminHrefs).not.toContain('/announcements');
    expect(adminHrefs).not.toContain('/notifications');

    for (const restrictedPath of ['communication', 'announcements', 'notifications']) {
      const route = routes.find((r) => r.path === restrictedPath);
      const result = await firstValueFrom(
        TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: route?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: `/${restrictedPath}` } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>,
      );
      expect(result).toBeInstanceOf(UrlTree);
      expect(router.serializeUrl(result as UrlTree)).toBe('/workspace');
    }
    httpMock.verify();
  });

  it('keeps the Messages page focused on private conversations without announcements or notifications', async () => {
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('student') },
        { provide: AssessmentApiService, useValue: { myResults: vi.fn(() => of({ data: { student: { id: 12 } } })) } },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const api = TestBed.inject(CommunicationApiService);
    const fixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    fixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({
      data: [
        {
          id: 41,
          school_id: 5,
          student_id: 12,
          body: 'Please bring your signed lab form.',
          read_at: null,
          created_at: '2026-12-08T10:00:00Z',
          sender: { id: 9, name: 'Teacher Physics' },
          recipient: { id: 77, name: 'student User' },
          student: { registration_number: 'REG-12', first_name: 'Dawit', last_name: 'Gebre' },
        },
      ],
      total: 1,
      unread_count: 1,
    });
    httpMock.expectOne(`${environment.apiUrl}/communication/recipients?student_id=12`).flush({ data: [] });
    httpMock.expectNone(`${environment.apiUrl}/notifications`);

    fixture.detectChanges();

    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('Messages');
    expect(text).not.toContain('Publish school announcement');
    expect(text).not.toContain('Published announcements');
    expect(text).not.toContain('No notifications.');
    expect(api.unreadMessagesCount()).toBe(1);
    expect(fixture.nativeElement.querySelector('#chat-thread-modal')).toBeNull();

    // Open conversation in foreground modal, then mark message read
    const row = fixture.nativeElement.querySelector('.conversation-row') as HTMLButtonElement | null;
    expect(row?.textContent).toContain('Teacher Physics');
    row?.click();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#chat-thread-modal')).not.toBeNull();

    const markBtn = Array.from(fixture.nativeElement.querySelectorAll('#chat-thread-modal button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Mark as read');
    markBtn?.click();
    httpMock.expectOne(`${environment.apiUrl}/communication/messages/41/read`).flush({
      message: 'Message marked as read.',
      unread_messages: 0,
    });
    fixture.detectChanges();
    expect(api.unreadMessagesCount()).toBe(0);

    (fixture.nativeElement.querySelector('#chat-modal-close-btn') as HTMLButtonElement | null)?.click();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#chat-thread-modal')).toBeNull();

    httpMock.verify();
  });

  it('displays clear notification source labels, sender context, read-state updates, and syncs unread badge count', async () => {
    await TestBed.configureTestingModule({
      imports: [NotificationsWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const api = TestBed.inject(CommunicationApiService);
    const fixture = TestBed.createComponent(NotificationsWorkspaceComponent);
    fixture.detectChanges();

    const req = httpMock.expectOne(`${environment.apiUrl}/notifications`);
    req.flush({
      data: {
        data: [
          {
            id: 'n-1',
            source: 'assignment',
            source_label: 'Assignment',
            sender_name: 'Teacher Physics',
            data: { event: 'assignment_published', title: 'Optics Homework', message: 'Due Friday.' },
            read_at: null,
            created_at: '2026-12-08T09:00:00Z',
          },
          {
            id: 'n-2',
            source: 'assessment',
            source_label: 'Assessment',
            sender_name: null,
            data: { event: 'results_published', assessment_title: 'Midterm Exam', message: 'Results published.' },
            read_at: null,
            created_at: '2026-12-08T10:00:00Z',
          },
          {
            id: 'n-3',
            source: 'announcement',
            source_label: 'Announcement',
            sender_name: 'Record Officer',
            data: { event: 'announcement_published', title: 'Assembly', message: 'Starts at 8 AM.' },
            read_at: '2026-12-08T11:00:00Z',
            created_at: '2026-12-08T08:00:00Z',
          },
        ],
      },
      unread_count: 2,
    });
    fixture.detectChanges();

    expect(api.unreadNotificationsCount()).toBe(2);
    const pageText = fixture.nativeElement.textContent as string;
    expect(pageText).toContain('Assignment');
    expect(pageText).toContain('Assessment');
    expect(pageText).toContain('Announcement');
    expect(pageText).toContain('From Teacher Physics');
    expect(pageText).toContain('Optics Homework');
    expect(pageText).toContain('Midterm Exam');

    // Mark single notification read updates badge count and read state
    const firstMarkBtn = fixture.nativeElement.querySelector('.notification-card.unread button') as HTMLButtonElement | null;
    firstMarkBtn?.click();
    httpMock.expectOne(`${environment.apiUrl}/notifications/n-1/read`).flush({
      message: 'Notification marked as read.',
      unread_notifications: 1,
    });
    fixture.detectChanges();
    expect(api.unreadNotificationsCount()).toBe(1);

    // Mark all remaining notifications read clears unread count
    const markAllBtn = Array.from(fixture.nativeElement.querySelectorAll('header button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Mark all as read');
    markAllBtn?.click();
    httpMock.expectOne(`${environment.apiUrl}/notifications/read-all`).flush({
      message: 'All notifications marked as read.',
      unread_notifications: 0,
    });
    fixture.detectChanges();
    expect(api.unreadNotificationsCount()).toBe(0);

    httpMock.verify();

    // Education Officer hides Source filter while preserving Status filter and list behavior; Teacher retains Source filter
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [NotificationsWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('education_officer') },
      ],
    }).compileComponents();

    const eoHttp = TestBed.inject(HttpTestingController);
    const eoFixture = TestBed.createComponent(NotificationsWorkspaceComponent);
    eoFixture.detectChanges();
    eoHttp.expectOne(`${environment.apiUrl}/notifications`).flush({
      data: {
        data: [
          {
            id: 'eo-1',
            source: 'message',
            source_label: 'Message',
            sender_name: 'Dave',
            data: { message: 'Regional check-in' },
            read_at: null,
            created_at: '2026-12-09T09:00:00Z',
          },
        ],
      },
      unread_count: 1,
    });
    eoFixture.detectChanges();

    expect(eoFixture.nativeElement.querySelector('select[name="notificationSource"]')).toBeNull();
    const statusSelect = eoFixture.nativeElement.querySelector('select[name="notificationStatus"]') as HTMLSelectElement | null;
    expect(statusSelect).not.toBeNull();
    expect(eoFixture.nativeElement.textContent).toContain('Regional check-in');

    eoFixture.componentInstance.statusFilter = 'unread';
    eoFixture.componentInstance.refresh();
    eoHttp.expectOne(`${environment.apiUrl}/notifications?unread_only=1`).flush({ data: { data: [] }, unread_count: 0 });
    eoHttp.verify();

    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [NotificationsWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('teacher') },
      ],
    }).compileComponents();

    const teacherHttp = TestBed.inject(HttpTestingController);
    const teacherFixture = TestBed.createComponent(NotificationsWorkspaceComponent);
    teacherFixture.detectChanges();
    teacherHttp.expectOne(`${environment.apiUrl}/notifications`).flush({ data: { data: [] }, unread_count: 0 });
    expect(teacherFixture.nativeElement.querySelector('select[name="notificationSource"]')).not.toBeNull();
    expect(teacherFixture.nativeElement.querySelector('select[name="notificationStatus"]')).not.toBeNull();
    teacherHttp.verify();
  });

  it('allows Student and multi-school Parent to compose messages to the relevant school Director and lets Director reply', async () => {
    // 1. Student sees active school Director & Teacher in recipients and sends a message
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('student') },
        {
          provide: AssessmentApiService,
          useValue: {
            myResults: vi.fn(() => of({
              data: {
                student: {
                  id: 12,
                  school_id: 5,
                  registration_number: 'STU-012',
                  first_name: 'Hanna',
                  last_name: 'Tesfaye',
                },
              },
            })),
          },
        },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    let httpMock = TestBed.inject(HttpTestingController);
    const studentFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    studentFixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    httpMock.expectOne(`${environment.apiUrl}/communication/recipients?student_id=12`).flush({
      data: [
        { id: 301, name: 'Dr. Abebe', role: 'director', school_id: 5, school_name: 'Menelik' },
        { id: 302, name: 'Teacher Dawit', role: 'teacher', school_id: 5, school_name: 'Menelik' },
      ],
      student: { id: 12, school_id: 5, school_name: 'Menelik' },
    });
    studentFixture.detectChanges();

    const studentText = studentFixture.nativeElement.textContent as string;
    expect(studentText).toContain('Dr. Abebe · Director (Menelik)');
    expect(studentText).toContain('Menelik');
    studentFixture.componentInstance.recipientId = 301;
    studentFixture.componentInstance.messageBody = 'Hello Director, requesting transcript stamp.';
    studentFixture.componentInstance.sendMessage();

    const studentSendReq = httpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    expect(studentSendReq.request.method).toBe('POST');
    expect(studentSendReq.request.body).toEqual({
      student_id: 12,
      recipient_id: 301,
      body: 'Hello Director, requesting transcript stamp.',
    });
    studentSendReq.flush({ data: { id: 901 } });
    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    httpMock.verify();

    // 2. Parent with linked children in different schools sees each child/school clearly and reloads recipients per school
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('parent') },
        {
          provide: AssessmentApiService,
          useValue: {
            children: vi.fn(() => of({
              data: [
                {
                  id: 21,
                  school_id: 5,
                  registration_number: 'STU-021',
                  first_name: 'Abel',
                  middle_name: '',
                  last_name: 'Kassa',
                  status: 'active',
                  school: { id: 5, name: 'Menelik High' },
                },
                {
                  id: 22,
                  school_id: 9,
                  registration_number: 'STU-022',
                  first_name: 'Sara',
                  middle_name: '',
                  last_name: 'Kassa',
                  status: 'active',
                  school: { id: 9, name: 'Entoto Academy' },
                },
              ],
            })),
          },
        },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    httpMock = TestBed.inject(HttpTestingController);
    const parentFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    parentFixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    parentFixture.detectChanges();

    const childSelectText = parentFixture.nativeElement.querySelector('select[name="linkedStudent"]')?.textContent as string;
    expect(childSelectText).toContain('Abel Kassa — Menelik High');
    expect(childSelectText).toContain('Sara Kassa — Entoto Academy');

    parentFixture.componentInstance.studentId = 22;
    parentFixture.componentInstance.loadRecipients();
    httpMock.expectOne(`${environment.apiUrl}/communication/recipients?student_id=22`).flush({
      data: [{ id: 409, name: 'Director Entoto', role: 'director', school_id: 9, school_name: 'Entoto Academy' }],
      student: { id: 22, school_id: 9, school_name: 'Entoto Academy' },
    });
    parentFixture.detectChanges();

    const parentContext = parentFixture.nativeElement.querySelector('[data-testid="compose-student-school-context"]')?.textContent as string;
    expect(parentContext).toContain('STU-022 · Sara Kassa');
    expect(parentContext).toContain('Entoto Academy');
    const parentRecipients = parentFixture.nativeElement.querySelector('select[name="recipient"]')?.textContent as string;
    expect(parentRecipients).toContain('Director Entoto · Director (Entoto Academy)');
    httpMock.verify();

    // 3. Director can reply directly from a received Student/Parent message
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('director') },
        { provide: AssessmentApiService, useValue: {} },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })) } },
      ],
    }).compileComponents();

    httpMock = TestBed.inject(HttpTestingController);
    const directorFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    directorFixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({
      data: [
        {
          id: 55,
          school_id: 5,
          student_id: 12,
          body: 'Please confirm meeting time.',
          read_at: null,
          created_at: '2026-12-08T10:00:00Z',
          school: { id: 5, name: 'Menelik' },
          sender: { id: 88, name: 'Parent Kassa' },
          recipient: { id: 77, name: 'director User' },
          student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
        },
      ],
      total: 1,
      unread_count: 1,
    });
    directorFixture.detectChanges();

    // Compact list stays collapsed until clicked; clicking opens foreground chat modal
    expect(directorFixture.nativeElement.querySelector('#chat-thread-modal')).toBeNull();
    const conversationCard = directorFixture.nativeElement.querySelector('.conversation-row') as HTMLButtonElement | null;
    expect(conversationCard?.textContent).toContain('Parent Kassa');
    conversationCard?.click();
    directorFixture.detectChanges();

    const modal = directorFixture.nativeElement.querySelector('#chat-thread-modal') as HTMLElement | null;
    expect(modal?.getAttribute('role')).toBe('dialog');
    expect(modal?.getAttribute('aria-modal')).toBe('true');

    const replyTextarea = directorFixture.nativeElement.querySelector('textarea[name="threadReplyBody"]') as HTMLTextAreaElement | null;
    expect(replyTextarea).toBeTruthy();
    if (replyTextarea) {
      replyTextarea.value = 'Tomorrow at 10:00 AM works.';
      replyTextarea.dispatchEvent(new Event('input'));
    }
    directorFixture.detectChanges();

    const sendReplyBtn = Array.from(directorFixture.nativeElement.querySelectorAll('.chat-modal-reply button[type="submit"]') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Send');
    expect(sendReplyBtn).toBeTruthy();
    expect(sendReplyBtn?.disabled).toBe(false);
    sendReplyBtn?.click();

    const directorReplyReq = httpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    expect(directorReplyReq.request.method).toBe('POST');
    expect(directorReplyReq.request.body).toEqual({
      student_id: 12,
      recipient_id: 88,
      body: 'Tomorrow at 10:00 AM works.',
    });
    directorReplyReq.flush({ data: { id: 56 } });
    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    httpMock.verify();
  });

  it('shows compact started-only conversations and opens chronological chat in a foreground modal with Escape/Close return', async () => {
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('student') },
        {
          provide: AssessmentApiService,
          useValue: {
            myResults: vi.fn(() => of({
              data: {
                student: { id: 12, school_id: 5, registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
              },
            })),
          },
        },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    fixture.detectChanges();

    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    // Two available recipients exist, including one with NO messages yet
    httpMock.expectOne(`${environment.apiUrl}/communication/recipients?student_id=12`).flush({
      data: [
        { id: 301, name: 'Director Alpha', role: 'director', school_id: 5, school_name: 'Menelik' },
        { id: 302, name: 'Teacher Dawit', role: 'teacher', school_id: 5, school_name: 'Menelik' },
        { id: 303, name: 'Teacher Unused', role: 'teacher', school_id: 5, school_name: 'Menelik' },
      ],
      student: { id: 12, school_id: 5, school_name: 'Menelik' },
    });
    // Empty messages initially shows empty state + Start a message action, not empty recipient threads
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    fixture.detectChanges();
    const composeSection = fixture.nativeElement.querySelector('#compose-message-section') as HTMLElement | null;
    const messagesSection = fixture.nativeElement.querySelector('.messages-panel') as HTMLElement | null;
    expect(composeSection && messagesSection).toBeTruthy();
    expect(Boolean(composeSection!.compareDocumentPosition(messagesSection!) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
    expect(fixture.nativeElement.querySelectorAll('.conversation-row')).toHaveLength(0);
    expect(fixture.nativeElement.querySelector('.messages-empty-state')?.textContent).toContain('No conversations yet.');
    expect(fixture.nativeElement.querySelector('.messages-empty-state button')?.textContent?.trim()).toBe('Start a message');

    // Load started conversations; only recipients with sent/received messages appear
    fixture.componentInstance.messages.set([
      {
        id: 202,
        school_id: 5,
        student_id: 12,
        body: 'Please visit the office tomorrow.',
        read_at: null,
        created_at: '2026-12-08T10:30:00Z',
        school: { id: 5, name: 'Menelik' },
        sender: { id: 301, name: 'Director Alpha' },
        recipient: { id: 77, name: 'student User' },
        student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
      },
      {
        id: 201,
        school_id: 5,
        student_id: 12,
        body: 'First question about transcript.',
        read_at: '2026-12-08T09:05:00Z',
        created_at: '2026-12-08T09:00:00Z',
        school: { id: 5, name: 'Menelik' },
        sender: { id: 77, name: 'student User' },
        recipient: { id: 301, name: 'Director Alpha' },
        student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
      },
      {
        id: 190,
        school_id: 5,
        student_id: 12,
        body: 'Lab report received.',
        read_at: '2026-12-07T09:00:00Z',
        created_at: '2026-12-07T08:00:00Z',
        school: { id: 5, name: 'Menelik' },
        sender: { id: 302, name: 'Teacher Dawit' },
        recipient: { id: 77, name: 'student User' },
        student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
      },
    ]);
    fixture.detectChanges();

    // No open chat window by default; compact list shows only the 2 started chats sorted by latest activity
    expect(fixture.nativeElement.querySelector('#chat-thread-modal')).toBeNull();
    const conversationRows = Array.from(fixture.nativeElement.querySelectorAll('.conversation-row') as NodeListOf<HTMLButtonElement>);
    expect(conversationRows).toHaveLength(2);
    expect(conversationRows[0].textContent).toContain('Director Alpha');
    expect(conversationRows[0].textContent).toContain('1 unread');
    expect(conversationRows[1].textContent).toContain('Teacher Dawit');
    expect(conversationRows.some((row) => row.textContent?.includes('Teacher Unused'))).toBe(false);

    // Click first conversation card -> opens foreground chat modal in chronological order
    conversationRows[0].click();
    fixture.detectChanges();

    const modal = fixture.nativeElement.querySelector('#chat-thread-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.getAttribute('role')).toBe('dialog');
    expect(modal?.getAttribute('aria-modal')).toBe('true');
    expect(modal?.querySelector('#chat-modal-title')?.textContent).toContain('Director Alpha');

    const threadMessages = Array.from(modal!.querySelectorAll('.thread-message') as NodeListOf<HTMLElement>);
    expect(threadMessages).toHaveLength(2);
    expect(threadMessages[0].getAttribute('data-direction')).toBe('sent');
    expect(threadMessages[0].textContent).toContain('First question about transcript.');
    expect(threadMessages[1].getAttribute('data-direction')).toBe('received');
    expect(threadMessages[1].textContent).toContain('Please visit the office tomorrow.');
    expect(threadMessages[1].textContent).toContain('Unread');

    // Reply inside the open modal
    const replyBox = modal!.querySelector('textarea[name="threadReplyBody"]') as HTMLTextAreaElement;
    replyBox.value = 'Thank you, I will come at 9 AM.';
    replyBox.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    const sendBtn = modal!.querySelector('.chat-modal-reply button[type="submit"]') as HTMLButtonElement;
    sendBtn.click();

    const replyPost = httpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    expect(replyPost.request.body).toEqual({
      student_id: 12,
      recipient_id: 301,
      body: 'Thank you, I will come at 9 AM.',
    });
    replyPost.flush({ data: { id: 203 } });
    httpMock.expectNone(`${environment.apiUrl}/communication/announcements`);
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({
      data: [
        {
          id: 203,
          school_id: 5,
          student_id: 12,
          body: 'Thank you, I will come at 9 AM.',
          read_at: null,
          created_at: '2026-12-08T10:35:00Z',
          school: { id: 5, name: 'Menelik' },
          sender: { id: 77, name: 'student User' },
          recipient: { id: 301, name: 'Director Alpha' },
          student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
        },
        {
          id: 202,
          school_id: 5,
          student_id: 12,
          body: 'Please visit the office tomorrow.',
          read_at: null,
          created_at: '2026-12-08T10:30:00Z',
          school: { id: 5, name: 'Menelik' },
          sender: { id: 301, name: 'Director Alpha' },
          recipient: { id: 77, name: 'student User' },
          student: { registration_number: 'STU-012', first_name: 'Hanna', last_name: 'Tesfaye' },
        },
      ],
      total: 2,
      unread_count: 1,
    });
    fixture.detectChanges();

    // Closing with Escape returns to the conversation list without losing conversations
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#chat-thread-modal')).toBeNull();
    expect(fixture.nativeElement.querySelectorAll('.conversation-row')).toHaveLength(1);
    expect(fixture.nativeElement.querySelector('.conversation-row')?.textContent).toContain('Thank you, I will come at 9 AM.');

    httpMock.verify();
  });

  it('provides a dedicated Announcements page with loading/empty/error states and role-based publishing', async () => {
    // 1. Authorized reader roles (teacher, student, parent) see announcements with accessible badges and NO publish form
    for (const readerRole of ['teacher', 'student', 'parent']) {
      TestBed.resetTestingModule();
      await TestBed.configureTestingModule({
        imports: [AnnouncementsWorkspaceComponent],
        providers: [
          provideHttpClient(),
          provideHttpClientTesting(),
          { provide: AuthService, useValue: authForRole(readerRole) },
        ],
      }).compileComponents();

      const httpMock = TestBed.inject(HttpTestingController);
      const fixture = TestBed.createComponent(AnnouncementsWorkspaceComponent);
      fixture.detectChanges();

      expect(fixture.nativeElement.textContent).toContain('Loading announcements…');

      if (readerRole === 'teacher') {
        httpMock.expectOne(`${environment.apiUrl}/communication/announcements`)
          .flush({ message: 'Unable to fetch announcements.' }, { status: 500, statusText: 'Server Error' });
        fixture.detectChanges();
        expect(fixture.nativeElement.textContent).toContain('Unable to fetch announcements.');

        const retryBtn = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
          .find((btn) => btn.textContent?.trim() === 'Try again');
        retryBtn?.click();
        fixture.detectChanges();
      }

      httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({
        data: [
          {
            id: 71,
            school_id: 5,
            title: 'Midterm Schedule Update',
            body: 'Exams begin Monday at 8:30 AM.',
            audience_roles: ['teacher', 'student', 'parent'],
            published_at: '2026-12-08T09:00:00Z',
            school: { id: 5, name: 'Menelik' },
            author: { id: 3, name: 'Director Abebe' },
          },
          {
            id: 70,
            school_id: 5,
            title: 'Library Hours',
            body: 'Extended study hours this week.',
            audience_roles: ['student'],
            published_at: '2026-12-07T08:00:00Z',
            school: { id: 5, name: 'Menelik' },
            author: { id: 4, name: 'Record Officer' },
          },
        ],
        total: 2,
      });
      fixture.detectChanges();

      const text = fixture.nativeElement.textContent as string;
      expect(text).toContain('Midterm Schedule Update');
      expect(text).toContain('Latest notice');
      expect(text).toContain('Official notice');
      expect(text).toContain('School: Menelik');
      expect(text).toContain('Published by Director Abebe');
      expect(text).not.toContain('Publish school announcement');
      expect(fixture.nativeElement.querySelectorAll('.announcement-card')).toHaveLength(2);
      httpMock.verify();
    }

    // 2. Empty state and Director / Record Officer publish flow
    for (const publisherRole of ['director', 'record_officer']) {
      TestBed.resetTestingModule();
      await TestBed.configureTestingModule({
        imports: [AnnouncementsWorkspaceComponent],
        providers: [
          provideHttpClient(),
          provideHttpClientTesting(),
          { provide: AuthService, useValue: authForRole(publisherRole) },
        ],
      }).compileComponents();

      const httpMock = TestBed.inject(HttpTestingController);
      const fixture = TestBed.createComponent(AnnouncementsWorkspaceComponent);
      fixture.detectChanges();

      httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
      fixture.detectChanges();

      expect(fixture.nativeElement.textContent).toContain('No announcements yet');
      expect(fixture.nativeElement.textContent).toContain('Publish school announcement');

      fixture.componentInstance.announcement.title = 'Parent Teacher Conference';
      fixture.componentInstance.announcement.body = 'Scheduled for Friday afternoon.';
      fixture.componentInstance.publish();

      const publishReq = httpMock.expectOne(`${environment.apiUrl}/communication/announcements`);
      expect(publishReq.request.method).toBe('POST');
      expect(publishReq.request.body).toEqual({
        school_id: 5,
        title: 'Parent Teacher Conference',
        body: 'Scheduled for Friday afternoon.',
        audience_roles: ['student', 'parent'],
      });
      publishReq.flush({
        data: {
          id: 80,
          school_id: 5,
          title: 'Parent Teacher Conference',
          body: 'Scheduled for Friday afternoon.',
          audience_roles: ['student', 'parent'],
          published_at: '2026-12-09T09:00:00Z',
          school: { id: 5, name: 'Menelik' },
          author: { id: 77, name: `${publisherRole} User` },
        },
      });

      httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({
        data: [
          {
            id: 80,
            school_id: 5,
            title: 'Parent Teacher Conference',
            body: 'Scheduled for Friday afternoon.',
            audience_roles: ['student', 'parent'],
            published_at: '2026-12-09T09:00:00Z',
            school: { id: 5, name: 'Menelik' },
            author: { id: 77, name: `${publisherRole} User` },
          },
        ],
        total: 1,
      });
      fixture.detectChanges();
      expect(fixture.nativeElement.textContent).toContain('Announcement published.');
      expect(fixture.nativeElement.textContent).toContain('Parent Teacher Conference');
      httpMock.verify();
    }
  });

  it('allows Education Officer to start a conversation with an authorized Director and lets the Director reply cleanly', async () => {
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: authForRole('education_officer') },
        { provide: AssessmentApiService, useValue: {} },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const eoFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    eoFixture.detectChanges();

    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    httpMock.expectOne(`${environment.apiUrl}/communication/recipients`).flush({
      data: [{ id: 301, name: 'Dave', role: 'director', school_id: 5, school_name: 'Menelik' }],
    });
    eoFixture.detectChanges();

    expect(eoFixture.nativeElement.textContent).toContain('Dave · Director (Menelik)');
    eoFixture.componentInstance.selectOversightRecipient('5:301');
    eoFixture.componentInstance.messageBody = 'Please confirm Term 1 mapping.';
    eoFixture.componentInstance.sendMessage();

    const sendReq = httpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    expect(sendReq.request.method).toBe('POST');
    expect(sendReq.request.body).toEqual({
      school_id: 5,
      recipient_id: 301,
      body: 'Please confirm Term 1 mapping.',
    });
    const createdMsg = {
      id: 951,
      school_id: 5,
      student_id: null,
      body: 'Please confirm Term 1 mapping.',
      read_at: null,
      created_at: '2026-12-09T10:00:00Z',
      school: { id: 5, name: 'Menelik' },
      sender: { id: 77, name: 'education_officer User' },
      recipient: { id: 301, name: 'Dave' },
      student: null,
    };
    sendReq.flush({ data: createdMsg });
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [createdMsg], total: 1, unread_count: 0 });
    eoFixture.detectChanges();
    expect(eoFixture.nativeElement.textContent).toContain('Dave');
    expect(eoFixture.nativeElement.textContent).toContain('Regional oversight');
    httpMock.verify();

    // Director sees the Education Officer oversight thread and replies on the same thread without student_id
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 301,
              name: 'Dave',
              email: 'director@ems.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: AssessmentApiService, useValue: {} },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
      ],
    }).compileComponents();

    const dirHttpMock = TestBed.inject(HttpTestingController);
    const dirFixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    dirFixture.detectChanges();

    dirHttpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [createdMsg], total: 1, unread_count: 1 });
    dirFixture.detectChanges();

    const threadRow = dirFixture.nativeElement.querySelector('.conversation-row') as HTMLButtonElement | null;
    expect(threadRow?.textContent).toContain('education_officer User');
    expect(threadRow?.textContent).toContain('1 unread');
    threadRow?.click();
    dirFixture.detectChanges();

    const modal = dirFixture.nativeElement.querySelector('#chat-thread-modal') as HTMLElement | null;
    expect(modal?.textContent).toContain('Regional oversight');
    dirFixture.componentInstance.replyBody.set('Term 1 mapping is complete.');
    dirFixture.componentInstance.sendThreadReply(dirFixture.componentInstance.activeConversation()!);

    const replyReq = dirHttpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    expect(replyReq.request.method).toBe('POST');
    expect(replyReq.request.body).toEqual({
      school_id: 5,
      recipient_id: 77,
      body: 'Term 1 mapping is complete.',
    });
    replyReq.flush({
      data: {
        ...createdMsg,
        id: 952,
        sender: { id: 301, name: 'Dave' },
        recipient: { id: 77, name: 'education_officer User' },
        body: 'Term 1 mapping is complete.',
      },
    });
    dirHttpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [createdMsg], total: 1, unread_count: 1 });
    dirHttpMock.verify();
  });
});
