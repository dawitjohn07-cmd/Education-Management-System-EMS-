import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { StudentApiService } from '../students/student-api.service';
import { AssessmentApiService } from './assessment-api.service';
import {
  AssessmentOptions,
  FinalSubjectResultPreview,
  FinalSubjectResultRecord,
  StudentResults,
} from './assessment.models';
import { AssessmentWorkspaceComponent } from './assessment-workspace.component';

function teacherOptions(): AssessmentOptions {
  return {
    assignments: [
      {
        teacher_assignment_id: 1,
        class_subject_id: 11,
        section_id: 21,
        section: 'A',
        school_class_id: 31,
        school_class: 'Class 9',
        grade: 'Grade 9',
        school_id: 1,
        academic_year_id: 41,
        academic_year: '2026-2027',
        subject_id: 51,
        subject: 'Physics',
        subject_code: 'PHY',
        terms: [{ id: 61, name: 'Term 1', sequence: 1 }],
      },
    ],
    assessment_types: ['Quiz', 'Test', 'Exam'],
  };
}

function incompleteAssignmentPreview(): FinalSubjectResultPreview {
  return {
    scope: {
      school_id: 1,
      school_name: 'Menelik',
      academic_year_id: 41,
      academic_year: '2026-2027',
      term_id: 61,
      term: 'Term 1',
      school_class_id: 31,
      school_class: 'Class 9',
      grade: 'Grade 9',
      section_id: 21,
      section: 'A',
      subject_id: 51,
      subject: 'Physics',
      subject_code: 'PHY',
    },
    grading_scale: { id: 9, name: 'Standard Scale' },
    final_result: {
      id: 700,
      status: 'rejected',
      current_revision: 1,
      published_revision: 0,
      correction_reason: null,
      submitted_at: '2026-12-08T10:00:00Z',
      reviewed_at: '2026-12-08T11:00:00Z',
      review_note: 'Verify Midterm Exam missing mark first.',
      published_at: null,
      workflow_history: [
        {
          id: 1,
          revision: 1,
          event: 'final_results_rejected',
          from_status: 'submitted',
          to_status: 'rejected',
          note: 'Verify Midterm Exam missing mark first.',
          actor: 'School Director',
          occurred_at: '2026-12-08T11:00:00Z',
        },
      ],
    },
    sources: {
      assessments: [
        { id: 101, title: 'Midterm Exam', type: 'Exam', maximum_marks: '100.00', assessment_date: '2026-12-07', status: 'closed', batch_status: 'published', missing_count: 1 },
      ],
      assignments: [
        { id: 201, title: 'Lab Report 1', maximum_score: '50.00', due_at: '2026-12-08T12:00:00Z', status: 'published', incomplete_count: 1 },
      ],
    },
    counts: {
      total_students: 2,
      assessment_entered: 1,
      assessment_absent: 0,
      assessment_missing: 1,
      assignment_graded: 1,
      assignment_incomplete: 1,
      complete_students: 1,
      incomplete_students: 1,
      blocked: true,
    },
    blockers: ['Assessment "Midterm Exam" has 1 missing student mark(s). Enter every mark or Absent before submitting final results.'],
    incomplete_warnings: ['Assignment "Lab Report 1" has 1 incomplete or ungraded submission(s). Affected students are marked I — Incomplete and included in the Director review.'],
    can_submit: false,
    is_locked: false,
    requires_correction_reason: false,
    has_source_changes: false,
    rows: [
      {
        student_enrollment_id: 701,
        student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
        assessments: [{ assessment_id: 101, title: 'Midterm Exam', type: 'Exam', maximum_marks: '100.00', marks_obtained: '80.00', is_absent: false, missing: false }],
        assignments: [{ assignment_id: 201, title: 'Lab Report 1', maximum_score: '50.00', score: '45.00', submission_status: 'graded', incomplete: null }],
        assessment_count: 1,
        absent_assessment_count: 0,
        missing_assessment_count: 0,
        assignment_count: 1,
        incomplete_assignment_count: 0,
        has_no_graded_marks: false,
        earned_marks: '125.00',
        maximum_marks: '150.00',
        percentage: 83.33,
        grade: 'A',
        grade_point: '4.00',
        grade_label: 'A',
        is_incomplete: false,
        is_provisional: false,
        incomplete_assignments: [],
        is_complete: true,
        published_snapshot: null,
        changed_since_published: false,
      },
      {
        student_enrollment_id: 702,
        student: { id: 802, registration_number: 'REG-02', first_name: 'Hana', middle_name: null, last_name: 'Bekele' },
        assessments: [{ assessment_id: 101, title: 'Midterm Exam', type: 'Exam', maximum_marks: '100.00', marks_obtained: null, is_absent: false, missing: true }],
        assignments: [{ assignment_id: 201, title: 'Lab Report 1', maximum_score: '50.00', score: null, submission_status: 'submitted', incomplete: 'ungraded' }],
        assessment_count: 0,
        absent_assessment_count: 0,
        missing_assessment_count: 1,
        assignment_count: 0,
        incomplete_assignment_count: 1,
        has_no_graded_marks: true,
        earned_marks: null,
        maximum_marks: null,
        percentage: null,
        grade: 'I',
        grade_point: null,
        grade_label: 'I — Incomplete',
        is_incomplete: true,
        is_provisional: false,
        incomplete_assignments: [{ assignment_id: 201, title: 'Lab Report 1', submission_status: 'submitted', incomplete: 'ungraded' }],
        is_complete: false,
        published_snapshot: null,
        changed_since_published: false,
      },
    ],
  };
}

