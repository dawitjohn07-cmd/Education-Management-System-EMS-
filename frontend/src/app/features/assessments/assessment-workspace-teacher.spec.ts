import { HttpEventType, HttpResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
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
    assessment_types: ['Quiz', 'Test', 'Midterm'],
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
      instructions: 'Answer all 5 questions.',
      attachment: { original_name: 'quiz-guide.pdf', mime_type: 'application/pdf', size_bytes: 20480 },
      maximum_marks: '20.00',
      assessment_date: '2026-12-07',
      status: 'draft',
      progress: { graded: 0, total: 2 },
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
      title: 'Rejected Lab Test',
      type: 'Test',
      maximum_marks: '50.00',
      assessment_date: '2026-12-08',
      status: 'open',
      progress: { graded: 1, total: 2 },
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
      type: 'Midterm',
      maximum_marks: '100.00',
      assessment_date: '2026-12-01',
      status: 'closed',
      progress: { graded: 2, total: 2 },
      result_batch: { status: 'published', review_note: null },
      marks: [
        {
          id: 501,
          student_enrollment_id: 701,
          student: { id: 801, registration_number: 'REG-01', first_name: 'Dawit', middle_name: null, last_name: 'Gebre' },
          marks_obtained: '88.00',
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
      mark: { id: 501, marks_obtained: '42.00', feedback: 'Good effort' },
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

  it('validates attachment types/sizes, uploads private files with progress, and hides director-only approve/publish actions', async () => {
    const assessments = sampleAssessments();
    const assessmentApi = {
      options: vi.fn(() => of({ data: teacherOptions() })),
      assessments: vi.fn(() => of({ data: assessments, links: {}, meta: { current_page: 1, last_page: 1, total: assessments.length } })),
      createWithProgress: vi.fn((_payload: FormData) =>
        of(
          { type: HttpEventType.UploadProgress, loaded: 50, total: 100 },
          new HttpResponse({ status: 201, body: { data: assessments[0] } }),
        ),
      ),
      downloadAttachment: vi.fn(() => of(new Blob(['pdf-bytes'], { type: 'application/pdf' }))),
    };
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:mock');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const clickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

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

    // Shows readable section/subject, progress, and director rejection note, but NEVER approve/publish buttons
    expect(text).toContain('Grade 9 · Class 9 / A · Physics');
    expect(text).toContain('1 / 2 students graded');
    expect(text).toContain('Please double-check question 4.');
    const buttonLabels = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>).map((btn) =>
      btn.textContent?.trim() ?? '',
    );
    expect(buttonLabels).not.toContain('Publish results');
    expect(buttonLabels).not.toContain('Approve');
    expect(buttonLabels).not.toContain('Reject');

    // Rejects unsupported file type client-side
    const invalidFile = new File(['x'], 'malware.exe', { type: 'application/octet-stream' });
    component.onDraftFileSelected({ target: { files: [invalidFile], value: 'malware.exe' } } as unknown as Event);
    fixture.detectChanges();
    expect(component.draftFileError()).toContain('Unsupported file type');
    expect(component.draftFile()).toBeNull();

    // Accepts valid PDF and sends FormData via createWithProgress
    const validFile = new File(['%PDF-1.4'], 'worksheet.pdf', { type: 'application/pdf' });
    component.onDraftFileSelected({ target: { files: [validFile], value: 'worksheet.pdf' } } as unknown as Event);
    component.draft.title = 'Motion Worksheet';
    component.draft.maximum_marks = 30;
    component.saveAssessmentDraft();
    fixture.detectChanges();

    expect(assessmentApi.createWithProgress).toHaveBeenCalledTimes(1);
    const sentForm = assessmentApi.createWithProgress.mock.calls[0][0] as FormData;
    expect(sentForm.get('title')).toBe('Motion Worksheet');
    expect(sentForm.get('attachment')).toBeTruthy();
    expect(component.createNotice()).toContain('Assessment draft created with resource file.');

    // Protected download triggers authenticated blob request
    component.downloadAttachment(101, 'quiz-guide.pdf');
    expect(assessmentApi.downloadAttachment).toHaveBeenCalledWith(101);
    expect(clickSpy).toHaveBeenCalledTimes(1);
  });

  it('validates score bounds, tracks unsaved mark changes with confirmation, and saves partial drafts cleanly', async () => {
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
    expect(component.missingRosterCount()).toBe(1);
    expect(component.hasUnsavedMarkChanges()).toBe(false);

    // Out-of-range mark triggers inline validation error
    component.roster()[1].markInput = 55;
    component.markEdited();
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

    // Negative mark is also rejected
    component.roster()[1].markInput = -1;
    component.markEdited();
    expect(component.rowMarkError(component.roster()[1])).toContain('cannot be negative');

    // Blank second row allows saving partial draft (only entered rows sent)
    component.roster()[1].markInput = null;
    component.roster()[0].markInput = 46;
    component.markEdited();
    component.saveMarks();
    fixture.detectChanges();

    expect(assessmentApi.saveMarks).toHaveBeenCalledWith(102, [
      { student_enrollment_id: 701, marks_obtained: 46, feedback: 'Good effort' },
    ]);
  });

  it('shows read-only audit trail for published assessments and submits Director-reviewed correction requests', async () => {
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
    expect(panelText).toContain('Changed 85.00 → 88.00 by Teacher Physics');
    expect(panelText).toContain('Published to students & parents');
    expect(panelText).toContain('Request correction');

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
});
