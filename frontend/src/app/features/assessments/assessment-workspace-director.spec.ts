import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { StudentApiService } from '../students/student-api.service';
import { AssessmentApiService } from './assessment-api.service';
import { AssessmentRecord } from './assessment.models';
import { AssessmentWorkspaceComponent } from './assessment-workspace.component';

function directorAuth() {
  return {
    currentUser: signal({
      id: 20,
      name: 'School Director',
      email: 'director@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['director'],
      schools: [{ id: 5, name: 'Menelik' }],
    }),
  };
}

function submittedAssessment(): AssessmentRecord {
  return {
    id: 301,
    school_id: 5,
    academic_year_id: 41,
    academic_year: '2026-2027',
    term: { id: 61, name: 'Term 1' },
    school_class_id: 31,
    school_class: { id: 31, name: 'Class 9', grade: 'Grade 9' },
    section_id: 21,
    section: { id: 21, name: 'A' },
    subject_id: 51,
    subject: { id: 51, name: 'Physics', code: 'PHY' },
    teacher: { id: 9, first_name: 'Teacher', last_name: 'Physics' },
    title: 'Kinematics Midterm',
    type: 'Exam',
    maximum_marks: '50.00',
    assessment_date: '2026-12-08',
    status: 'open',
    result_batch: { status: 'submitted', review_note: null },
    marks: [
      {
        id: 801,
        student_enrollment_id: 901,
        student: { id: 1001, registration_number: 'REG-101', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' },
        marks_obtained: '46.50',
        is_absent: false,
        feedback: 'Accurate vector diagrams.',
      },
      {
        id: 802,
        student_enrollment_id: 902,
        student: { id: 1002, registration_number: 'REG-102', first_name: 'Hana', middle_name: null, last_name: 'Bekele' },
        marks_obtained: null,
        is_absent: true,
        feedback: 'Excused absence.',
      },
    ],
    workflow_history: [
      { id: 1, event: 'results_submitted', note: null, actor: 'Teacher Physics', occurred_at: '2026-12-08T10:00:00Z' },
    ],
  };
}

describe('Director Review marks modal', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('opens an accessible modal with assessment, class, student marks, and feedback, handles Escape/focus return, and preserves Approve/Reject', async () => {
    const item = submittedAssessment();
    let decided = false;
    const assessmentApi = {
      reviewQueue: vi.fn((status?: string) => {
        if (!status || status === 'submitted') {
          return of({ data: decided ? [] : [item], links: {}, meta: { current_page: 1, last_page: 1, total: decided ? 0 : 1 } });
        }
        return of({ data: decided ? [{ ...item, result_batch: { status: 'approved', review_note: null } }] : [], links: {}, meta: { current_page: 1, last_page: 1, total: decided ? 1 : 0 } });
      }),
      assessment: vi.fn(() => of({ data: item })),
      decide: vi.fn()
        .mockImplementationOnce(() => throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Temporary review validation failure.' } })))
        .mockImplementation(() => {
          decided = true;
          return of({ data: item });
        }),
      publish: vi.fn(() => of({ data: item })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: directorAuth() },
        {
          provide: StudentApiService,
          useValue: {
            academicOptions: vi.fn(() => of({
              data: { school: { id: 5, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [] },
            })),
          },
        },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();

    const reviewBtn = fixture.nativeElement.querySelector('#director-review-btn-301') as HTMLButtonElement;
    expect(reviewBtn).not.toBeNull();
    expect(fixture.nativeElement.querySelector('#director-review-modal')).toBeNull();

    vi.useFakeTimers();
    reviewBtn.focus();
    reviewBtn.click();
    vi.runAllTimers();
    fixture.detectChanges();

    const modal = fixture.nativeElement.querySelector('#director-review-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.getAttribute('role')).toBe('dialog');
    expect(modal?.getAttribute('aria-modal')).toBe('true');

    const modalText = modal?.textContent ?? '';
    expect(modalText).toContain('Kinematics Midterm');
    expect(modalText).toContain('Grade 9 · Class 9 / A · Physics');
    expect(modalText).toContain('Teacher Physics');
    expect(modalText).toContain('Dawit Yohans Gebre');
    expect(modalText).toContain('46.50 / 50.00');
    expect(modalText).toContain('93.00%');
    expect(modalText).toContain('Accurate vector diagrams.');
    expect(modalText).toContain('Hana Bekele');
    expect(modalText).toContain('Absent');
    expect(modalText).toContain('Excused absence.');

    // Focus moves to the close button inside the modal
    const closeBtn = fixture.nativeElement.querySelector('#director-review-close-btn') as HTMLButtonElement;
    expect(document.activeElement).toBe(closeBtn);

    // Clicking Reject inside the modal opens the existing confirmation dialog above it
    const rejectInModal = Array.from(modal?.querySelectorAll('.review-modal-footer button') ?? [])
      .find((btn) => btn.textContent?.trim() === 'Reject') as HTMLButtonElement;
    rejectInModal.click();
    fixture.detectChanges();
    expect(fixture.componentInstance.activeDialog()?.title).toContain('Reject results for “Kinematics Midterm”?');

    // Escape closes confirmation dialog first without closing the review modal beneath it
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    fixture.detectChanges();
    expect(fixture.componentInstance.activeDialog()).toBeNull();
    expect(fixture.nativeElement.querySelector('#director-review-modal')).not.toBeNull();

    // Pressing Escape again closes the review modal and restores focus to the Review marks button
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    vi.runAllTimers();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#director-review-modal')).toBeNull();
    expect(document.activeElement).toBe(reviewBtn);

    // Reopen and attempt approve -> when backend returns error, keep both confirmation dialog and review modal open with error
    reviewBtn.click();
    vi.runAllTimers();
    fixture.detectChanges();
    const approveInModal = Array.from(fixture.nativeElement.querySelectorAll('#director-review-modal .review-modal-footer button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Approve');
    approveInModal?.click();
    fixture.detectChanges();
    const confirmBtn = Array.from(fixture.nativeElement.querySelectorAll('app-confirm-dialog button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Approve results');
    confirmBtn?.click();
    vi.runAllTimers();
    fixture.detectChanges();

    expect(fixture.componentInstance.activeDialog()).not.toBeNull();
    expect(fixture.nativeElement.querySelector('#director-review-modal')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('app-confirm-dialog')?.textContent).toContain('Temporary review validation failure.');

    // Retrying succeeds: closes confirmation dialog & review modal, refreshes queues, shows feedback, and returns focus to review section
    confirmBtn?.click();
    fixture.detectChanges();
    vi.runAllTimers();
    fixture.detectChanges();

    expect(assessmentApi.decide).toHaveBeenCalledWith(301, 'approved', undefined);
    expect(assessmentApi.reviewQueue).toHaveBeenCalledTimes(4);
    expect(fixture.componentInstance.activeDialog()).toBeNull();
    expect(fixture.nativeElement.querySelector('#director-review-modal')).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Results approved.');
    expect(document.activeElement).toBe(fixture.nativeElement.querySelector('#director-review-section'));
    vi.useRealTimers();
  });

  it('displays published earned/maximum marks, 2-decimal percentages, Absent status without 0, and grades only when configured', async () => {
    const studentAuth = {
      currentUser: signal({
        id: 40,
        name: 'Dawit Student',
        email: 'student@example.test',
        email_verified: true,
        must_change_password: false,
        roles: ['student'],
        schools: [],
      }),
    };
    const assessmentApi = {
      myResults: vi.fn(() => of({
        data: {
          student: { id: 1001, registration_number: 'REG-101', first_name: 'Dawit', middle_name: '', last_name: 'Gebre', school_id: 5 },
          grading_scale: null,
          assessment_results: [
            {
              id: 1,
              school_id: 5,
              school_name: 'Menelik',
              title: 'Quiz 1',
              assessment_date: '2026-12-01',
              subject: { id: 51, name: 'Physics', code: 'PHY' },
              marks_obtained: '17.00',
              is_absent: false,
              maximum_marks: '20.00',
              percentage: 85,
              feedback: 'Good work',
            },
            {
              id: 2,
              school_id: 5,
              school_name: 'Menelik',
              title: 'Lab Test',
              assessment_date: '2026-12-03',
              subject: { id: 51, name: 'Physics', code: 'PHY' },
              marks_obtained: null,
              is_absent: true,
              maximum_marks: '50.00',
              percentage: null,
              feedback: 'Medical leave',
            },
          ],
          subject_results: [
            {
              school_id: 5,
              school_name: 'Menelik',
              academic_year_id: 41,
              academic_year: '2026-2027',
              term_id: 61,
              term: 'Term 1',
              subject_id: 51,
              subject: 'Physics',
              marks_obtained: '17.00',
              maximum_marks: '20.00',
              percentage: 85,
              grade: null,
              grade_point: null,
              assessment_count: 1,
            },
          ],
          term_summaries: [],
          overall: { marks_obtained: '17.00', maximum_marks: '20.00', percentage: 85, grade: null, grade_point: null, subject_count: 1 },
        },
      })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: studentAuth },
        { provide: StudentApiService, useValue: {} },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();

    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('17.00 / 20.00');
    expect(text).toContain('85.00%');
    expect(text).toContain('Absent');
    expect(text).not.toContain('0.00 / 50.00');
    expect(text).not.toContain('No grade configured');
    expect(fixture.nativeElement.querySelector('.cell-grade')).toBeNull();
  });
});
