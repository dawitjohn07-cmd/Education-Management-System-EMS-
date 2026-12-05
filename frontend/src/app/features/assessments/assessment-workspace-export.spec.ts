import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { AssessmentApiService } from './assessment-api.service';
import { AssessmentWorkspaceComponent } from './assessment-workspace.component';

function recordOfficerAuth(schools: Array<{ id: number; name: string }> = [{ id: 2, name: 'Menelik' }]) {
  return {
    currentUser: signal({
      id: 1,
      name: 'Record Officer',
      email: 'officer@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['record_officer'],
      schools,
    }),
  };
}

function schoolAcademicOptions(): AcademicOptions {
  return {
    school: { id: 2, name: 'Menelik' },
    academic_years: [
      { id: 4, name: '2025/2026', is_current: true, status: 'active', terms: [{ id: 40, name: 'Term 1', sequence: 1 }] },
      { id: 5, name: '2024/2025', is_current: false, status: 'closed', terms: [] },
    ],
    grade_levels: [
      { id: 10, name: 'Grade 4', sequence: 4 },
      { id: 11, name: 'Grade 5', sequence: 5 },
    ],
    subjects: [],
    class_subjects: [],
    teachers: [],
    classes: [
      {
        id: 20,
        name: 'Class 4',
        grade_level_id: 10,
        academic_year_id: 4,
        grade_level: { id: 10, name: 'Grade 4', sequence: 4 },
        academic_year: { id: 4, name: '2025/2026' },
        sections: [
          { id: 101, name: 'A', capacity: 30 },
          { id: 102, name: 'B', capacity: 30 },
        ],
      },
      {
        id: 21,
        name: 'Class 5',
        grade_level_id: 11,
        academic_year_id: 4,
        grade_level: { id: 11, name: 'Grade 5', sequence: 5 },
        academic_year: { id: 4, name: '2025/2026' },
        sections: [{ id: 103, name: 'A', capacity: 30 }],
      },
      {
        id: 22,
        name: 'Old Class 4',
        grade_level_id: 10,
        academic_year_id: 5,
        grade_level: { id: 10, name: 'Grade 4', sequence: 4 },
        academic_year: { id: 5, name: '2024/2025' },
        sections: [{ id: 104, name: 'Legacy A', capacity: 30 }],
      },
    ],
  };
}

