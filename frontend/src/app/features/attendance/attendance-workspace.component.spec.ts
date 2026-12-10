import { HttpErrorResponse, provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { environment } from '../../../environments/environment';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { StudentApiService, StudentView } from '../students/student-api.service';
import { AttendanceWorkspaceComponent } from './attendance-workspace.component';

function makeStudent(id: number, firstName: string, lastName: string, reg: string, enrollmentId: number, sectionId: number): StudentView {
  return {
    id,
    user_id: null,
    school_id: 5,
    registration_number: reg,
    first_name: firstName,
    middle_name: null,
    last_name: lastName,
    date_of_birth: null,
    gender: 'female',
    status: 'active',
    enrollments: [
      {
        id: enrollmentId,
        academic_year_id: 242,
        academic_year: '2027-2028',
        school_class_id: 280,
        school_class: 'Class 9',
        class: 'Class 9',
        grade: 'Grade 9',
        section_id: sectionId,
        section: 'A',
        enrolled_on: '2027-09-01',
        status: 'active',
      },
    ],
  };
}

describe('AttendanceWorkspaceComponent (Teacher usability & duplicate handling)', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('loads students on section selection, defaults to present, supports bulk mark, search, notes, live counts, and confirmation before saving', async () => {
    const s1 = makeStudent(1, 'Hana', 'Bekele', 'QA/1001', 901, 281);
    const s2 = makeStudent(2, 'Dawit', 'Gebre', 'QA/1002', 902, 281);

    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 30,
              name: 'Teacher Physics',
              email: 'teacher@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['teacher'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        {
          provide: AssessmentApiService,
          useValue: {
            options: vi.fn(() =>
              of({
                data: {
                  assignments: [
                    {
                      teacher_assignment_id: 1,
                      class_subject_id: 2,
                      section_id: 71,
                      section: 'B',
                      school_class_id: 70,
                      school_class: 'Class 6',
                      grade: 'Grade 6',
                      school_id: 5,
                      academic_year_id: 53,
                      academic_year: '2026-2027',
                      subject_id: 3,
                      subject: 'Physics',
                      subject_code: 'PHY',
                      terms: [],
                    },
                    {
                      teacher_assignment_id: 2,
                      class_subject_id: 4,
                      section_id: 281,
                      section: 'A',
                      school_class_id: 280,
                      school_class: 'Class 9',
                      grade: 'Grade 9',
                      school_id: 5,
                      academic_year_id: 242,
                      academic_year: '2027-2028',
                      subject_id: 3,
                      subject: 'Physics',
                      subject_code: 'PHY',
                      terms: [],
                    },
                  ],
                  assessment_types: ['Quiz'],
                },
              }),
            ),
          },
        },
        {
          provide: StudentApiService,
          useValue: {
            list: vi.fn((filters: { section_id?: number }) =>
              of({
                data: filters.section_id === 281 ? [s1, s2] : [],
                meta: { current_page: 1, last_page: 1, total: filters.section_id === 281 ? 2 : 0 },
              }),
            ),
          },
        },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    const component = fixture.componentInstance;
    fixture.detectChanges();

    httpMock.match(`${environment.apiUrl}/attendance/sessions?per_page=50`).forEach((req) =>
      req.flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
    );
    fixture.detectChanges();

    // Newest academic year section (281) is auto-selected and both active students default to Present
    expect(component.sectionId).toBe(281);
    expect(component.liveCounts()).toEqual({ total: 2, present: 2, absent: 0, late: 0, excused: 0 });
    expect(component.hasUnsavedChanges()).toBe(false);

    // Mark all absent updates live totals and flags unsaved changes
    component.markAll('absent');
    fixture.detectChanges();
    expect(component.liveCounts()).toEqual({ total: 2, present: 0, absent: 2, late: 0, excused: 0 });
    expect(component.hasUnsavedChanges()).toBe(true);

    // Search narrows visible rows without dropping marks
    component.studentSearch.set('Dawit');
    fixture.detectChanges();
    expect(component.filteredRosterRows().map((r) => r.enrollmentId)).toEqual([902]);

    // Update Dawit to late with an optional note
    component.setStatus(902, 'late');
    component.setNote(902, 'Bus delay');
    component.studentSearch.set('');
    fixture.detectChanges();
    expect(component.liveCounts()).toEqual({ total: 2, present: 0, absent: 1, late: 1, excused: 0 });

    // Clicking Save opens confirmation dialog first (does not POST prematurely)
    component.requestSaveSession();
    fixture.detectChanges();
    expect(component.activeDialog()?.title).toContain('Grade 9 · Class 9 / A');

    // Confirming keeps dialog open until POST completes; error keeps dialog open so user can retry
    component.confirmDialogAction(null);
    expect(component.activeDialog()).not.toBeNull();
    const failedPostReq = httpMock.expectOne(`${environment.apiUrl}/attendance/sessions`);
    failedPostReq.flush(
      { message: 'Attendance already exists for this section and date.' },
      { status: 422, statusText: 'Unprocessable Content' },
    );
    fixture.detectChanges();
    expect(component.activeDialog()).not.toBeNull();
    expect(fixture.nativeElement.querySelector('app-confirm-dialog')?.textContent).toContain('Attendance already exists for this section and date.');

    // Retrying succeeds and closes dialog cleanly with success feedback
    component.confirmDialogAction(null);
    const postReq = httpMock.expectOne(`${environment.apiUrl}/attendance/sessions`);
    expect(postReq.request.body.records).toEqual([
      { student_enrollment_id: 901, status: 'absent' },
      { student_enrollment_id: 902, status: 'late', notes: 'Bus delay' },
    ]);
    postReq.flush({
      data: {
        id: 55,
        section_id: 281,
        section_label: 'Grade 9 · Class 9 / A',
        attendance_date: component.todayDate,
        is_future_dated: false,
        session_type: 'daily',
        period_number: 0,
        status: 'draft',
        summary: { total: 2, present: 0, absent: 1, late: 1, excused: 0 },
      },
    });
    httpMock.match(`${environment.apiUrl}/attendance/sessions?per_page=50`).forEach((req) =>
      req.flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
    );
    fixture.detectChanges();

    expect(component.activeDialog()).toBeNull();
    expect(component.hasUnsavedChanges()).toBe(false);
    expect(component.recordNotice()).toContain('Attendance saved as a draft');
  });

  it('prevents duplicates, allows editing draft sessions only, prevents future dates, and displays readable section labels and future-date flags', async () => {
    const s1 = makeStudent(1, 'Hana', 'Bekele', 'QA/1001', 901, 281);

    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 30,
              name: 'Teacher Physics',
              email: 'teacher@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['teacher'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        {
          provide: AssessmentApiService,
          useValue: {
            options: vi.fn(() =>
              of({
                data: {
                  assignments: [
                    {
                      teacher_assignment_id: 2,
                      class_subject_id: 4,
                      section_id: 281,
                      section: 'A',
                      school_class_id: 280,
                      school_class: 'Class 9',
                      grade: 'Grade 9',
                      school_id: 5,
                      academic_year_id: 242,
                      academic_year: '2027-2028',
                      subject_id: 3,
                      subject: 'Physics',
                      subject_code: 'PHY',
                      terms: [],
                    },
                  ],
                  assessment_types: ['Quiz'],
                },
              }),
            ),
          },
        },
        {
          provide: StudentApiService,
          useValue: {
            list: vi.fn(() => of({ data: [s1], meta: { current_page: 1, last_page: 1, total: 1 } })),
          },
        },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    const component = fixture.componentInstance;
    const today = component.todayDate;
    fixture.detectChanges();

    httpMock.expectOne(`${environment.apiUrl}/attendance/sessions?per_page=50`).flush({
      data: [
        {
          id: 90,
          section_id: 281,
          section_label: 'Grade 9 · Class 9 / A',
          attendance_date: '2027-10-18',
          is_future_dated: true,
          session_type: 'daily',
          period_number: 0,
          status: 'approved',
          summary: { total: 1, present: 1, absent: 0, late: 0, excused: 0 },
          records: [],
        },
        {
          id: 91,
          section_id: 281,
          section_label: 'Grade 9 · Class 9 / A',
          attendance_date: today,
          is_future_dated: false,
          session_type: 'daily',
          period_number: 0,
          status: 'draft',
          summary: { total: 1, present: 0, absent: 1, late: 0, excused: 0 },
          records: [{ student_enrollment_id: 901, status: 'absent', notes: 'Sick', student: { first_name: 'Hana', last_name: 'Bekele' } }],
        },
      ],
      meta: { current_page: 1, last_page: 2, total: 52 },
    });
    fixture.detectChanges();

    const root = fixture.nativeElement as HTMLElement;
    // Duplicate draft detected for today -> blocks creating duplicate and offers Edit draft
    expect(component.existingMatchingSession()?.id).toBe(91);
    expect(component.canSaveForm()).toBe(false);
    expect(root.textContent).toContain('Attendance is already recorded');
    expect(root.textContent).toContain('Grade 9 · Class 9 / A');
    expect(root.textContent).toContain('Future-dated');
    expect(root.textContent).toContain('Page 1 of 2');

    // Editing draft preloads marks + notes and updates via PUT
    component.startEditSession(component.existingMatchingSession()!);
    fixture.detectChanges();
    expect(component.editingSessionId()).toBe(91);
    expect(component.marks[901]).toBe('absent');
    expect(component.notes[901]).toBe('Sick');

    component.setStatus(901, 'excused');
    component.requestSaveSession();
    component.confirmDialogAction(null);
    const putReq = httpMock.expectOne(`${environment.apiUrl}/attendance/sessions/91`);
    expect(putReq.request.method).toBe('PUT');
    expect(putReq.request.body.records).toEqual([{ student_enrollment_id: 901, status: 'excused', notes: 'Sick' }]);
    putReq.flush({ data: { id: 91, section_id: 281, attendance_date: today, session_type: 'daily', status: 'draft' } });
    httpMock.match(`${environment.apiUrl}/attendance/sessions?per_page=50`).forEach((req) =>
      req.flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
    );
    fixture.detectChanges();

    // Future date is rejected client-side
    component.dateChanged('2099-01-01');
    fixture.detectChanges();
    expect(component.isFutureDateSelected()).toBe(true);
    expect(component.canSaveForm()).toBe(false);
    expect(root.textContent).toContain('Attendance cannot be recorded for a future date');
  });

  it('prefers current-year populated sections, omits client school_id, shows loading/error/empty states, and filters out non-active enrollments', async () => {
    const options$ = new Subject<{ data: { assignments: unknown[]; assessment_types: string[] } }>();
    const studentWithCompletedAndActive: StudentView = {
      ...makeStudent(10, 'Saba', 'Desta', 'DEMO-ST-023', 801, 79),
      enrollments: [
        {
          id: 800,
          academic_year_id: 53,
          academic_year: '2026-2027',
          school_class_id: 78,
          school_class: 'Class 9',
          class: 'Class 9',
          grade: 'Grade 9',
          section_id: 79,
          section: 'A',
          enrolled_on: '2026-09-01',
          status: 'completed',
        },
        {
          id: 801,
          academic_year_id: 53,
          academic_year: '2026-2027',
          school_class_id: 78,
          school_class: 'Class 9',
          class: 'Class 9',
          grade: 'Grade 9',
          section_id: 79,
          section: 'A',
          enrolled_on: '2026-09-01',
          status: 'active',
        },
      ],
    };

    const studentListMock = vi.fn((filters: { section_id?: number; school_id?: number; per_page?: number }) => {
      if (filters.section_id === 79) {
        return of({ data: [studentWithCompletedAndActive], meta: { current_page: 1, last_page: 1, total: 1 } });
      }
      if (filters.section_id === 71) {
        return of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
      }
      return throwError(() => new HttpErrorResponse({ status: 500, error: { message: 'Roster service unavailable.' } }));
    });

    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 31,
              name: 'Abebe Kebede',
              email: 'demo.teacher.math@ems-demo.test',
              email_verified: true,
              must_change_password: false,
              roles: ['teacher'],
              schools: [],
            }),
          },
        },
        {
          provide: AssessmentApiService,
          useValue: { options: vi.fn(() => options$) },
        },
        {
          provide: StudentApiService,
          useValue: { list: studentListMock },
        },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    const component = fixture.componentInstance;
    fixture.detectChanges();

    httpMock.match(`${environment.apiUrl}/attendance/sessions?per_page=50`).forEach((req) =>
      req.flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
    );
    fixture.detectChanges();

    // Loading state is shown while assigned sections are still fetching
    expect(fixture.nativeElement.textContent).toContain('Loading your assigned sections');

    // Emit options with empty current section (71), future section (281), and populated current section (79)
    options$.next({
      data: {
        assignments: [
          {
            teacher_assignment_id: 1,
            class_subject_id: 11,
            section_id: 71,
            section: 'B',
            school_class_id: 70,
            school_class: 'Class 6',
            grade: 'Grade 6',
            school_id: 5,
            academic_year_id: 53,
            academic_year: '2026-2027',
            academic_year_is_current: true,
            active_student_count: 0,
            subject_id: 1,
            subject: 'Mathematics',
            subject_code: 'MATH',
            terms: [],
          },
          {
            teacher_assignment_id: 2,
            class_subject_id: 12,
            section_id: 281,
            section: 'A',
            school_class_id: 280,
            school_class: 'Class 9',
            grade: 'Grade 9',
            school_id: 5,
            academic_year_id: 242,
            academic_year: '2027-2028',
            academic_year_is_current: false,
            active_student_count: 2,
            subject_id: 1,
            subject: 'Mathematics',
            subject_code: 'MATH',
            terms: [],
          },
          {
            teacher_assignment_id: 3,
            class_subject_id: 13,
            section_id: 79,
            section: 'A',
            school_class_id: 78,
            school_class: 'Class 9',
            grade: 'Grade 9',
            school_id: 5,
            academic_year_id: 53,
            academic_year: '2026-2027',
            academic_year_is_current: true,
            active_student_count: 11,
            subject_id: 1,
            subject: 'Mathematics',
            subject_code: 'MATH',
            terms: [],
          },
        ],
        assessment_types: ['Quiz'],
      },
    });
    options$.complete();
    fixture.detectChanges();

    // Auto-selects populated current-year section 79 (not empty 71 or future 281) and omits client school_id
    expect(component.sectionId).toBe(79);
    expect(studentListMock).toHaveBeenCalledWith({ section_id: 79, per_page: 100 });
    expect(component.rosterRows().map((r) => r.enrollmentId)).toEqual([801]);
    expect(fixture.nativeElement.textContent).toContain('Saba Desta');

    // Empty section shows clear empty state
    component.sectionSelected(71);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No active students are enrolled in Grade 6 · Class 6 / B.');

    // Error state shows server message with Retry button
    component.sectionSelected(281);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Roster service unavailable.');
  });

  it('accepts yesterday and today after crossing local midnight and rejects tomorrow', async () => {
    vi.useFakeTimers();
    // Open page just before local midnight on 2026-12-09
    vi.setSystemTime(new Date(2026, 11, 9, 23, 55, 0));

    try {
      const s1 = makeStudent(1, 'Hana', 'Bekele', 'QA/1001', 901, 281);

      await TestBed.configureTestingModule({
        imports: [AttendanceWorkspaceComponent],
        providers: [
          provideHttpClient(),
          provideHttpClientTesting(),
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 30,
                name: 'Teacher Physics',
                email: 'teacher@example.test',
                email_verified: true,
                must_change_password: false,
                roles: ['teacher'],
                schools: [{ id: 5, name: 'Menelik' }],
              }),
            },
          },
          {
            provide: AssessmentApiService,
            useValue: {
              options: vi.fn(() =>
                of({
                  data: {
                    assignments: [
                      {
                        teacher_assignment_id: 2,
                        class_subject_id: 4,
                        section_id: 281,
                        section: 'A',
                        school_class_id: 280,
                        school_class: 'Class 9',
                        grade: 'Grade 9',
                        school_id: 5,
                        academic_year_id: 242,
                        academic_year: '2027-2028',
                        subject_id: 3,
                        subject: 'Physics',
                        subject_code: 'PHY',
                        terms: [],
                      },
                    ],
                    assessment_types: ['Quiz'],
                  },
                }),
              ),
            },
          },
          {
            provide: StudentApiService,
            useValue: {
              list: vi.fn(() => of({ data: [s1], meta: { current_page: 1, last_page: 1, total: 1 } })),
            },
          },
        ],
      }).compileComponents();

      const httpMock = TestBed.inject(HttpTestingController);
      const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
      const component = fixture.componentInstance;
      fixture.detectChanges();

      httpMock.expectOne(`${environment.apiUrl}/attendance/sessions?per_page=50`).flush({
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
      });
      fixture.detectChanges();

      // Advance past local midnight into 2026-12-10
      vi.setSystemTime(new Date(2026, 11, 10, 0, 15, 0));

      // Yesterday (2026-12-09) is accepted
      component.dateChanged('2026-12-09');
      fixture.detectChanges();
      expect(component.isFutureDateSelected()).toBe(false);
      expect(component.canSaveForm()).toBe(true);

      // Today (2026-12-10) is accepted
      component.dateChanged('2026-12-10');
      fixture.detectChanges();
      expect(component.todayDate).toBe('2026-12-10');
      expect(component.isFutureDateSelected()).toBe(false);
      expect(component.canSaveForm()).toBe(true);
      expect(fixture.nativeElement.textContent).not.toContain('Attendance cannot be recorded for a future date');

      // Tomorrow (2026-12-11) is rejected
      component.dateChanged('2026-12-11');
      fixture.detectChanges();
      expect(component.isFutureDateSelected()).toBe(true);
      expect(component.canSaveForm()).toBe(false);
      expect(fixture.nativeElement.textContent).toContain('Attendance cannot be recorded for a future date');
    } finally {
      vi.useRealTimers();
    }
  });
});
