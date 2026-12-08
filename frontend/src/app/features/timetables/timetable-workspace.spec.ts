import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AcademicOptions } from '../students/student-api.service';
import { TimetableApiService, TimetableView } from './timetable-api.service';
import { TimetableWorkspaceComponent } from './timetable-workspace.component';

function recordOfficerAuth() {
  return {
    currentUser: signal({
      id: 1,
      name: 'Record Officer',
      email: 'officer@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['record_officer'],
      schools: [{ id: 5, name: 'Menelik' }],
    }),
  };
}

function schoolTimetableOptions(): AcademicOptions {
  return {
    school: { id: 5, name: 'Menelik' },
    academic_years: [
      { id: 53, name: '2026-2027', is_current: true, status: 'active', terms: [{ id: 10, name: 'Term 1', sequence: 1 }] },
      { id: 54, name: '2027-2028', is_current: false, status: 'active', terms: [{ id: 11, name: 'Semester A', sequence: 1 }] },
    ],
    grade_levels: [{ id: 1, name: 'Grade 7', sequence: 7 }],
    subjects: [{ id: 2, name: 'Physics', code: 'PHY' }],
    teachers: [{ id: 260, employee_number: 'T-260', first_name: 'Teacher', last_name: 'Physics' }],
    classes: [
      {
        id: 250,
        name: 'Class 7A',
        grade_level_id: 1,
        academic_year_id: 53,
        grade_level: { id: 1, name: 'Grade 7', sequence: 7 },
        academic_year: { id: 53, name: '2026-2027' },
        sections: [{ id: 300, name: 'A', capacity: 40 }],
      },
      {
        id: 251,
        name: 'Class 7 Future',
        grade_level_id: 1,
        academic_year_id: 54,
        grade_level: { id: 1, name: 'Grade 7', sequence: 7 },
        academic_year: { id: 54, name: '2027-2028' },
        sections: [{ id: 301, name: 'B', capacity: 40 }],
      },
    ],
    class_subjects: [
      {
        id: 400,
        section_id: 300,
        subject_id: 2,
        section: { id: 300, school_class_id: 250, name: 'A' },
        subject: { id: 2, name: 'Physics', code: 'PHY' },
        teacher_assignments: [
          {
            id: 500,
            teacher_id: 260,
            teacher: { first_name: 'Teacher', last_name: 'Physics', employee_number: 'T-260', status: 'active' },
          },
        ],
      },
      {
        id: 401,
        section_id: 301,
        subject_id: 2,
        section: { id: 301, school_class_id: 251, name: 'B' },
        subject: { id: 2, name: 'Physics', code: 'PHY' },
        teacher_assignments: [],
      },
    ],
  };
}

