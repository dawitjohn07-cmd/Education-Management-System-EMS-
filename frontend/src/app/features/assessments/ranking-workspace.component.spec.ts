import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, throwError } from 'rxjs';
import { vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { StudentApiService } from '../students/student-api.service';
import { RankingApiService } from './ranking-api.service';
import { RankingWorkspaceComponent } from './ranking-workspace.component';

describe('RankingWorkspaceComponent (Director provisional rankings)', () => {
  const academicOptionsPayload = {
    data: {
      school: { id: 5, name: 'Menelik' },
      academic_years: [
        { id: 53, name: '2026-2027', is_current: true, status: 'active', terms: [{ id: 2, name: 'Term 1', sequence: 1 }] },
      ],
      grade_levels: [{ id: 59, name: 'Grade 9', sequence: 9 }],
      subjects: [],
      class_subjects: [],
      teachers: [],
      classes: [
        {
          id: 59,
          name: 'Class 9',
          grade_level_id: 59,
          academic_year_id: 53,
          grade_level: { id: 59, name: 'Grade 9', sequence: 9 },
          academic_year: { id: 53, name: '2026-2027' },
          sections: [{ id: 79, name: 'A', capacity: 40 }],
        },
      ],
    },
  };

  it('displays provisional published-only ranking preview without official rank columns and lists excluded incomplete students', async () => {
    const rankingApi = {
      list: vi.fn(() => of({
        scope: 'section' as const,
        school_id: 5,
        academic_year_id: 53,
        term_id: 2,
        policy: {
          status: 'provisional' as const,
          published_only: 'true',
          completeness_policy: 'students missing marks for any submitted, approved, or published assessment in their section are excluded',
          score_policy: 'provisional total marks divided by total maximum marks; weighting and cohort rules are not institutionally approved',
          cohort_policy: 'section_cohort within the selected school, academic year, and optional term',
        },
        ranked_students: [
          {
            student_id: 278,
            student_enrollment_id: 282,
            registration_number: 'DEMO-ST-021',
            student_name: 'Helen Bekele',
            grade_level_name: 'Grade 9',
            school_class_name: 'Class 9',
            section_name: 'A',
            marks_obtained: '188.00',
            maximum_marks: '200.00',
            percentage: 94,
            subject_count: 2,
            assessment_count: 2,
          },
        ],
        unranked_students: [
          {
            student_id: 288,
            student_enrollment_id: 295,
            registration_number: 'Ugr/4040/15',
            student_name: 'SABA Gebre',
            grade_level_name: 'Grade 9',
            school_class_name: 'Class 9',
            section_name: 'A',
            reason: 'not ranked: published results are incomplete for the selected assessment set',
          },
        ],
      })),
    };

    await TestBed.configureTestingModule({
      imports: [RankingWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 532,
              name: 'Director User',
              email: 'director@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik', code: 'MEN-05', region_id: 5, status: 'active' }],
            }),
          },
        },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of(academicOptionsPayload)) } },
        { provide: RankingApiService, useValue: rankingApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RankingWorkspaceComponent);
    fixture.detectChanges();

    fixture.componentInstance.sectionId = 79;
    fixture.componentInstance.termId = 2;
    fixture.componentInstance.load();
    fixture.detectChanges();

    const text = fixture.nativeElement.textContent as string;
    expect(rankingApi.list).toHaveBeenCalledWith({
      school_id: 5,
      academic_year_id: 53,
      scope: 'section',
      term_id: 2,
      section_id: 79,
      school_class_id: undefined,
      grade_level_id: undefined,
    });
    expect(text).toContain('unofficial preview, not an approved ranking');
    expect(text).toContain('Helen Bekele');
    expect(text).toContain('94.00%');
    expect(text).toContain('Excluded from score preview');
    expect(text).toContain('SABA Gebre');
    expect(text).toContain('published results are incomplete for the selected assessment set');
  });

  it('clears stale provisional results if an authorization or server error occurs', async () => {
    const rankingApi = {
      list: vi.fn()
        .mockReturnValueOnce(of({
          scope: 'school' as const,
          school_id: 5,
          academic_year_id: 53,
          term_id: null,
          policy: { status: 'provisional' as const, published_only: 'true', completeness_policy: '', score_policy: '', cohort_policy: '' },
          ranked_students: [],
          unranked_students: [],
        }))
        .mockReturnValueOnce(throwError(() => ({ error: { message: 'This action is unauthorized.' } }))),
    };

    await TestBed.configureTestingModule({
      imports: [RankingWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 532,
              name: 'Director User',
              email: 'director@school.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 5, name: 'Menelik', code: 'MEN-05', region_id: 5, status: 'active' }],
            }),
          },
        },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of(academicOptionsPayload)) } },
        { provide: RankingApiService, useValue: rankingApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(RankingWorkspaceComponent);
    fixture.detectChanges();

    fixture.componentInstance.scope = 'school';
    fixture.componentInstance.load();
    fixture.detectChanges();
    expect(fixture.componentInstance.result()).not.toBeNull();

    fixture.componentInstance.load();
    fixture.detectChanges();
    expect(fixture.componentInstance.result()).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('This action is unauthorized.');
  });
});
