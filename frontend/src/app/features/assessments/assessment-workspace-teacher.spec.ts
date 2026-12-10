import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { StudentApiService } from '../students/student-api.service';
import { AssessmentApiService } from './assessment-api.service';
import { AssessmentOptions, AssessmentRecord, AssessmentRosterEntry } from './assessment.models';
import { AssessmentWorkspaceComponent } from './assessment-workspace.component';

function teacherAuth() {
  return {
    currentUser: signal({
      id: 10,
      name: 'Teacher Physics',
      email: 'teacher@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['teacher'],
      schools: [{ id: 1, name: 'Menelik' }],
    }),
  };
}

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

function sampleAssessments(): AssessmentRecord[] {
  return [
    {
      id: 101,
      school_id: 1,
      academic_year_id: 41,
      academic_year: '2026-2027',
      term: { id: 61, name: 'Term 1' },
      school_class_id: 31,
      school_class: { id: 31, name: 'Class 9', grade: 'Grade 9' },
      section_id: 21,
      section: { id: 21, name: 'A' },
      subject_id: 51,
      subject: { id: 51, name: 'Physics', code: 'PHY' },
      title: 'Draft Quiz',
      type: 'Quiz',
      maximum_marks: '20.00',
      assessment_date: '2026-12-07',
      status: 'draft',
      progress: { entered: 0, absent: 0, missing: 2, graded: 0, total: 2 },
      result_batch: null,
    },
    {
      id: 102,
      school_id: 1,
      academic_year_id: 41,
      academic_year: '2026-2027',
      term: { id: 61, name: 'Term 1' },
      school_class_id: 31,
      school_class: { id: 31, name: 'Class 9', grade: 'Grade 9' },
      section_id: 21,
      section: { id: 21, name: 'A' },
      subject_id: 51,
      subject: { id: 51, name: 'Physics', code: 'PHY' },
      title: 'Returned Lab Test',
      type: 'Test',
      maximum_marks: '50.00',
      assessment_date: '2026-12-08',
      status: 'open',
      progress: { entered: 1, absent: 0, missing: 1, graded: 1, total: 2 },
      result_batch: { status: 'rejected', review_note: 'Please double-check question 4.' },
    },
    {
      id: 103,
      school_id: 1,
      academic_year_id: 41,
      academic_year: '2026-2027',
      term: { id: 61, name: 'Term 1' },
      school_class_id: 31,
      school_class: { id: 31, name: 'Class 9', grade: 'Grade 9' },
      section_id: 21,
      section: { id: 21, name: 'A' },
      subject_id: 51,
      subject: { id: 51, name: 'Physics', code: 'PHY' },
      title: 'Published Midterm',
      type: 'Exam',
      maximum_marks: '100.00',
      assessment_date: '2026-12-01',
      status: 'closed',
      progress: { entered: 1, absent: 1, missing: 0, graded: 2, total: 2 },
      result_batch: { status: 'published', review_note: null },
      marks: [
        {
          id: 501,
          student_enrollment_id: 701,
          student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
          marks_obtained: '88.00',
          is_absent: false,
          feedback: 'Strong work',
          changes: [
            {
              id: 1,
              previous_marks: '85.00',
              new_marks: '88.00',
              reason: 'Draft mark updated before submission.',
              changed_by: 'Teacher Physics',
              created_at: '2026-12-02T10:00:00Z',
            },
          ],
          corrections: [],
        },
        {
          id: 502,
          student_enrollment_id: 702,
          student: { id: 802, registration_number: 'REG-02', first_name: 'Hana', middle_name: null, last_name: 'Bekele' },
          marks_obtained: null,
          is_absent: true,
          feedback: 'Medical leave',
          changes: [],
          corrections: [],
        },
      ],
      workflow_history: [
        {
          id: 1,
          event: 'results_published',
          note: null,
          actor: 'School Director',
          occurred_at: '2026-12-03T12:00:00Z',
        },
      ],
    },
  ];
}

function sampleRoster(): AssessmentRosterEntry[] {
  return [
    {
      student_enrollment_id: 701,
      student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
      mark: { id: 501, marks_obtained: '42.00', is_absent: false, feedback: 'Good effort' },
    },
    {
      student_enrollment_id: 702,
      student: { id: 802, registration_number: 'REG-02', first_name: 'Hana', middle_name: null, last_name: 'Bekele' },
      mark: null,
    },
  ];
}

