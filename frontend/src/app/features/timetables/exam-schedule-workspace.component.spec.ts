import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { subjectToneFor } from '../../shared/subject-tone';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { ExamScheduleApiService, ExamScheduleView } from './exam-schedule-api.service';
import { ExamScheduleWorkspaceComponent } from './exam-schedule-workspace.component';
import { TimetableApiService } from './timetable-api.service';

function examFixtures(): ExamScheduleView[] {
  return [
    {
      id: 1,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: 2,
      term: 'Term 1',
      school_class_id: 56,
      school_class: 'Class 6',
      grade: 'Grade 6',
      section_id: 71,
      section: 'B',
      subject_id: 234,
      subject: 'Physics',
      teacher_id: 260,
      teacher: { id: 260, name: 'Teacher Physics' },
      title: 'Term 1 Physics Exam',
      exam_date: '2026-12-14',
      starts_at: '08:30',
      ends_at: '10:00',
      room: 'Room 101',
      status: 'approved',
      review_note: null,
    },
    {
      id: 2,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: 2,
      term: 'Term 1',
      school_class_id: 56,
      school_class: 'Class 6',
      grade: 'Grade 6',
      section_id: 71,
      section: 'B',
      subject_id: 229,
      subject: 'Mathematics',
      teacher_id: 261,
      teacher: { id: 261, name: 'Abebe Kebede' },
      title: 'Term 1 Mathematics Exam',
      exam_date: '2026-12-16',
      starts_at: '08:30',
      ends_at: '10:00',
      room: 'Room 102',
      status: 'approved',
      review_note: null,
    },
  ];
}

function examAcademicOptions(): AcademicOptions {
  return {
    school: { id: 5, name: 'Menelik' },
    academic_years: [
      { id: 242, name: '2027-2028', is_current: false, status: 'active', terms: [] },
      { id: 53, name: '2026-2027', is_current: true, status: 'active', terms: [{ id: 2, name: 'Term 1', sequence: 1 }] },
    ],
    grade_levels: [{ id: 56, name: 'Grade 6', sequence: 6 }],
    subjects: [{ id: 234, name: 'Physics', code: 'DEMO-PHY' }],
    teachers: [{ id: 260, employee_number: 'T-260', first_name: 'Teacher', last_name: 'Physics' }],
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
    class_subjects: [
      {
        id: 246,
        section_id: 71,
        subject_id: 234,
        section: { id: 71, school_class_id: 56, name: 'B' },
        subject: { id: 234, name: 'Physics', code: 'DEMO-PHY' },
        teacher_assignments: [
          {
            id: 246,
            teacher_id: 260,
            teacher: { first_name: 'Teacher', last_name: 'Physics', employee_number: 'T-260', status: 'active' },
          },
        ],
      },
    ],
  };
}