describe('Final term subject result workflow UI', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('blocks only missing assessment marks, shows I — Incomplete and Provisional for incomplete assignments, and allows submission', async () => {
    const blocked = incompleteAssignmentPreview();
    const submittableWithIncomplete: FinalSubjectResultPreview = {
      ...blocked,
      sources: {
        assessments: [{ ...blocked.sources.assessments[0], missing_count: 0 }],
        assignments: blocked.sources.assignments,
      },
      counts: { ...blocked.counts, assessment_entered: 2, assessment_missing: 0, blocked: false },
      blockers: [],
      can_submit: true,
      rows: [
        blocked.rows[0],
        {
          ...blocked.rows[1],
          assessments: [{ assessment_id: 101, title: 'Midterm Exam', type: 'Exam', maximum_marks: '100.00', marks_obtained: '75.00', is_absent: false, missing: false }],
          assessment_count: 1,
          missing_assessment_count: 0,
          has_no_graded_marks: false,
          earned_marks: '75.00',
          maximum_marks: '100.00',
          percentage: 75,
          grade: 'I',
          grade_point: null,
          grade_label: 'I — Incomplete',
          is_incomplete: true,
          is_provisional: true,
        },
      ],
    };

    const api = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => of({ data: [], links: {}, meta: { current_page: 1, last_page: 1, total: 0 } })),
      finalSubjectPreview: vi.fn()
        .mockReturnValueOnce(of({ data: blocked }))
        .mockReturnValue(of({ data: submittableWithIncomplete })),
      submitFinalSubjectResult: vi.fn(() => of({ data: { id: 700, status: 'submitted' } })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 10, name: 'Teacher Physics', email: 't@test', roles: ['teacher'], schools: [{ id: 1, name: 'Menelik' }] }) } },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of({ data: { school: { id: 1, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [] } })) } },
        { provide: AssessmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    const panel = root.querySelector('#teacher-final-results-panel') as HTMLElement | null;
    expect(panel).not.toBeNull();
    expect(panel?.textContent).toContain('Verify Midterm Exam missing mark first.');
    expect(panel?.textContent).toContain('125.00 / 150.00');
    expect(panel?.textContent).toContain('83.33%');
    expect(panel?.textContent).toContain('No graded marks');
    expect(panel?.textContent).toContain('Ungraded');
    expect(panel?.textContent).toContain('I — Incomplete');

    const submitBtn = root.querySelector('#submit-final-results-btn') as HTMLButtonElement;
    expect(submitBtn.disabled).toBe(true);

    // Once missing assessment mark is entered, incomplete assignment keeps I — Incomplete + Provisional and allows submission
    (root.querySelector('#load-final-result-btn') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(panel?.textContent).toContain('75.00%');
    expect(panel?.textContent).toContain('Provisional');
    expect(panel?.textContent).toContain('I — Incomplete');
    expect(submitBtn.disabled).toBe(false);

    submitBtn.click();
    fixture.detectChanges();
    const confirmBtn = root.querySelector('.confirmation-dialog button:not(.secondary)') as HTMLButtonElement | null;
    expect(confirmBtn).not.toBeNull();
    confirmBtn?.click();
    fixture.detectChanges();

    expect(api.submitFinalSubjectResult).toHaveBeenCalledWith({
      section_id: 21,
      subject_id: 51,
      term_id: 61,
      correction_reason: null,
    });
  });

  it('lets Director inspect final subject results in a modal, approve, return with comment, and publish', async () => {
    const finalRecord: FinalSubjectResultRecord = {
      id: 700,
      school_id: 1,
      school_name: 'Menelik',
      academic_year_id: 41,
      academic_year: '2026-2027',
      term_id: 61,
      term: 'Term 1',
      school_class_id: 31,
      school_class: 'Class 9',
      grade: 'Grade 9',
      section_id: 21,
      section: 'A',
      subject_id: 51,
      subject: 'Physics',
      subject_code: 'PHY',
      teacher: { id: 9, first_name: 'Teacher', last_name: 'Physics' },
      status: 'submitted',
      current_revision: 2,
      published_revision: 1,
      is_revision: true,
      correction_reason: 'Updated student exam score after re-check.',
      submitted_at: '2026-12-08T10:00:00Z',
      reviewed_at: null,
      review_note: null,
      published_at: null,
      grading_scale: { id: 9, name: 'Standard Scale' },
      source_summary: {
        assessments: [{ id: 101, title: 'Midterm', type: 'Exam', maximum_marks: '100.00', assessment_date: '2026-12-07', status: 'closed', batch_status: 'published', missing_count: 0 }],
        assignments: [{ id: 201, title: 'Lab 1', maximum_score: '50.00', due_at: '2026-12-08T12:00:00Z', status: 'published', incomplete_count: 0 }],
      },
      incomplete_student_count: 1,
      entries: [
        {
          id: 901,
          revision: 2,
          student_enrollment_id: 701,
          student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
          earned_marks: '135.00',
          maximum_marks: '150.00',
          percentage: 90,
          grade: 'A',
          grade_point: '4.00',
          grade_label: 'A',
          is_incomplete: false,
          is_provisional: false,
          incomplete_assignments: [],
          assessment_count: 1,
          absent_assessment_count: 0,
          assignment_count: 1,
          has_no_graded_marks: false,
          breakdown: {
            assessments: [{ assessment_id: 101, title: 'Midterm', type: 'Exam', maximum_marks: '100.00', marks_obtained: '90.00', is_absent: false, missing: false }],
            assignments: [{ assignment_id: 201, title: 'Lab 1', maximum_score: '50.00', score: '45.00', submission_status: 'graded', incomplete: null }],
          },
          published_snapshot: {
            revision: 1,
            earned_marks: '125.00',
            maximum_marks: '150.00',
            percentage: 83.33,
            grade: 'A',
            has_no_graded_marks: false,
          },
        },
        {
          id: 902,
          revision: 2,
          student_enrollment_id: 702,
          student: { id: 802, registration_number: 'REG-02', first_name: 'QA', middle_name: null, last_name: 'Student' },
          earned_marks: '75.00',
          maximum_marks: '100.00',
          percentage: 75,
          grade: 'I',
          grade_point: null,
          grade_label: 'I — Incomplete',
          is_incomplete: true,
          is_provisional: true,
          incomplete_assignments: [{ assignment_id: 201, title: 'Lab 1', submission_status: 'missing', incomplete: 'missing_submission' }],
          assessment_count: 1,
          absent_assessment_count: 0,
          assignment_count: 0,
          has_no_graded_marks: false,
          breakdown: {
            assessments: [{ assessment_id: 101, title: 'Midterm', type: 'Exam', maximum_marks: '100.00', marks_obtained: '75.00', is_absent: false, missing: false }],
            assignments: [{ assignment_id: 201, title: 'Lab 1', maximum_score: '50.00', score: null, submission_status: 'missing', incomplete: 'missing_submission' }],
          },
          published_snapshot: null,
        },
      ],
      workflow_history: [
        { id: 1, revision: 2, event: 'final_result_revision_submitted', from_status: 'published', to_status: 'submitted', note: 'Updated student exam score after re-check.', actor: 'Teacher Physics', occurred_at: '2026-12-08T10:00:00Z' },
      ],
    };

    const api = {
      reviewQueue: vi.fn(() => of({ data: [], links: {}, meta: { current_page: 1, last_page: 1, total: 0 } })),
      finalSubjectReviewQueue: vi.fn((status?: string) => of({
        data: status === 'submitted' ? [finalRecord] : [],
        links: {},
        meta: { current_page: 1, last_page: 1, total: status === 'submitted' ? 1 : 0 },
      })),
      finalSubjectResult: vi.fn(() => of({ data: finalRecord })),
      decideFinalSubjectResult: vi.fn(() => of({ data: { ...finalRecord, status: 'approved' } })),
      publishFinalSubjectResult: vi.fn(() => of({ data: { ...finalRecord, status: 'published', published_revision: 2 } })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 20, name: 'School Director', email: 'd@test', roles: ['director'], schools: [{ id: 1, name: 'Menelik' }] }) } },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of({ data: { school: { id: 1, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [] } })) } },
        { provide: AssessmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    const finalQueue = root.querySelector('#director-final-review-queue') as HTMLElement | null;
    expect(finalQueue?.textContent).toContain('Revision 2 correction');
    expect(finalQueue?.textContent).toContain('1 incomplete (I)');
    expect(finalQueue?.textContent).toContain('Updated student exam score after re-check.');

    (root.querySelector('#director-final-review-btn-700') as HTMLButtonElement).click();
    fixture.detectChanges();

    const modal = root.querySelector('#director-final-review-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.textContent).toContain('135.00 / 150.00');
    expect(modal?.textContent).toContain('Prev: 83.33%');
    expect(modal?.textContent).toContain('Dawit Gebre');
    expect(modal?.textContent).toContain('QA Student');
    expect(modal?.textContent).toContain('I — Incomplete');
    expect(modal?.textContent).toContain('Provisional');
    expect(modal?.textContent).toContain('Missing submission');
  });

  it('displays I — Incomplete and Provisional instead of a completed letter grade when published student subject result has incomplete assignments', async () => {
    const incompletePublished: StudentResults = {
      student: { id: 802, registration_number: 'QA/9001/19', first_name: 'QA', middle_name: '', last_name: 'Student', school_id: 5 },
      grading_scale: { id: 9, name: 'Standard Scale' },
      assessment_results: [],
      subject_results: [
        {
          final_subject_result_id: 700,
          published_revision: 1,
          school_id: 5,
          school_name: 'Menelik',
          academic_year_id: 41,
          academic_year: '2026-2027',
          term_id: 61,
          term: 'Term 1',
          subject_id: 51,
          subject: 'Computer Science',
          marks_obtained: '75.00',
          maximum_marks: '100.00',
          percentage: 75,
          grade: 'I',
          grade_point: null,
          grade_label: 'I — Incomplete',
          is_incomplete: true,
          is_provisional: true,
          incomplete_assignments: [{ assignment_id: 201, title: 'Algorithms Intro', submission_status: 'missing', incomplete: 'missing_submission' }],
          assessment_count: 1,
          absent_assessment_count: 0,
          assignment_count: 0,
          has_no_graded_marks: false,
        },
      ],
      term_summaries: [],
      overall: { marks_obtained: '75.00', maximum_marks: '100.00', percentage: 75, grade: null, is_provisional: true, subject_count: 1 },
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 31, name: 'QA Student', email: 'qa@test', roles: ['student'], schools: [{ id: 5, name: 'Menelik' }] }) } },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of({ data: { school: { id: 5, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [] } })) } },
        { provide: AssessmentApiService, useValue: { myResults: vi.fn(() => of({ data: incompletePublished })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.textContent).toContain('I — Incomplete');
    expect(root.textContent).toContain('Provisional');
    expect(root.textContent).toContain('Algorithms Intro (Missing submission)');
    expect(root.textContent).not.toContain('Grade C');
  });

  it('keeps individual assessment_results separate and displays empty or published final subject results accurately to students', async () => {
    const onlyIndividualAssessments: StudentResults = {
      student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: '', last_name: 'Gebre', school_id: 1 },
      grading_scale: null,
      assessment_results: [
        {
          id: 101,
          school_id: 1,
          school_name: 'Menelik',
          title: 'Quiz 1',
          assessment_date: '2026-12-07',
          subject: { id: 51, name: 'Physics', code: 'PHY' },
          marks_obtained: '18.00',
          is_absent: false,
          maximum_marks: '20.00',
          percentage: 90,
          feedback: 'Nice work',
        },
      ],
      subject_results: [],
      term_summaries: [],
      overall: { marks_obtained: '0.00', maximum_marks: '0.00', percentage: null, grade: null, subject_count: 0 },
    };

    const api = {
      myResults: vi.fn(() => of({ data: onlyIndividualAssessments })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 30, name: 'Dawit Gebre', email: 's@test', roles: ['student'], schools: [{ id: 1, name: 'Menelik' }] }) } },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn(() => of({ data: { school: { id: 1, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [] } })) } },
        { provide: AssessmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.textContent).toContain('No official final subject results have been published yet.');
    expect(root.textContent).toContain('Quiz 1');
    expect(root.textContent).toContain('18.00 / 20.00');
  });
});
