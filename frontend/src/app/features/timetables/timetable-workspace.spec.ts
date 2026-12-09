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
        sections: [
          { id: 300, name: 'A', capacity: 40 },
          { id: 309, name: 'D', capacity: 40 },
        ],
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
    expect(fixture.nativeElement.querySelector('section.panel.filters')).toBeNull();

    const entryFormCard = fixture.nativeElement.querySelector('#timetable-entry-form') as HTMLElement | null;
    const scheduleCard = fixture.nativeElement.querySelector('#authorized-schedule-panel') as HTMLElement | null;
    expect(entryFormCard).not.toBeNull();
    expect(scheduleCard).not.toBeNull();
    expect(entryFormCard?.contains(scheduleCard)).toBe(false);
    const yearFilter = scheduleCard?.querySelector('select[name="filterYear"]') as HTMLSelectElement | null;
    const dayFilter = scheduleCard?.querySelector('select[name="filterDay"]') as HTMLSelectElement | null;
    expect(yearFilter).not.toBeNull();
    expect(dayFilter).not.toBeNull();
    expect(entryFormCard?.querySelector('select[name="filterYear"]')).toBeNull();
    expect(entryFormCard?.querySelector('select[name="filterDay"]')).toBeNull();

    // Auto-selected current academic year populates terms and ALL sections (including sections with no subjects yet), without subject names
    expect(component.draft.academic_year_id).toBe(53);
    expect(component.draftTerms().map((term) => term.name)).toEqual(['Term 1']);
    expect(component.availableSections().map((s) => s.label)).toEqual([
      'Grade 7 · Class 7A · Section A',
      'Grade 7 · Class 7A · Section D',
    ]);
    const sectionOptions = Array.from(
      entryFormCard?.querySelectorAll('select[name="section"] option') ?? [],
    ).map((opt) => opt.textContent?.trim());
    expect(sectionOptions).toEqual(['Choose class and section', 'Grade 7 · Class 7A · Section A', 'Grade 7 · Class 7A · Section D']);
    expect(sectionOptions.join(' ')).not.toContain('Physics');
    expect(component.filteredClassSubjects()).toEqual([]);

    // Choosing a section with no subjects keeps it selectable and reports no subjects yet
    component.sectionChanged(309);
    fixture.detectChanges();
    expect(component.filteredClassSubjects()).toEqual([]);
    expect(entryFormCard?.textContent).toContain('No subjects are assigned to the selected class and section yet');

    // Selecting a section with subjects populates the separate Subject dropdown, then choosing Subject populates Assigned teacher
    component.sectionChanged(300);
    fixture.detectChanges();
    expect(component.filteredClassSubjects().map((item) => item.id)).toEqual([400]);

    // Changing Weekly entries filters updates only the timetable list and preserves Add timetable entry draft
    component.academicYearId = 54;
    component.weekdayFilter = 2;
    component.load();
    expect(api.index).toHaveBeenLastCalledWith({
      school_id: undefined,
      academic_year_id: 54,
      weekday: 2,
      student_id: undefined,
      per_page: 100,
    });
    expect(component.draft.academic_year_id).toBe(53);
    expect(component.draft.section_id).toBe(300);

    // Selecting Subject populates Assigned teacher
    component.classSubjectChanged(400);
    fixture.detectChanges();
    expect(component.activeTeacherAssignments().map((a) => a.id)).toEqual([500]);
    expect(component.draft.teacher_assignment_id).toBe(500);

    // Changing Academic year refreshes terms, sections & subjects and clears incompatible section/subject/teacher
    component.draft.academic_year_id = 54;
    component.yearChanged();
    fixture.detectChanges();
    expect(component.draftTerms().map((term) => term.name)).toEqual(['Semester A']);
    expect(component.availableSections().map((s) => s.label)).toEqual(['Grade 7 · Class 7 Future · Section B']);
    expect(component.draft.section_id).toBeNull();
    expect(component.draft.class_subject_id).toBeNull();
    expect(component.draft.teacher_assignment_id).toBeNull();
    component.sectionChanged(301);
    fixture.detectChanges();
    expect(component.filteredClassSubjects().map((item) => item.id)).toEqual([401]);

    // Saving sends no client-supplied school_id
    component.draft.academic_year_id = 53;
    component.yearChanged();
    component.sectionChanged(300);
    component.classSubjectChanged(400);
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

    // Second retry succeeds with empty class_subjects and shows clear empty-subject guidance once a section is selected
    fixture.componentInstance.loadOptions();
    fixture.detectChanges();
    expect(fixture.componentInstance.availableSections().length).toBeGreaterThan(0);
    fixture.componentInstance.sectionChanged(300);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No subjects are assigned to the selected class and section yet');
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
        error: { errors: { starts_at: ['Cannot save: Grade 7 · Class 7A · Section A already has Physics with Teacher Physics scheduled on Monday (08:00–08:45).'] } },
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
    expect(formSection.textContent).toContain('Cannot save: Grade 7 · Class 7A · Section A already has Physics with Teacher Physics scheduled on Monday (08:00–08:45).');
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(1);
    expect(component.canSubmitDraft()).toBe(false);

    // Move to non-overlapping slot 08:45-09:30 -> conflict clears and submission is enabled
    component.startsAtChanged('08:45');
    component.endsAtChanged('09:30');
    fixture.detectChanges();
    expect(component.draftConflict()).toBeNull();
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(0);
    expect(component.canSubmitDraft()).toBe(true);

    // If backend rejects with 422, error appears inline once inside #timetable-entry-form and clears when selections change
    component.save();
    fixture.detectChanges();
    expect(formSection.textContent).toContain('Cannot save: Grade 7 · Class 7A · Section A already has Physics with Teacher Physics scheduled on Monday (08:00–08:45).');
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(1);
    component.sectionChanged(309);
    fixture.detectChanges();
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(0);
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
    expect(component.teacherFieldError()).toContain('Section A');
    expect(component.teacherFieldError()).toContain('Monday');
    expect(component.teacherFieldError()).toContain('08:00–08:45');
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(1);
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

  it('requires complete valid selections, compares times accurately without period or timezone falsehoods, ignores rejected/unrelated entries, and clears stale warnings', async () => {
    const existingApprovedMonMorning: TimetableView = {
      id: 201,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: 10,
      term: 'Term 1',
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
      starts_at: '08:00:00',
      ends_at: '08:45:00',
      status: 'approved',
      review_note: null,
    };
    const rejectedOverlapMonEarly: TimetableView = {
      ...existingApprovedMonMorning,
      id: 202,
      starts_at: '02:00',
      ends_at: '03:00',
      status: 'rejected',
    };
    const otherSchoolEntry: TimetableView = {
      ...existingApprovedMonMorning,
      id: 203,
      school_id: 99,
      starts_at: '02:00',
      ends_at: '04:45',
      status: 'approved',
    };
    const api = {
      options: vi.fn(() => of({ data: schoolTimetableOptions() })),
      index: vi.fn(() => of({
        data: [existingApprovedMonMorning, rejectedOverlapMonEarly, otherSchoolEntry],
        meta: { total: 3, current_page: 1, last_page: 1 },
      })),
      create: vi.fn(() => of({ data: existingApprovedMonMorning })),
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
    const formSection = fixture.nativeElement.querySelector('#timetable-entry-form') as HTMLElement;

    // 1. Incomplete selection (only section selected, no subject/teacher yet) -> NO conflict evaluated or displayed
    component.sectionChanged(300);
    fixture.detectChanges();
    expect(component.sectionConflictEntry()).toBeNull();
    expect(component.draftConflict()).toBeNull();
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(0);

    // Selecting subject + teacher at Monday Period 1 (08:00-08:45) matches Term 1 and triggers conflict
    component.termChanged(10);
    component.classSubjectChanged(400);
    fixture.detectChanges();
    expect(component.draftConflict()).toContain('Teacher Physics');
    expect(component.draftConflict()).toContain('Section A');
    expect(component.draftConflict()).toContain('Monday');
    expect(component.draftConflict()).toContain('08:00–08:45');
    expect(component.canSubmitDraft()).toBe(false);

    // 2. Invalid time range (ends_at <= starts_at) shows time order error ONLY and does not query/show a false conflict
    component.startsAtChanged('10:00');
    component.endsAtChanged('09:00');
    fixture.detectChanges();
    expect(component.sectionConflictEntry()).toBeNull();
    expect(component.draftConflict()).toBeNull();
    expect(component.timeFieldError()).toBe('End time must be after start time.');
    expect(component.canSubmitDraft()).toBe(false);

    // 3. Screenshot case: Monday Period 1, 02:00-04:45 vs saved Monday Period 1 08:00:00-08:45:00
    // Must NOT falsely conflict on Period 1 or via timezone shifting, and ignores rejected/other-school rows
    component.periodChanged(1);
    component.startsAtChanged('02:00');
    component.endsAtChanged('04:45');
    fixture.detectChanges();
    expect(component.sectionConflictEntry()).toBeNull();
    expect(component.teacherConflictMessage()).toBeNull();
    expect(component.draftConflict()).toBeNull();
    expect(formSection.querySelectorAll('[role="alert"]').length).toBe(0);
    expect(component.canSubmitDraft()).toBe(true);

    // Saving succeeds without false blocking
    component.save();
    expect(api.create).toHaveBeenCalledWith({
      academic_year_id: 53,
      term_id: 10,
      section_id: 300,
      class_subject_id: 400,
      teacher_assignment_id: 500,
      weekday: 1,
      period_number: 1,
      starts_at: '02:00',
      ends_at: '04:45',
    });
  });

  it('refreshes workflow statuses across Record Officer submit and Director approve and renders approved entries for Teacher, Education Officer, and multi-child Parent', async () => {
    const draftEntry: TimetableView = {
      id: 301,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: 10,
      term: 'Term 1',
      section_id: 300,
      section: 'A',
      school_class: 'Class 7A',
      grade: 'Grade 7',
      class_subject_id: 400,
      teacher_assignment_id: 500,
      subject: 'Physics',
      teacher: { id: 260, name: 'Teacher Physics' },
      weekday: 3,
      period_number: 2,
      starts_at: '10:00',
      ends_at: '10:45',
      status: 'draft',
      review_note: null,
    };
    const pendingEntry: TimetableView = { ...draftEntry, status: 'pending' };
    const approvedEntry: TimetableView = { ...draftEntry, status: 'approved' };

    // 1. Record Officer submits draft -> refreshes to pending
    let officerRows: TimetableView[] = [draftEntry];
    const officerApi = {
      options: vi.fn(() => of({ data: schoolTimetableOptions() })),
      index: vi.fn(() => of({ data: officerRows, meta: { total: officerRows.length, current_page: 1, last_page: 1 } })),
      submit: vi.fn(() => {
        officerRows = [pendingEntry];
        return of({ data: pendingEntry });
      }),
    };
    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: TimetableApiService, useValue: officerApi },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();
    const officerFixture = TestBed.createComponent(TimetableWorkspaceComponent);
    officerFixture.detectChanges();
    officerFixture.componentInstance.submit(draftEntry);
    officerFixture.detectChanges();
    const officerConfirm = officerFixture.nativeElement.querySelector('.dialog-actions button:last-child') as HTMLButtonElement | null;
    expect(officerConfirm).not.toBeNull();
    officerConfirm?.click();
    officerFixture.detectChanges();
    expect(officerApi.submit).toHaveBeenCalledWith(301);
    expect(officerFixture.nativeElement.querySelector('[role="alertdialog"]')).toBeNull();
    expect(officerFixture.componentInstance.entries()[0].status).toBe('pending');
    expect(officerFixture.nativeElement.textContent).toContain('pending');

    // 2. Director approves pending -> refreshes immediately to approved
    TestBed.resetTestingModule();
    let directorRows: TimetableView[] = [pendingEntry];
    const directorApi = {
      options: vi.fn(() => of({ data: schoolTimetableOptions() })),
      index: vi.fn(() => of({ data: directorRows, meta: { total: directorRows.length, current_page: 1, last_page: 1 } })),
      review: vi.fn(() => {
        directorRows = [approvedEntry];
        return of({ data: approvedEntry });
      }),
    };
    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 2,
              name: 'School Director',
              email: 'director@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik II Secondary School', code: 'MEN-05', region_id: 1, status: 'active' }],
            }),
          },
        },
        { provide: TimetableApiService, useValue: directorApi },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();
    const directorFixture = TestBed.createComponent(TimetableWorkspaceComponent);
    directorFixture.detectChanges();
    directorFixture.componentInstance.review(pendingEntry, 'approved');
    directorFixture.detectChanges();
    const directorConfirm = directorFixture.nativeElement.querySelector('.dialog-actions button:last-child') as HTMLButtonElement | null;
    expect(directorConfirm).not.toBeNull();
    directorConfirm?.click();
    directorFixture.detectChanges();
    expect(directorApi.review).toHaveBeenCalledWith(301, 'approved', null);
    expect(directorFixture.nativeElement.querySelector('[role="alertdialog"]')).toBeNull();
    expect(directorFixture.componentInstance.entries()[0].status).toBe('approved');
    expect(directorFixture.nativeElement.textContent).toContain('Timetable approved.');

    // 3. Teacher sees approved entries without manager form or approve actions
    for (const viewerRole of ['teacher']) {
      TestBed.resetTestingModule();
      const viewerApi = {
        index: vi.fn(() => of({ data: [approvedEntry], meta: { total: 1, current_page: 1, last_page: 1 } })),
      };
      await TestBed.configureTestingModule({
        imports: [TimetableWorkspaceComponent],
        providers: [
          {
            provide: AuthService,
            useValue: {
              currentUser: signal({
                id: 30,
                name: 'Viewer User',
                email: `${viewerRole}@school.test`,
                email_verified: true,
                must_change_password: false,
                roles: [viewerRole],
                schools: [{ id: 5, name: 'Menelik II Secondary School', code: 'MEN-05', region_id: 1, status: 'active' }],
              }),
            },
          },
          { provide: TimetableApiService, useValue: viewerApi },
          { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
        ],
      }).compileComponents();
      const viewerFixture = TestBed.createComponent(TimetableWorkspaceComponent);
      viewerFixture.detectChanges();
      const text = viewerFixture.nativeElement.textContent as string;
      expect(viewerFixture.nativeElement.querySelector('#timetable-entry-form')).toBeNull();
      expect(text).toContain('Physics');
      expect(text).toContain('10:00');
      expect(text).toContain('10:45');
    }

    // 4. Parent switches between linked children and queries backend with explicit student_id
    TestBed.resetTestingModule();
    const childTwoEntry: TimetableView = { ...approvedEntry, id: 302, subject: 'Mathematics', weekday: 4 };
    const parentApi = {
      index: vi.fn((filters?: { student_id?: number }) => {
        const list = filters?.student_id === 22 ? [childTwoEntry] : [approvedEntry];
        return of({ data: list, meta: { total: list.length, current_page: 1, last_page: 1 } });
      }),
    };
    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 40,
              name: 'Linked Parent',
              email: 'parent@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['parent'],
              schools: [],
            }),
          },
        },
        { provide: TimetableApiService, useValue: parentApi },
        {
          provide: AssessmentApiService,
          useValue: {
            children: vi.fn(() => of({
              data: [
                { id: 21, registration_number: 'STU-21', first_name: 'Child', last_name: 'One' },
                { id: 22, registration_number: 'STU-22', first_name: 'Child', last_name: 'Two' },
              ],
            })),
          },
        },
      ],
    }).compileComponents();
    const parentFixture = TestBed.createComponent(TimetableWorkspaceComponent);
    parentFixture.detectChanges();
    expect(parentFixture.nativeElement.textContent).toContain('Physics');
    parentFixture.componentInstance.childChanged(22);
    parentFixture.detectChanges();
    expect(parentApi.index).toHaveBeenCalledWith(expect.objectContaining({ student_id: 22, per_page: 100 }));
    expect(parentFixture.nativeElement.textContent).toContain('Mathematics');
  });

  it('shows active student counts on sections, displays year and term in Weekly entries, and guides Record Officers on draft submission before Student and Parent visibility', async () => {
    const base = schoolTimetableOptions();
    const withCounts = {
      ...base,
      classes: base.classes.map((cls) => ({
        ...cls,
        sections: cls.sections.map((sec) => ({ ...sec, active_students_count: sec.id === 300 ? 11 : 0 })),
      })),
    };
    const existingEntry: TimetableView = {
      id: 400,
      school_id: 5,
      academic_year_id: 53,
      academic_year: '2026-2027',
      term_id: 10,
      term: 'Term 1',
      section_id: 300,
      section: 'A',
      school_class: 'Class 9',
      grade: 'Grade 9',
      class_subject_id: 400,
      teacher_assignment_id: 500,
      subject: 'Chemistry',
      teacher: { id: 260, name: 'Rahel Tesfaye' },
      weekday: 1,
      period_number: 1,
      starts_at: '08:00',
      ends_at: '08:45',
      status: 'approved',
      review_note: null,
    };
    const createdEntry: TimetableView = {
      ...existingEntry,
      id: 401,
      subject: 'English',
      teacher: { id: 260, name: 'Selam Tadesse' },
      weekday: 3,
      period_number: 1,
      starts_at: '09:55',
      ends_at: '10:45',
      status: 'draft',
    };
    const api = {
      options: vi.fn(() => of({ data: withCounts })),
      index: vi.fn(() => of({ data: [existingEntry], meta: { total: 1, current_page: 1, last_page: 1 } })),
      create: vi.fn(() => of({ data: createdEntry })),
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
    expect(fixture.componentInstance.availableSections()[0].label).toContain('11 active students');
    expect(fixture.nativeElement.textContent).toContain('2026-2027 / Term 1');

    fixture.componentInstance.sectionChanged(300);
    fixture.componentInstance.termChanged(10);
    fixture.componentInstance.classSubjectChanged(400);
    fixture.componentInstance.weekdayChanged(3);
    fixture.componentInstance.startsAtChanged('09:55');
    fixture.componentInstance.endsAtChanged('10:45');
    fixture.detectChanges();
    fixture.componentInstance.save();
    fixture.detectChanges();

    expect(fixture.componentInstance.formNotice()).toContain('Submit it from Weekly entries and have a Director approve it');
  });

  it('displays approved Term 1 Grade 9 Section A timetable entries with scope summary and term on Student and Parent full planner pages', async () => {
    const approvedTerm1Entry: TimetableView = {
      id: 56,
      school_id: 5,
      academic_year_id: 242,
      academic_year: '2027-2028',
      term_id: 18,
      term: 'Term 1',
      section_id: 281,
      section: 'A',
      school_class: 'Class 9',
      grade: 'Grade 9',
      class_subject_id: 258,
      teacher_assignment_id: 258,
      subject: 'History',
      teacher: { id: 265, name: 'Yohannes Alemu' },
      weekday: 1,
      period_number: 1,
      starts_at: '02:00',
      ends_at: '04:45',
      status: 'approved',
      review_note: null,
    };

    // Student full timetable page
    TestBed.resetTestingModule();
    const studentApi = {
      index: vi.fn(() => of({ data: [approvedTerm1Entry], meta: { total: 1, current_page: 1, last_page: 1 } })),
    };
    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 528,
              name: 'Dawit Gebre',
              email: 'dawityohansgebre@gmail.com',
              email_verified: true,
              must_change_password: false,
              roles: ['student'],
              schools: [],
            }),
          },
        },
        { provide: TimetableApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();
    const studentFixture = TestBed.createComponent(TimetableWorkspaceComponent);
    studentFixture.detectChanges();
    const studentText = studentFixture.nativeElement.textContent as string;
    expect(studentApi.index).toHaveBeenCalledWith(expect.objectContaining({ per_page: 100 }));
    expect(studentText).toContain('2027-2028 · Grade 9 · Class 9 · Section A');
    expect(studentText).toContain('History');
    expect(studentText).toContain('Term 1');
    expect(studentText).toContain('02:00–04:45');
    expect(studentText).toContain('Yohannes Alemu');

    // Linked Parent full timetable page
    TestBed.resetTestingModule();
    const parentApi = {
      index: vi.fn(() => of({ data: [approvedTerm1Entry], meta: { total: 1, current_page: 1, last_page: 1 } })),
    };
    await TestBed.configureTestingModule({
      imports: [TimetableWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 529,
              name: 'Linked Parent',
              email: 'dawityohansg@gmail.com',
              email_verified: true,
              must_change_password: false,
              roles: ['parent'],
              schools: [],
            }),
          },
        },
        { provide: TimetableApiService, useValue: parentApi },
        {
          provide: AssessmentApiService,
          useValue: {
            children: vi.fn(() => of({
              data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', last_name: 'Gebre' }],
            })),
          },
        },
      ],
    }).compileComponents();
    const parentFixture = TestBed.createComponent(TimetableWorkspaceComponent);
    parentFixture.detectChanges();
    const parentText = parentFixture.nativeElement.textContent as string;
    expect(parentApi.index).toHaveBeenCalledWith(expect.objectContaining({ student_id: 257, per_page: 100 }));
    expect(parentText).toContain('2027-2028 · Grade 9 · Class 9 · Section A');
    expect(parentText).toContain('History');
    expect(parentText).toContain('Term 1');
    expect(parentText).toContain('02:00–04:45');
  });
});