describe('ExamScheduleWorkspaceComponent', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('omits Status and Actions columns for Student and Parent views and applies consistent subject colors matching Timetable', async () => {
    for (const role of ['student', 'parent']) {
      TestBed.resetTestingModule();
      const examApi = { index: vi.fn(() => of({ data: examFixtures(), meta: { total: 2, current_page: 1, last_page: 1 } })) };

      await TestBed.configureTestingModule({
        imports: [ExamScheduleWorkspaceComponent],
        providers: [
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 528,
                name: 'Learner User',
                email: 'learner@example.test',
                email_verified: true,
                must_change_password: false,
                roles: [role],
                schools: [{ id: 5, name: 'Menelik' }],
              }),
            },
          },
          { provide: ExamScheduleApiService, useValue: examApi },
          { provide: TimetableApiService, useValue: { options: vi.fn() } },
          { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
        ],
      }).compileComponents();

      const fixture = TestBed.createComponent(ExamScheduleWorkspaceComponent);
      fixture.detectChanges();

      const headers = Array.from(fixture.nativeElement.querySelectorAll('.exam-table-learner thead th') as NodeListOf<HTMLElement>)
        .map((th) => th.textContent?.trim());
      expect(headers).toEqual(['Exam', 'Date & time', 'Class / section', 'Subject', 'Teacher', 'Room']);
      expect(headers).not.toContain('Status');
      expect(headers).not.toContain('Actions');

      const rows = Array.from(fixture.nativeElement.querySelectorAll('.exam-table-learner tbody tr.exam-row') as NodeListOf<HTMLElement>);
      expect(rows.length).toBe(2);
      expect(rows[0].getAttribute('data-subject-tone')).toBe(subjectToneFor('Physics'));
      expect(rows[1].getAttribute('data-subject-tone')).toBe(subjectToneFor('Mathematics'));
      expect(subjectToneFor('Physics')).not.toBe(subjectToneFor('Mathematics'));

      // Responsive mobile cards render for narrow viewports without Status or Actions
      const mobileCards = fixture.nativeElement.querySelectorAll('.exam-mobile-card');
      expect(mobileCards.length).toBe(2);
      expect(mobileCards[0].textContent).toContain('Term 1 Physics Exam');
      expect(mobileCards[0].textContent).not.toContain('approved');
    }
  });

  it('populates Class/Section/Subject and Assigned Teacher selectors for Record Officer and keeps Status/Actions columns', async () => {
    const examApi = {
      index: vi.fn(() => of({
        data: [{ ...examFixtures()[0], status: 'draft' as const }],
        meta: { total: 1, current_page: 1, last_page: 1 },
      })),
    };
    const timetableApi = { options: vi.fn(() => of({ data: examAcademicOptions() })) };

    await TestBed.configureTestingModule({
      imports: [ExamScheduleWorkspaceComponent],
      providers: [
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
          },
        },
        { provide: ExamScheduleApiService, useValue: examApi },
        { provide: TimetableApiService, useValue: timetableApi },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(ExamScheduleWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(timetableApi.options).toHaveBeenCalledWith(undefined);
    expect(component.draft.academic_year_id).toBe(53);
    expect(component.filteredClassSubjects().length).toBe(1);
    expect(component.draft.class_subject_id).toBe(246);
    expect(component.activeTeacherAssignments().length).toBe(1);
    expect(component.draft.teacher_id).toBe(260);

    const subjectOptions = fixture.nativeElement.querySelectorAll('select[name="classSubject"] option');
    const teacherOptions = fixture.nativeElement.querySelectorAll('select[name="teacher"] option');
    expect(subjectOptions.length).toBe(2); // placeholder + Physics
    expect(teacherOptions.length).toBe(2); // placeholder + Teacher Physics

    const headers = Array.from(fixture.nativeElement.querySelectorAll('table thead th') as NodeListOf<HTMLElement>)
      .map((th) => th.textContent?.trim());
    expect(headers).toContain('Status');
    expect(headers).toContain('Actions');
  });

  it('shows loading, error retry, and empty-option states clearly for Record Officer', async () => {
    const pendingOptions = new Subject<{ data: AcademicOptions }>();
    const timetableApi = {
      options: vi.fn()
        .mockReturnValueOnce(pendingOptions)
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 500, error: { message: 'Exam options failed.' } })))
        .mockReturnValueOnce(of({ data: { ...examAcademicOptions(), class_subjects: [] } })),
    };

    await TestBed.configureTestingModule({
      imports: [ExamScheduleWorkspaceComponent],
      providers: [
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
          },
        },
        { provide: ExamScheduleApiService, useValue: { index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })) } },
        { provide: TimetableApiService, useValue: timetableApi },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(ExamScheduleWorkspaceComponent);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Loading school academic years, classes, subjects, and teachers');

    pendingOptions.error(new HttpErrorResponse({ status: 500, error: { message: 'Temporary error.' } }));
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Temporary error.');
    expect(fixture.nativeElement.textContent).toContain('Retry loading options');

    fixture.componentInstance.loadOptions();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Exam options failed.');

    fixture.componentInstance.loadOptions();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No class, section, and subject assignments exist for the selected academic year');
  });
});
