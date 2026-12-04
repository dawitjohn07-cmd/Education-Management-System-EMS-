import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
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
});
