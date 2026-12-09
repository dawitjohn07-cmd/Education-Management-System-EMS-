import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { RegionalReportingComponent } from './regional-reporting.component';
import { RegionalReportingService } from './regional-reporting.service';

describe('RegionalReportingComponent (Director view)', () => {
  it('loads authorized regional performance and attendance summaries for a Director while hiding Officer-only period creation and catalog management', async () => {
    const api = {
      periods: vi.fn(() => of({
        data: {
          can_manage: false,
          regions: [{ id: 5, name: 'Addis Ababa' }],
          periods: [{ id: 1, region_id: 5, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active', region: { id: 5, name: 'Addis Ababa' } }],
        },
      })),
      summary: vi.fn(() => of({
        data: {
          period: { id: 1, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
          regional_subjects: [{ regional_subject_id: 1, subject_name: 'Mathematics', subject_code: 'REG-MATH', student_count: 21, represented_school_count: 2, average_percent: 81.14 }],
          schools: [{ school_id: 5, school_name: 'Menelik', subjects: [{ regional_subject_id: 1, subject_name: 'Mathematics', subject_code: 'REG-MATH', student_count: 21, average_percent: 81.14 }] }],
          coverage: { interpretation: 'Distinct students with published mapped marks.', mapped_term_school_count: 2, schools_with_published_results: 2, unresolved_transfer_student_count: 0 },
          enrollment: { total: 32, unresolved_transfer_student_count: 0, snapshot_note: 'Snapshot note.', schools: [{ school_id: 5, school_name: 'Menelik', student_count: 32 }] },
          unmapped_terms: [],
          unmapped_subjects: [],
        },
      })),
      attendanceSummary: vi.fn(() => of({
        data: {
          period: { id: 1, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
          scope: 'region',
          aggregation: 'Approved sessions aggregated by school.',
          totals: { approved_session_count: 7, attendance_record_count: 34, records_by_status: { present: 23, absent: 3, late: 4, excused: 4, other: 0 } },
          schools: [{ school_id: 5, school_name: 'Menelik', approved_session_count: 7, attendance_record_count: 34, records_by_status: { present: 23, absent: 3, late: 4, excused: 4, other: 0 } }],
        },
      })),
      mappingOptions: vi.fn(() => of({
        data: {
          school: { id: 5, name: 'Menelik', region_id: 5 },
          academic_years: [{ id: 53, name: '2026-2027', terms: [{ id: 2, name: 'Term 1', sequence: 1, reporting_period_mapping: null }] }],
          regional_periods: [{ id: 1, region_id: 5, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active' }],
        },
      })),
      mappingStatus: vi.fn(() => of({ data: [{ term_id: 2, term: 'Term 1', academic_year: '2026-2027', regional_period: null, status: 'unmapped' }] })),
      subjectMappingOptions: vi.fn(() => of({
        data: {
          school: { id: 5, name: 'Menelik', region_id: 5 },
          subjects: [{ id: 10, name: 'Mathematics', code: 'MATH', regional_subject: null }],
          regional_subjects: [{ id: 1, region_id: 5, name: 'Mathematics', code: 'REG-MATH' }],
        },
      })),
      mapTerm: vi.fn(() => of({})),
    };

    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 532,
              name: 'School Director',
              email: 'director@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik', code: 'MEN-05', region_id: 5, status: 'active' }],
            }),
          },
        },
        { provide: RegionalReportingService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RegionalReportingComponent);
    fixture.detectChanges();
    const text = fixture.nativeElement.textContent as string;

    expect(api.periods).toHaveBeenCalled();
    expect(api.summary).toHaveBeenCalledWith(1, undefined);
    expect(api.attendanceSummary).toHaveBeenCalledWith(1, undefined);
    expect(text).toContain('Regional performance');
    expect(text).toContain('81.14%');
    expect(text).toContain('Regional attendance summary');
    expect(text).toContain('Map this school');
    expect(text).not.toContain('Create period');
    expect(text).not.toContain('Shared subjects');

    // Mapping a term refreshes both school mapping options and active regional summary
    fixture.componentInstance.mapTerm(2, 1);
    expect(api.mapTerm).toHaveBeenCalledWith(5, 2, 1);
    expect(api.summary).toHaveBeenCalledTimes(2);
  });

  it('surfaces backend authorization errors cleanly', async () => {
    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 532,
              name: 'School Director',
              email: 'director@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik', code: 'MEN-05', region_id: 5, status: 'active' }],
            }),
          },
        },
        {
          provide: RegionalReportingService,
          useValue: {
            periods: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 403, error: { message: 'Forbidden for inactive school.' } }))),
            mappingOptions: vi.fn(() => of({ data: { school: { id: 5, name: 'Menelik', region_id: 5 }, academic_years: [], regional_periods: [] } })),
            mappingStatus: vi.fn(() => of({ data: [] })),
            subjectMappingOptions: vi.fn(() => of({ data: { school: { id: 5, name: 'Menelik', region_id: 5 }, subjects: [], regional_subjects: [] } })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RegionalReportingComponent);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Forbidden for inactive school.');
  });

  it('supports Global/Regional/School access-level filtering, analytics bars, and filtered exports for Education Officers', async () => {
    const api = {
      periods: vi.fn(() => of({
        data: {
          access_level: 'global' as const,
          can_manage: true,
          regions: [
            { id: 5, name: 'Addis Ababa' },
            { id: 6, name: 'Oromia' },
          ],
          schools: [
            { id: 5, name: 'Menelik', region_id: 5 },
            { id: 6, name: 'Entoto', region_id: 5 },
            { id: 7, name: 'Adama', region_id: 6 },
          ],
          periods: [
            { id: 1, region_id: 5, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active', region: { id: 5, name: 'Addis Ababa' } },
            { id: 2, region_id: 6, label: 'Oromia Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active', region: { id: 6, name: 'Oromia' } },
          ],
        },
      })),
      catalog: vi.fn(() => of({ data: { subjects: [], can_manage: true } })),
      summary: vi.fn((periodId: number, schoolId?: number | null) => of({
        data: {
          period: { id: periodId, label: periodId === 2 ? 'Oromia Term 1' : '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
          regional_subjects: [{ regional_subject_id: 1, subject_name: 'Physics', subject_code: 'PHY', student_count: schoolId ? 10 : 25, represented_school_count: schoolId ? 1 : 2, average_percent: schoolId === 5 ? 90 : 80 }],
          schools: [{ school_id: schoolId ?? 5, school_name: schoolId === 5 ? 'Menelik' : 'Entoto', subjects: [{ regional_subject_id: 1, subject_name: 'Physics', subject_code: 'PHY', student_count: 10, average_percent: 90 }] }],
          coverage: { interpretation: 'Distinct students with published marks.', mapped_term_school_count: 2, schools_with_published_results: 2, unresolved_transfer_student_count: 0 },
          enrollment: { total: schoolId ? 15 : 40, unresolved_transfer_student_count: 0, snapshot_note: 'Snapshot note.', schools: [{ school_id: schoolId ?? 5, school_name: 'Menelik', student_count: schoolId ? 15 : 40 }] },
          unmapped_terms: [],
          unmapped_subjects: [],
        },
      })),
      attendanceSummary: vi.fn(() => of({
        data: {
          period: { id: 1, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31' },
          scope: 'region' as const,
          aggregation: 'Approved sessions aggregated.',
          totals: { approved_session_count: 8, attendance_record_count: 100, records_by_status: { present: 80, absent: 10, late: 5, excused: 5, other: 0 } },
          schools: [{ school_id: 5, school_name: 'Menelik', approved_session_count: 8, attendance_record_count: 100, records_by_status: { present: 80, absent: 10, late: 5, excused: 5, other: 0 } }],
        },
      })),
      export: vi.fn(() => of(new Blob(['Scope,School\n'], { type: 'text/csv' }))),
    };

    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:test');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);

    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 700,
              name: 'Global Officer',
              email: 'global.eo@ems.test',
              email_verified: true,
              must_change_password: false,
              roles: ['education_officer'],
              schools: [],
              education_officer_scope: { access_level: 'global', region_id: null, region_name: null, school_id: null, school_name: null },
            }),
          },
        },
        { provide: RegionalReportingService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RegionalReportingComponent);
    fixture.detectChanges();

    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('Global Education Officer (all regions)');
    expect(text).toContain('Enrollment statistics');
    expect(text).toContain('Academic analytics');
    expect(text).toContain('Attendance analytics');
    expect(text).toContain('80%');

    // Filter by school inside region
    fixture.componentInstance.schoolFilterChanged(5);
    fixture.detectChanges();
    expect(api.summary).toHaveBeenCalledWith(1, 5);
    expect(api.attendanceSummary).toHaveBeenCalledWith(1, 5);
    expect(fixture.nativeElement.textContent).toContain('90%');

    // Export respects active school filter
    fixture.componentInstance.download();
    expect(api.export).toHaveBeenCalledWith(1, 5);

    // Filter by Region switches period list cleanly
    fixture.componentInstance.regionFilterChanged(6);
    fixture.detectChanges();
    expect(fixture.componentInstance.selectedPeriodId).toBe(2);
    expect(api.summary).toHaveBeenCalledWith(2, undefined);

    // School-level officer locks School filter
    TestBed.resetTestingModule();
    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 701,
              name: 'School Officer',
              email: 'school.eo@ems.test',
              email_verified: true,
              must_change_password: false,
              roles: ['education_officer'],
              schools: [],
              education_officer_scope: { access_level: 'school', region_id: 5, region_name: 'Addis Ababa', school_id: 5, school_name: 'Menelik' },
            }),
          },
        },
        {
          provide: RegionalReportingService,
          useValue: {
            ...api,
            periods: vi.fn(() => of({
              data: {
                access_level: 'school' as const,
                can_manage: false,
                regions: [{ id: 5, name: 'Addis Ababa' }],
                schools: [{ id: 5, name: 'Menelik', region_id: 5 }],
                periods: [{ id: 1, region_id: 5, label: '2026-2027 Term 1', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active', region: { id: 5, name: 'Addis Ababa' } }],
              },
            })),
          },
        },
      ],
    }).compileComponents();

    const schoolFixture = TestBed.createComponent(RegionalReportingComponent);
    schoolFixture.detectChanges();
    await schoolFixture.whenStable();
    schoolFixture.detectChanges();
    const schoolSelect = schoolFixture.nativeElement.querySelector('select[name="filterSchool"]') as HTMLSelectElement | null;
    expect(schoolFixture.nativeElement.textContent).toContain('School Education Officer · Menelik');
    expect(schoolFixture.componentInstance.accessLevel()).toBe('school');
    expect(schoolSelect?.disabled).toBe(true);
  });

  it('renders enrollment/academic/attendance charts, multi-period trends, scoped filters, report preview/export, and clears stale data on error', async () => {
    let failNextSummary = false;
    const api = {
      periods: vi.fn(() => of({
        data: {
          access_level: 'regional' as const,
          can_manage: true,
          regions: [{ id: 5, name: 'Addis Ababa' }],
          schools: [{ id: 5, name: 'Menelik', region_id: 5 }, { id: 6, name: 'Entoto', region_id: 5 }],
          periods: [
            { id: 2, region_id: 5, label: 'Spring 2027', starts_on: '2027-01-01', ends_on: '2027-04-30', status: 'active', region: { id: 5, name: 'Addis Ababa' } },
            { id: 1, region_id: 5, label: 'Fall 2026', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active', region: { id: 5, name: 'Addis Ababa' } },
          ],
        },
      })),
      catalog: vi.fn(() => of({ data: { subjects: [], can_manage: true } })),
      trends: vi.fn(() => of({
        data: {
          periods: [
            { period: { id: 1, region_id: 5, label: 'Fall 2026', starts_on: '2026-09-01', ends_on: '2026-12-31', status: 'active' as const }, enrollment_total: 40, unresolved_transfer_student_count: 0, academic_average_percent: 78, represented_student_count: 35, mapped_term_school_count: 2, schools_with_published_results: 2, approved_session_count: 10, attendance_record_count: 100, present_share_percent: 88, section_coverage_percent: 80, records_by_status: { present: 88, absent: 6, late: 4, excused: 2, other: 0 } },
            { period: { id: 2, region_id: 5, label: 'Spring 2027', starts_on: '2027-01-01', ends_on: '2027-04-30', status: 'active' as const }, enrollment_total: 46, unresolved_transfer_student_count: 0, academic_average_percent: 84, represented_student_count: 38, mapped_term_school_count: 2, schools_with_published_results: 2, approved_session_count: 12, attendance_record_count: 120, present_share_percent: 91, section_coverage_percent: 90, records_by_status: { present: 109, absent: 5, late: 3, excused: 3, other: 0 } },
          ],
        },
      })),
      summary: vi.fn(() => {
        if (failNextSummary) {
          return throwError(() => new HttpErrorResponse({ status: 500, error: { message: 'Temporary analytics outage.' } }));
        }
        return of({
          data: {
            period: { id: 1, label: 'Fall 2026', starts_on: '2026-09-01', ends_on: '2026-12-31' },
            scope_label: 'Regional Education Officer · Addis Ababa',
            filter_options: {
              academic_years: [{ id: 53, school_id: 5, school_name: 'Menelik', name: '2026-2027', is_current: true }],
              terms: [{ id: 10, name: 'Term 1', academic_year_id: 53, school_id: 5, school_name: 'Menelik' }],
              grades: [{ name: 'Grade 9', sequence: 9 }, { name: 'Grade 10', sequence: 10 }],
              subjects: [{ id: 1, name: 'Physics', code: 'PHY' }],
            },
            regional_subjects: [{ regional_subject_id: 1, subject_name: 'Physics', subject_code: 'PHY', student_count: 35, represented_school_count: 2, average_percent: 78 }],
            schools: [{ school_id: 5, school_name: 'Menelik', subjects: [{ regional_subject_id: 1, subject_name: 'Physics', subject_code: 'PHY', student_count: 20, average_percent: 81 }] }],
            school_comparison: [{ school_id: 5, school_name: 'Menelik', represented_students: 20, subject_count: 1, average_percent: 81, has_mapped_term: true }],
            coverage: { interpretation: 'Distinct students with published marks.', mapped_term_school_count: 2, schools_with_published_results: 2, unresolved_transfer_student_count: 0 },
            enrollment: {
              total: 40,
              unresolved_transfer_student_count: 0,
              snapshot_note: 'Snapshot note.',
              schools: [{ school_id: 5, school_name: 'Menelik', student_count: 25 }, { school_id: 6, school_name: 'Entoto', student_count: 15 }],
              by_grade: [{ grade_name: 'Grade 9', sequence: 9, student_count: 22 }, { grade_name: 'Grade 10', sequence: 10, student_count: 18 }],
              school_grades: [{ school_id: 5, school_name: 'Menelik', grade_name: 'Grade 9', sequence: 9, student_count: 22 }],
            },
            unmapped_terms: [],
            unmapped_subjects: [],
          },
        });
      }),
      attendanceSummary: vi.fn(() => of({
        data: {
          period: { id: 1, label: 'Fall 2026', starts_on: '2026-09-01', ends_on: '2026-12-31' },
          scope: 'region' as const,
          aggregation: 'Approved sessions only.',
          coverage: { total_schools_in_scope: 2, schools_with_approved_sessions: 2, eligible_section_count: 5, sections_with_approved_sessions: 4, section_coverage_percent: 80, non_approved_sessions: { draft: 1, submitted: 2, rejected: 0, total: 3 }, coverage_note: 'Unapproved excluded.' },
          totals: { approved_session_count: 10, attendance_record_count: 100, present_share_percent: 88, records_by_status: { present: 88, absent: 6, late: 4, excused: 2, other: 0 } },
          schools: [{ school_id: 5, school_name: 'Menelik', approved_session_count: 6, attendance_record_count: 60, eligible_section_count: 3, sections_with_approved_sessions: 2, present_share_percent: 90, records_by_status: { present: 54, absent: 3, late: 2, excused: 1, other: 0 } }],
          by_grade: [{ grade_name: 'Grade 9', sequence: 9, approved_session_count: 10, attendance_record_count: 100, eligible_section_count: 5, sections_with_approved_sessions: 4, present_share_percent: 88, records_by_status: { present: 88, absent: 6, late: 4, excused: 2, other: 0 } }],
          trend_by_date: [{ date: '2026-10-01', approved_session_count: 5, attendance_record_count: 50, present: 44, absent: 3, late: 2, excused: 1, other: 0, present_share_percent: 88 }],
        },
      })),
      export: vi.fn(() => of(new Blob(['Report type,ATTENDANCE\n'], { type: 'text/csv' }))),
    };

    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:test-2');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);

    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 702,
              name: 'Regional Officer',
              email: 'reg.eo@ems.test',
              email_verified: true,
              must_change_password: false,
              roles: ['education_officer'],
              schools: [],
              education_officer_scope: { access_level: 'regional', region_id: 5, region_name: 'Addis Ababa', school_id: null, school_name: null },
            }),
          },
        },
        { provide: RegionalReportingService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RegionalReportingComponent);
    fixture.detectChanges();
    const text = fixture.nativeElement.textContent as string;

    expect(text).toContain('Enrollment by school');
    expect(text).toContain('Enrollment by grade');
    expect(text).toContain('Enrollment trend across reporting periods');
    expect(text).toContain('School performance comparison');
    expect(text).toContain('Academic performance trend across reporting periods');
    expect(text).toContain('4 / 5');
    expect(text).toContain('2 submitted');
    expect(text).toContain('Approved attendance trend over dates');
    expect(text).toContain('Reports & exports');

    // Applying grade + subject filters propagates to summary, attendanceSummary, trends, and typed CSV export
    fixture.componentInstance.gradeFilterChanged('Grade 9');
    fixture.componentInstance.subjectFilterChanged(1);
    fixture.detectChanges();
    expect(api.summary).toHaveBeenLastCalledWith(1, expect.objectContaining({ grade: 'Grade 9', regional_subject_id: 1 }));
    expect(api.attendanceSummary).toHaveBeenLastCalledWith(1, expect.objectContaining({ grade: 'Grade 9' }));
    expect(api.trends).toHaveBeenLastCalledWith(expect.objectContaining({ region_id: 5, grade: 'Grade 9', regional_subject_id: 1 }));

    fixture.componentInstance.setSection('reports');
    fixture.componentInstance.selectedExportType.set('attendance');
    fixture.detectChanges();
    fixture.componentInstance.downloadSelectedReport();
    expect(api.export).toHaveBeenLastCalledWith(1, expect.objectContaining({ grade: 'Grade 9', regional_subject_id: 1, report_type: 'attendance' }));

    // API error clears stale report data so previous numbers do not linger as current
    failNextSummary = true;
    fixture.componentInstance.gradeFilterChanged('Grade 10');
    fixture.detectChanges();
    expect(fixture.componentInstance.report()).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Temporary analytics outage.');
  });

  it('shows no-access notice when mounted by a role without regional reporting permission', async () => {
    const periodsSpy = vi.fn();
    await TestBed.configureTestingModule({
      imports: [RegionalReportingComponent],
      providers: [
        provideRouter([]),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 530,
              name: 'Teacher',
              email: 'teacher@ems.test',
              email_verified: true,
              must_change_password: false,
              roles: ['teacher'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: RegionalReportingService, useValue: { periods: periodsSpy } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RegionalReportingComponent);
    fixture.detectChanges();
    expect(periodsSpy).not.toHaveBeenCalled();
    expect(fixture.nativeElement.textContent).toContain('Access restricted');
  });
});