describe('Record Officer Timetable page', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('loads real school options without client school_id, updates dependent selectors on academic year change, and omits Sunday', async () => {
    const options = schoolTimetableOptions();
    const api = {
      options: vi.fn(() => of({ data: options })),
      index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
      create: vi.fn((_payload: unknown) => of({ data: {} as TimetableView })),
    };

    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: TimetableApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', last_name: 'Gebre' }] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(TimetableWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    // School-scoped API calls omit client school_id for Record Officer
    expect(api.options).toHaveBeenCalledWith(undefined);
    expect(api.index).toHaveBeenCalledWith({
      school_id: undefined,
      academic_year_id: undefined,
      weekday: undefined,
      per_page: 100,
    });
    expect(fixture.nativeElement.textContent).toContain('Assigned school: Menelik');
    expect(fixture.nativeElement.querySelector('select[name="school"]')).toBeNull();

    // Auto-selected current academic year populates terms and dependent class_subjects
    expect(component.draft.academic_year_id).toBe(53);
    expect(component.draftTerms().map((term) => term.name)).toEqual(['Term 1']);
    expect(component.filteredClassSubjects().map((item) => item.id)).toEqual([400]);

    // Selecting Class, section and subject populates Assigned teacher
    component.draft.class_subject_id = 400;
    component.classSubjectChanged();
    fixture.detectChanges();
    expect(component.activeTeacherAssignments().map((a) => a.id)).toEqual([500]);
    expect(component.draft.teacher_assignment_id).toBe(500);

    // Changing Academic year refreshes terms & class_subjects and clears incompatible subject/teacher
    component.draft.academic_year_id = 54;
    component.yearChanged();
    fixture.detectChanges();
    expect(component.draftTerms().map((term) => term.name)).toEqual(['Semester A']);
    expect(component.filteredClassSubjects().map((item) => item.id)).toEqual([401]);
    expect(component.draft.class_subject_id).toBeNull();
    expect(component.draft.teacher_assignment_id).toBeNull();

    // Saving sends no client-supplied school_id
    component.draft.academic_year_id = 53;
    component.yearChanged();
    component.draft.class_subject_id = 400;
    component.classSubjectChanged();
    component.draft.weekday = 6;
    component.save();
    expect(api.create).toHaveBeenCalledWith({
      academic_year_id: 53,
      term_id: null,
      section_id: 300,
      class_subject_id: 400,
      teacher_assignment_id: 500,
      weekday: 6,
      period_number: 1,
      starts_at: '08:00',
      ends_at: '08:45',
    });
    expect(api.create.mock.calls[0]?.[0]).not.toHaveProperty('school_id');

    // Weekday filter and form weekday selector exclude Sunday while preserving All days and Monday–Saturday
    const filterOptions = Array.from(
      fixture.nativeElement.querySelectorAll('select[name="filterDay"] option') as NodeListOf<HTMLOptionElement>,
    ).map((opt) => opt.textContent?.trim());
    expect(filterOptions).toEqual(['All days', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);

    const formWeekdayOptions = Array.from(
      fixture.nativeElement.querySelectorAll('select[name="weekday"] option') as NodeListOf<HTMLOptionElement>,
    ).map((opt) => opt.textContent?.trim());
    expect(formWeekdayOptions).toEqual(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
    expect(formWeekdayOptions).not.toContain('Sunday');
  });

  it('shows loading, error with retry, and empty options states clearly', async () => {
    const pendingOptions = new Subject<{ data: AcademicOptions }>();
    const api = {
      options: vi
        .fn()
        .mockReturnValueOnce(pendingOptions)
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 500, error: { message: 'Failed to load timetable options.' } })))
        .mockReturnValueOnce(
          of({
            data: {
              ...schoolTimetableOptions(),
              class_subjects: [],
            },
          }),
        ),
      index: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
    };

    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: TimetableApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', last_name: 'Gebre' }] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(TimetableWorkspaceComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Loading school academic years, classes, subjects, and teachers');

    pendingOptions.error(new HttpErrorResponse({ status: 500, error: { message: 'School options timed out.' } }));
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('School options timed out.');
    expect(fixture.nativeElement.textContent).toContain('Retry loading options');

    // Retry triggers reload and handles error state again
    fixture.componentInstance.loadOptions();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Failed to load timetable options.');

    // Second retry succeeds with empty class_subjects and renders clear empty-state guidance
    fixture.componentInstance.loadOptions();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No class, section, and subject assignments exist for the selected academic year');
  });

  it('renders Student and Parent timetables as a Mon-Sat weekly planner with times on the right and consistent subject colors', async () => {
    const entries: TimetableView[] = [
      {
        id: 1,
        school_id: 5,
        academic_year_id: 53,
        academic_year: '2026-2027',
        term_id: 2,
        term: 'Term 1',
        section_id: 71,
        section: 'B',
        school_class: 'Class 6',
        grade: 'Grade 6',
        class_subject_id: 10,
        teacher_assignment_id: 20,
        subject: 'Physics',
        teacher: { id: 260, name: 'Teacher physics' },
        weekday: 1,
        period_number: 1,
        starts_at: '08:00',
        ends_at: '08:45',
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
        section_id: 71,
        section: 'B',
        school_class: 'Class 6',
        grade: 'Grade 6',
        class_subject_id: 11,
        teacher_assignment_id: 21,
        subject: 'Mathematics',
        teacher: { id: 261, name: 'Hanna Tesfaye' },
        weekday: 3,
        period_number: 1,
        starts_at: '08:00',
        ends_at: '08:45',
        status: 'approved',
        review_note: null,
      },
      {
        id: 3,
        school_id: 5,
        academic_year_id: 53,
        academic_year: '2026-2027',
        term_id: 2,
        term: 'Term 1',
        section_id: 71,
        section: 'B',
        school_class: 'Class 6',
        grade: 'Grade 6',
        class_subject_id: 10,
        teacher_assignment_id: 20,
        subject: 'Physics',
        teacher: { id: 260, name: 'Teacher physics' },
        weekday: 6,
        period_number: 2,
        starts_at: '08:50',
        ends_at: '09:35',
        status: 'approved',
        review_note: null,
      },
    ];

    for (const role of ['student', 'parent']) {
      TestBed.resetTestingModule();
      const api = {
        index: vi.fn(() => of({ data: entries, meta: { total: entries.length, current_page: 1, last_page: 1 } })),
      };

      await TestBed.configureTestingModule({
        imports: [TimetableWorkspaceComponent],
        providers: [
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 528,
                name: 'Dawit Yohans Gebre',
                email: 'dawityohansgebre@gmail.com',
                email_verified: true,
                must_change_password: false,
                roles: [role],
                schools: [],
              }),
            },
          },
          { provide: TimetableApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', last_name: 'Gebre' }] })) } },
        ],
      }).compileComponents();

      const fixture = TestBed.createComponent(TimetableWorkspaceComponent);
      fixture.detectChanges();

      expect(api.index).toHaveBeenCalledWith(expect.objectContaining({ per_page: 100 }));
      if (role === 'parent') {
        // Parent planner is scoped to the selected linked child
        expect(api.index).toHaveBeenCalledWith(expect.objectContaining({ student_id: 257 }));
        expect(fixture.nativeElement.querySelector('select[name="plannerChild"]')).not.toBeNull();
      } else {
        expect(api.index).toHaveBeenCalledWith(expect.not.objectContaining({ student_id: expect.anything() }));
        expect(fixture.nativeElement.querySelector('select[name="plannerChild"]')).toBeNull();
      }

      const headers = Array.from(fixture.nativeElement.querySelectorAll('.planner-grid [role="columnheader"]'))
        .map((el) => (el as HTMLElement).textContent?.trim());
      expect(headers).toEqual(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Time']);
      expect(headers).not.toContain('Sunday');

      const timeCells = Array.from(fixture.nativeElement.querySelectorAll('.planner-time-cell'))
        .map((el) => Array.from((el as HTMLElement).querySelectorAll('span')).map((span) => span.textContent?.trim()).join('–'));
      expect(timeCells).toEqual(['08:00–08:45', '08:50–09:35']);

      const physicsTone = fixture.componentInstance.subjectTone('Physics');
      const mathTone = fixture.componentInstance.subjectTone('Mathematics');
      expect(physicsTone).not.toBe(mathTone);

      const desktopCards = Array.from(fixture.nativeElement.querySelectorAll('.planner-grid .planner-card')) as HTMLElement[];
      expect(desktopCards.length).toBe(3);
      expect(desktopCards[0].textContent).toContain('Physics');
      expect(desktopCards[0].textContent).toContain('08:00–08:45');
      expect(desktopCards[0].textContent).not.toContain('Grade 6');
      expect(desktopCards[0].textContent).not.toContain('Class 6');
      expect(desktopCards[0].textContent).toContain('Teacher physics');
      expect(desktopCards[0].getAttribute('data-subject-tone')).toBe(physicsTone);
      expect(desktopCards[2].getAttribute('data-subject-tone')).toBe(physicsTone);
    }
  });

  it('detects overlapping section schedules inline beside the timetable form and displays backend conflict errors inline', async () => {
    const existingEntry: TimetableView = {
      id: 90,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: null,
      term: null,
      section_id: 300,
      section: 'A',
      school_class: 'Class 7A',
      grade: 'Grade 7',
      class_subject_id: 400,
      teacher_assignment_id: 500,
      subject: 'Physics',
      teacher: { id: 260, name: 'Teacher Physics' },
      weekday: 1,
      period_number: 1,
      starts_at: '08:00',
      ends_at: '08:45',
      status: 'approved',
      review_note: null,
    };
    const api = {
      options: vi.fn(() => of({ data: schoolTimetableOptions() })),
      index: vi.fn(() => of({ data: [existingEntry], meta: { total: 1, current_page: 1, last_page: 1 } })),
      create: vi.fn(() => throwError(() => new HttpErrorResponse({
        status: 422,
        error: { errors: { starts_at: ['Cannot save: this section already has Physics scheduled on Monday (08:00–08:45).'] } },
      }))),
    };

    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: TimetableApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', last_name: 'Gebre' }] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(TimetableWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    // Select subject & overlapping time on Monday 08:15-09:00 (Period 2)
    component.classSubjectChanged(400);
    component.weekdayChanged(1);
    component.periodChanged(2);
    component.startsAtChanged('08:15');
    component.endsAtChanged('09:00');
    fixture.detectChanges();

    const formSection = fixture.nativeElement.querySelector('#timetable-entry-form') as HTMLElement;
    expect(formSection.textContent).toContain('Cannot save: this section already has Physics at this time (08:00–08:45).');
    expect(component.canSubmitDraft()).toBe(false);

    // Move to non-overlapping slot 08:45-09:30 -> conflict clears and submission is enabled
    component.startsAtChanged('08:45');
    component.endsAtChanged('09:30');
    fixture.detectChanges();
    expect(component.draftConflict()).toBeNull();
    expect(component.canSubmitDraft()).toBe(true);

    // If backend rejects with 422, error appears inline inside #timetable-entry-form
    component.save();
    fixture.detectChanges();
    expect(formSection.textContent).toContain('Cannot save: this section already has Physics scheduled on Monday (08:00–08:45).');
  });

  it('detects cross-section teacher conflicts, marks busy teachers, shows field-level day/time errors, and revalidates on changes', async () => {
    const baseOptions = schoolTimetableOptions();
    const multiSectionOptions: AcademicOptions = {
      ...baseOptions,
      classes: [
        ...baseOptions.classes,
        {
          id: 252,
          name: 'Class 7B',
          grade_level_id: 1,
          academic_year_id: 53,
          grade_level: { id: 1, name: 'Grade 7', sequence: 7 },
          academic_year: { id: 53, name: '2026-2027' },
          sections: [{ id: 302, name: 'B', capacity: 40 }],
        },
      ],
      class_subjects: [
        ...baseOptions.class_subjects,
        {
          id: 402,
          section_id: 302,
          subject_id: 2,
          section: { id: 302, school_class_id: 252, name: 'B' },
          subject: { id: 2, name: 'Physics', code: 'PHY' },
          teacher_assignments: [
            {
              id: 502,
              teacher_id: 260,
              teacher: { first_name: 'Teacher', last_name: 'Physics', employee_number: 'T-260', status: 'active' },
            },
          ],
        },
      ],
    };

    const existingSectionAEntry: TimetableView = {
      id: 91,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: null,
      term: null,
      section_id: 300,
      section: 'A',
      school_class: 'Class 7A',
      grade: 'Grade 7',
      class_subject_id: 400,
      teacher_assignment_id: 500,
      subject: 'Physics',
      teacher: { id: 260, name: 'Teacher Physics' },
      weekday: 1,
      period_number: 1,
      starts_at: '08:00',
      ends_at: '08:45',
      status: 'approved',
      review_note: null,
    };

    const api = {
      options: vi.fn(() => of({ data: multiSectionOptions })),
      index: vi.fn(() => of({ data: [existingSectionAEntry], meta: { total: 1, current_page: 1, last_page: 1 } })),
      create: vi.fn(() => of({ data: existingSectionAEntry })),
    };

    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: TimetableApiService, useValue: api },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(TimetableWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    // Select Class 7B / Section B on Monday 08:30-09:15 (overlaps Teacher 260 in Class 7A / Section A)
    component.classSubjectChanged(402);
    component.weekdayChanged(1);
    component.periodChanged(2);
    component.startsAtChanged('08:30');
    component.endsAtChanged('09:15');
    fixture.detectChanges();

    const formSection = fixture.nativeElement.querySelector('#timetable-entry-form') as HTMLElement;
    const teacherOptionsText = Array.from(
      formSection.querySelectorAll('select[name="teacherAssignment"] option') as NodeListOf<HTMLOptionElement>,
    ).map((opt) => opt.textContent?.trim() ?? '').join(' | ');
    expect(teacherOptionsText).toContain('Busy 08:00–08:45');
    expect(component.teacherFieldError()).toContain('Teacher Physics');
    expect(component.teacherFieldError()).toContain('Monday');
    expect(component.teacherFieldError()).toContain('08:00–08:45');
    expect(component.canSubmitDraft()).toBe(false);

    // Changing time to non-overlapping 08:45-09:30 clears the conflict immediately
    component.startsAtChanged('08:45');
    component.endsAtChanged('09:30');
    fixture.detectChanges();
    expect(component.teacherFieldError()).toBeNull();
    expect(component.canSubmitDraft()).toBe(true);

    // Restoring overlap then moving to Tuesday clears the conflict immediately
    component.startsAtChanged('08:15');
    component.endsAtChanged('09:00');
    fixture.detectChanges();
    expect(component.canSubmitDraft()).toBe(false);

    component.weekdayChanged(2);
    fixture.detectChanges();
    expect(component.teacherFieldError()).toBeNull();
    expect(component.canSubmitDraft()).toBe(true);

    // Editing the existing entry excludes itself from conflict checks
    component.edit(existingSectionAEntry);
    fixture.detectChanges();
    expect(component.draftConflict()).toBeNull();
    expect(component.canSubmitDraft()).toBe(true);
  });
});