describe('Record Officer class result export filters', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('keeps assigned school read-only, renders balanced Grade level and Section filters with All options, and filters sections by grade', async () => {
    const options = schoolAcademicOptions();
    const studentApi = { academicOptions: vi.fn(() => of({ data: options })) };
    const assessmentApi = { exportClassResults: vi.fn(() => of(new Blob(['csv']))) };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(studentApi.academicOptions).toHaveBeenCalledWith(2);
    expect(fixture.nativeElement.textContent).toContain('Assigned school: Menelik');
    expect(fixture.nativeElement.querySelector('select[name="reportSchool"]')).toBeNull();
    expect(fixture.nativeElement.querySelector('.report-filters-row select[name="reportYear"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.report-filters-row select[name="reportGradeLevel"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.report-filters-row select[name="reportSection"]')).not.toBeNull();

    // Select Academic Year 2025/2026
    component.report.academic_year_id = 4;
    component.reportYearChanged();
    fixture.detectChanges();

    expect(component.reportGradeLevels().map((g) => g.name)).toEqual(['Grade 4', 'Grade 5']);
    // When Grade level is All (null), show all eligible sections in the chosen academic year
    expect(component.reportSections().map((s) => s.id)).toEqual([101, 102, 103]);

    // Select Grade 4 -> only Grade 4 sections shown
    component.report.grade_level_id = 10;
    component.reportGradeChanged();
    fixture.detectChanges();
    expect(component.reportSections().map((s) => s.id)).toEqual([101, 102]);

    // Pick Section 102, then switch to Grade 5 -> incompatible section resets to null (All sections)
    component.report.section_id = 102;
    component.report.grade_level_id = 11;
    component.reportGradeChanged();
    fixture.detectChanges();
    expect(component.reportSections().map((s) => s.id)).toEqual([103]);
    expect(component.report.section_id).toBeNull();
  });

  it('exports all, grade-only, section-only, and combined filters without sending a client-supplied school_id', async () => {
    const options = schoolAcademicOptions();
    const studentApi = { academicOptions: vi.fn(() => of({ data: options })) };
    const assessmentApi = { exportClassResults: vi.fn(() => of(new Blob(['Registration number\n']))) };
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:mock');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    component.report.academic_year_id = 4;
    component.reportYearChanged();

    // 1. All-filter export
    component.exportReport();
    expect(assessmentApi.exportClassResults).toHaveBeenLastCalledWith({
      schoolId: undefined,
      academicYearId: 4,
      termId: null,
      gradeLevelId: null,
      sectionId: null,
    });

    // 2. Grade-only export
    component.report.grade_level_id = 10;
    component.reportGradeChanged();
    component.exportReport();
    expect(assessmentApi.exportClassResults).toHaveBeenLastCalledWith({
      schoolId: undefined,
      academicYearId: 4,
      termId: null,
      gradeLevelId: 10,
      sectionId: null,
    });

    // 3. Section-only export
    component.report.grade_level_id = null;
    component.reportGradeChanged();
    component.report.section_id = 103;
    component.exportReport();
    expect(assessmentApi.exportClassResults).toHaveBeenLastCalledWith({
      schoolId: undefined,
      academicYearId: 4,
      termId: null,
      gradeLevelId: null,
      sectionId: 103,
    });

    // 4. Combined grade + section export
    component.report.grade_level_id = 10;
    component.reportGradeChanged();
    component.report.section_id = 102;
    component.exportReport();
    expect(assessmentApi.exportClassResults).toHaveBeenLastCalledWith({
      schoolId: undefined,
      academicYearId: 4,
      termId: null,
      gradeLevelId: 10,
      sectionId: 102,
    });
  });

  it('handles loading, empty, and retryable error states clearly', async () => {
    const pendingOptions = new Subject<{ data: AcademicOptions }>();
    const studentApi = {
      academicOptions: vi
        .fn()
        .mockReturnValueOnce(pendingOptions)
        .mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 500, error: { message: 'School options unavailable.' } })))
        .mockReturnValueOnce(
          of({
            data: {
              ...schoolAcademicOptions(),
              classes: [],
            },
          }),
        ),
    };
    const assessmentApi = {
      exportClassResults: vi.fn(() =>
        throwError(
          () =>
            new HttpErrorResponse({
              status: 422,
              error: new Blob([JSON.stringify({ message: 'The selected section does not belong to the selected grade level.' })], {
                type: 'application/json',
              }),
            }),
        ),
      ),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();

    // Loading state
    expect(fixture.nativeElement.textContent).toContain('Loading your school report options');

    // Error state on options load + retry
    pendingOptions.error(new HttpErrorResponse({ status: 500, error: { message: 'Unable to load options.' } }));
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Unable to load options.');
    expect(fixture.nativeElement.textContent).toContain('Retry loading report options');

    // Retry fails with custom error
    fixture.componentInstance.reloadReportOptions();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('School options unavailable.');

    // Retry succeeds with empty sections for selected year
    fixture.componentInstance.reloadReportOptions();
    fixture.detectChanges();
    fixture.componentInstance.report.academic_year_id = 4;
    fixture.componentInstance.reportYearChanged();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No sections are configured for the selected academic year.');

    // Export error decoded from Blob response
    fixture.componentInstance.exportReport();
    await new Promise((resolve) => setTimeout(resolve, 60));
    fixture.detectChanges();
    expect(fixture.componentInstance.error()).toContain('The selected section does not belong to the selected grade level.');
    expect(fixture.nativeElement.querySelector('#class-result-export')?.textContent).toContain('The selected section does not belong to the selected grade level.');
  });

  it('auto-selects the current academic year, downloads populated CSV with row count, and reports empty CSV clearly inline', async () => {
    const options = schoolAcademicOptions();
    const studentApi = { academicOptions: vi.fn(() => of({ data: options })) };
    const assessmentApi = {
      exportClassResults: vi.fn()
        .mockReturnValueOnce(of(new Blob(['Registration number,Student,Subject,Marks,Maximum,Percentage,Grade\nUGR/4343/19,Dawit Gebre,Physics,86.00,100.00,86,A\n'])))
        .mockReturnValueOnce(of(new Blob(['Registration number,Student,Subject,Marks,Maximum,Percentage,Grade\n']))),
    };
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:mock');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const clickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const exportSection = fixture.nativeElement.querySelector('#class-result-export') as HTMLElement;

    // Auto-selects active current year (id 4)
    expect(fixture.componentInstance.report.academic_year_id).toBe(4);

    // Populated export triggers download and shows row count inline
    fixture.componentInstance.exportReport();
    await new Promise((resolve) => setTimeout(resolve, 60));
    fixture.detectChanges();
    expect(clickSpy).toHaveBeenCalledTimes(1);
    expect(exportSection.textContent).toContain('Class results CSV downloaded (1 row).');

    // Header-only empty CSV shows clear empty notice inline and skips blank download
    fixture.componentInstance.exportReport();
    await new Promise((resolve) => setTimeout(resolve, 60));
    fixture.detectChanges();
    expect(clickSpy).toHaveBeenCalledTimes(1);
    expect(exportSection.textContent).toContain('No published assessment results matched the selected filters.');
  });
});