describe('Teacher Assessments & results workspace', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('opens the form via New assessment without file upload, Submission deadline, or Instructions, creates JSON draft, and hides Director actions', async () => {
    const assessments = sampleAssessments();
    const assessmentApi = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => of({ data: assessments, links: {}, meta: { current_page: 1, last_page: 1, total: assessments.length } })),
      create: vi.fn(() => of({ data: assessments[0] })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: teacherAuth() },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    const text = fixture.nativeElement.textContent as string;

    // Form is initially closed behind "New assessment" button
    expect(fixture.nativeElement.querySelector('#teacher-assessment-form')).toBeNull();
    expect(fixture.nativeElement.querySelector('#new-assessment-btn')?.textContent).toContain('New assessment');

    // Shows readable section/subject, entered count, Director review comment, NO file download buttons, and NEVER Approve/Reject/Publish buttons
    expect(text).toContain('Grade 9 · Class 9 / A · Physics');
    expect(text).toContain('1 of 2 entered');
    expect(text).toContain('Please double-check question 4.');
    const buttonLabels = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>).map((btn) =>
      btn.textContent?.trim() ?? '',
    );
    expect(buttonLabels).not.toContain('Download file');
    expect(buttonLabels).not.toContain('Download resource');
    expect(buttonLabels).not.toContain('Publish results');
    expect(buttonLabels).not.toContain('Approve');
    expect(buttonLabels).not.toContain('Reject');

    // Click "New assessment" -> form opens with Quiz/Test/Exam, default max 100, date, term, and WITHOUT file upload, Submission deadline, or Instructions
    fixture.nativeElement.querySelector('#new-assessment-btn')?.click();
    fixture.detectChanges();
    const formEl = fixture.nativeElement.querySelector('#teacher-assessment-form') as HTMLElement;
    expect(formEl).not.toBeNull();
    expect(formEl.querySelector('#assessment-attachment-input')).toBeNull();
    expect(formEl.querySelector('input[type="file"]')).toBeNull();
    expect(formEl.textContent).not.toContain('Resource file');
    expect(formEl.textContent).not.toContain('Submission deadline');
    expect(formEl.textContent).not.toContain('Instructions');
    expect(component.availableFormTypes()).toEqual(['Quiz', 'Test', 'Exam']);
    expect(component.draft.maximum_marks).toBe(100);

    // Saves draft using JSON endpoint (no FormData/file upload)
    component.draft.title = 'Motion Worksheet';
    component.draft.maximum_marks = 30;
    component.saveAssessmentDraft();
    fixture.detectChanges();

    expect(assessmentApi.create).toHaveBeenCalledWith(expect.objectContaining({
      section_id: 21,
      subject_id: 51,
      term_id: 61,
      title: 'Motion Worksheet',
      type: 'Quiz',
      maximum_marks: 30,
    }));
    expect(component.createNotice()).toContain('Assessment draft created.');
  });

  it('tracks live entered, absent, and missing counts, keeps Absent distinct from 0, validates score bounds, and warns on unsaved changes', async () => {
    const assessments = sampleAssessments();
    const assessmentApi = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => of({ data: assessments, links: {}, meta: { current_page: 1, last_page: 1, total: assessments.length } })),
      assessment: vi.fn(() => of({ data: assessments[1] })),
      roster: vi.fn(() => of({ data: sampleRoster() })),
      saveMarks: vi.fn(() => of({ data: assessments[1] })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: teacherAuth() },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    component.openRoster(assessments[1]);
    fixture.detectChanges();

    expect(component.enteredRosterCount()).toBe(1);
    expect(component.absentRosterCount()).toBe(0);
    expect(component.missingRosterCount()).toBe(1);
    expect(component.hasUnsavedMarkChanges()).toBe(false);
    expect(fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent).toContain('84.00%');

    // Out-of-range mark triggers inline validation error
    component.roster()[1].markInput = 55;
    component.markEdited(component.roster()[1]);
    fixture.detectChanges();
    expect(component.hasUnsavedMarkChanges()).toBe(true);
    expect(component.rowMarkError(component.roster()[1])).toContain('Cannot exceed 50.00');
    expect(component.hasInvalidRosterMarks()).toBe(true);

    // Attempting to close with unsaved changes opens confirmation dialog instead of silently losing work
    component.requestCloseRoster();
    fixture.detectChanges();
    expect(component.activeDialog()?.title).toContain('Discard unsaved mark changes');
    expect(component.selectedAssessment()?.id).toBe(102);
    component.closeDialog();

    // Mark second student Absent (distinct from 0) -> clears mark input and updates absent vs missing counts
    component.toggleAbsent(component.roster()[1], true);
    fixture.detectChanges();
    expect(component.roster()[1].markInput).toBeNull();
    expect(component.enteredRosterCount()).toBe(1);
    expect(component.absentRosterCount()).toBe(1);
    expect(component.missingRosterCount()).toBe(0);

    // Clear Absent and enter score 0 -> score 0 counts as entered, not absent
    component.toggleAbsent(component.roster()[1], false);
    component.roster()[1].markInput = 0;
    component.markEdited(component.roster()[1]);
    fixture.detectChanges();
    expect(component.enteredRosterCount()).toBe(2);
    expect(component.absentRosterCount()).toBe(0);
    expect(component.missingRosterCount()).toBe(0);
    expect(fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent).toContain('0.00%');

    // Save partial draft with Absent student
    component.toggleAbsent(component.roster()[1], true);
    component.saveMarks();
    fixture.detectChanges();
    expect(assessmentApi.saveMarks).toHaveBeenCalledWith(102, [
      { student_enrollment_id: 701, marks_obtained: 42, is_absent: false, feedback: 'Good effort' },
      { student_enrollment_id: 702, marks_obtained: null, is_absent: true, feedback: null },
    ]);
  });

  it('shows read-only Absent and numeric marks, audit trail, and Director-reviewed correction requests after submission/publication', async () => {
    const assessments = sampleAssessments();
    const assessmentApi = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => of({ data: assessments, links: {}, meta: { current_page: 1, last_page: 1, total: assessments.length } })),
      assessment: vi.fn(() => of({ data: assessments[2] })),
      requestCorrection: vi.fn(() => of({ data: { id: 9 }, message: 'Correction request submitted.' })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: teacherAuth() },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    component.inspectTeacherAssessment(assessments[2]);
    fixture.detectChanges();

    const panelText = fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent as string;
    expect(panelText).toContain('1 entered');
    expect(panelText).toContain('1 absent');
    expect(panelText).toContain('0 missing');
    expect(panelText).toContain('88.00 / 100.00');
    expect(panelText).toContain('88.00%');
    expect(panelText).toContain('Changed 85.00 → 88.00 by Teacher Physics');
    expect(panelText).toContain('Absent');
    expect(panelText).toContain('Published to students & parents');
    expect(panelText).toContain('Request correction');
    expect(fixture.nativeElement.querySelector('#teacher-marks-panel input[type="number"]')).toBeNull();

    const mark = assessments[2].marks![0];
    component.startCorrection(mark);
    component.correctionRequestedMarks = 90;
    component.correctionReason = 'Updated after checking rubric section B.';
    component.submitCorrection(assessments[2], mark);
    fixture.detectChanges();

    expect(assessmentApi.requestCorrection).toHaveBeenCalledWith(103, {
      assessment_mark_id: 501,
      requested_marks: 90,
      reason: 'Updated after checking rubric section B.',
    });
  });

  it('opens mark entry in an accessible foreground modal, guards unsaved changes on Escape, keeps modal open on error, and closes after successful submission', async () => {
    const assessments = sampleAssessments();
    let submitted = false;
    const completedRoster: AssessmentRosterEntry[] = [
      {
        student_enrollment_id: 701,
        student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
        mark: { id: 501, marks_obtained: '42.00', is_absent: false, feedback: 'Good effort' },
      },
      {
        student_enrollment_id: 702,
        student: { id: 802, registration_number: 'REG-02', first_name: 'Hana', middle_name: null, last_name: 'Bekele' },
        mark: { id: 502, marks_obtained: null, is_absent: true, feedback: 'Excused' },
      },
    ];

    const assessmentApi = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => {
        const list = submitted
          ? assessments.map((item) => (item.id === 102 ? { ...item, result_batch: { status: 'submitted', review_note: null } } : item))
          : assessments;
        return of({ data: list, links: {}, meta: { current_page: 1, last_page: 1, total: list.length } });
      }),
      assessment: vi.fn(() => of({ data: assessments[1] })),
      roster: vi.fn(() => of({ data: completedRoster })),
      saveMarks: vi.fn()
        .mockImplementationOnce(() => throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Mark save rejected by validation.' } })))
        .mockImplementation(() => of({ data: assessments[1] })),
      submit: vi.fn()
        .mockImplementationOnce(() => throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Temporary submission failure.' } })))
        .mockImplementation(() => {
          submitted = true;
          return of({ data: { ...assessments[1], result_batch: { status: 'submitted', review_note: null } } });
        }),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: teacherAuth() },
        { provide: StudentApiService, useValue: { academicOptions: vi.fn() } },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    vi.useFakeTimers();
    try {
      const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
      fixture.detectChanges();
      const component = fixture.componentInstance;

      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).toBeNull();

      const openBtn = fixture.nativeElement.querySelector('#teacher-marks-btn-102') as HTMLButtonElement;
      expect(openBtn).not.toBeNull();
      openBtn.focus();
      openBtn.click();
      vi.runAllTimers();
      fixture.detectChanges();

      const modal = fixture.nativeElement.querySelector('#teacher-marks-panel') as HTMLElement | null;
      expect(modal).not.toBeNull();
      expect(modal?.getAttribute('role')).toBe('dialog');
      expect(modal?.getAttribute('aria-modal')).toBe('true');
      expect(modal?.getAttribute('aria-labelledby')).toBe('teacher-marks-modal-title');
      expect(fixture.nativeElement.querySelector('.teacher-marks-modal-backdrop')).not.toBeNull();

      const closeBtn = fixture.nativeElement.querySelector('#teacher-marks-close-btn') as HTMLButtonElement;
      expect(document.activeElement).toBe(closeBtn);

      // Escape with unsaved changes opens confirmation dialog instead of closing modal
      component.roster()[0].markInput = 45;
      component.markEdited(component.roster()[0]);
      fixture.detectChanges();
      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
      fixture.detectChanges();
      expect(component.activeDialog()?.title).toContain('Discard unsaved mark changes');
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).not.toBeNull();

      // Dismissing confirmation keeps modal open
      component.closeDialog();
      fixture.detectChanges();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).not.toBeNull();

      // Failed Save draft marks keeps modal open and shows error inside modal
      component.saveMarks();
      fixture.detectChanges();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).not.toBeNull();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent).toContain('Mark save rejected by validation.');

      // Successful Save draft marks keeps modal open and preserves success notice
      component.saveMarks();
      fixture.detectChanges();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).not.toBeNull();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent).toContain('Draft marks saved.');

      // Clean Escape closes modal and returns focus to trigger button
      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
      vi.runAllTimers();
      fixture.detectChanges();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).toBeNull();
      expect(document.activeElement).toBe(openBtn);

      // Reopen and attempt Submit for review: failure keeps modal open with error
      openBtn.click();
      vi.runAllTimers();
      fixture.detectChanges();
      component.submitMarks();
      fixture.detectChanges();
      expect(component.activeDialog()?.title).toContain('Submit marks for “Returned Lab Test”?');

      component.confirmDialogAction(null);
      fixture.detectChanges();
      expect(component.activeDialog()).not.toBeNull();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).not.toBeNull();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')?.textContent).toContain('Temporary submission failure.');

      // Retrying succeeds: closes confirmation dialog & mark-entry modal and refreshes assessment status
      component.confirmDialogAction(null);
      vi.runAllTimers();
      fixture.detectChanges();
      expect(component.activeDialog()).toBeNull();
      expect(fixture.nativeElement.querySelector('#teacher-marks-panel')).toBeNull();
      expect(component.listNotice()).toContain('Results submitted for Director review.');
      expect(assessmentApi.assessments).toHaveBeenCalledTimes(3);
    } finally {
      vi.useRealTimers();
    }
  });
});
