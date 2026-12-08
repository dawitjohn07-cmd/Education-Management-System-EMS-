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

  it('shows Messages and Notifications with red unread badges for all authorized roles and hides them for System Admin', async () => {
    const authorizedRoles = ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'];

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
      const notificationsLink = links.find((a) => a.getAttribute('href') === '/notifications');

      expect(messagesLink).toBeTruthy();
      expect(messagesLink?.textContent).toContain('Messages');
      expect(messagesLink?.querySelector('.nav-unread-badge')?.textContent?.trim()).toBe('3');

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

      const notificationsRoute = routes.find((r) => r.path === 'notifications');
      const allowedGuardResult = await firstValueFrom(
        TestBed.runInInjectionContext(() =>
          roleGuard(
            { data: notificationsRoute?.data ?? {} } as unknown as ActivatedRouteSnapshot,
            { url: '/notifications' } as RouterStateSnapshot,
          ),
        ) as Observable<boolean | UrlTree>,
      );
      expect(allowedGuardResult).toBe(true);

      httpMock.verify();
    }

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
    expect(adminHrefs).not.toContain('/notifications');

    for (const restrictedPath of ['communication', 'notifications']) {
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

  it('keeps the Messages page focused on announcements and messages without notifications', async () => {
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

    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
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
    expect(text).toContain('Announcements');
    expect(text).not.toContain('No notifications.');
    expect(api.unreadMessagesCount()).toBe(1);

    // Marking message read decrements unreadMessagesCount from backend response
    const markBtn = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Mark as read');
    markBtn?.click();
    httpMock.expectOne(`${environment.apiUrl}/communication/messages/41/read`).flush({
      message: 'Message marked as read.',
      unread_messages: 0,
    });
    fixture.detectChanges();
    expect(api.unreadMessagesCount()).toBe(0);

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

    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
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
    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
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

    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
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

    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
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

    const replyBtn = Array.from(directorFixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Reply');
    expect(replyBtn).toBeTruthy();
    replyBtn?.click();
    directorFixture.detectChanges();

    const replyTextarea = directorFixture.nativeElement.querySelector('textarea[name="replyBody"]') as HTMLTextAreaElement | null;
    expect(replyTextarea).toBeTruthy();
    if (replyTextarea) {
      replyTextarea.value = 'Tomorrow at 10:00 AM works.';
      replyTextarea.dispatchEvent(new Event('input'));
    }
    directorFixture.detectChanges();

    const sendReplyBtn = Array.from(directorFixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Send reply');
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
    httpMock.expectOne(`${environment.apiUrl}/communication/announcements`).flush({ data: [], total: 0 });
    httpMock.expectOne(`${environment.apiUrl}/communication/messages`).flush({ data: [], total: 0, unread_count: 0 });
    httpMock.verify();
  });
});
