import { HttpErrorResponse, HttpEvent, HttpEventType, HttpResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject, throwError } from 'rxjs';
import { describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssignmentApiService, AssignmentEnvelope, AssignmentSubmissionView, AssignmentView } from './assignment-api.service';
import { AssignmentWorkspaceComponent } from './assignment-workspace.component';

function sampleAssignment(overrides: Partial<AssignmentView> = {}): AssignmentView {
  return {
    id: 42,
    school_id: 5,
    academic_year_id: 1,
    academic_year: '2027-2028',
    term_id: 1,
    term: 'Term 1',
    section_id: 281,
    section: 'A',
    grade: 'Grade 9',
    school_class: 'Class 9',
    subject: 'Computer Science',
    class_subject_id: 12,
    teacher_assignment_id: 7,
    teacher: 'QA Teacher',
    title: 'Grade 9 Computer Science — Algorithms Intro',
    instructions: 'Write pseudocode for finding the maximum value in an array.',
    due_at: '2027-12-11T19:00:00Z',
    maximum_score: '20.00',
    status: 'published',
    submissions: [],
    ...overrides,
  };
}

describe('AssignmentWorkspaceComponent (File submission & teacher retrieval)', () => {
  it('shows allowed formats, validates files, displays upload progress, and submits text + file', async () => {
    const assignment = sampleAssignment();
    const uploadStream$ = new Subject<HttpEvent<AssignmentEnvelope<AssignmentSubmissionView>>>();
    const api = {
      index: vi.fn(() => of({ data: [assignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
      submit: vi.fn(() => uploadStream$.asObservable()),
      downloadAttachment: vi.fn(),
    };

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 10, name: 'QA Student', email: 's@test', roles: ['student'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.textContent).toContain('PDF, DOC, DOCX, TXT, JPG, PNG');
    expect(root.textContent).toContain('Maximum size: 10 MB');

    // Empty submit shows inline validation error beside the form
    fixture.componentInstance.submit(assignment);
    fixture.detectChanges();
    expect(api.submit).not.toHaveBeenCalled();
    expect(root.textContent).toContain('Enter a text answer or attach a file before submitting.');

    // Invalid extension is rejected inline
    const invalidFile = new File(['bad'], 'script.exe', { type: 'application/octet-stream' });
    fixture.componentInstance.fileSelected(assignment.id, { target: { files: [invalidFile], value: 'script.exe' } } as unknown as Event);
    fixture.detectChanges();
    expect(root.textContent).toContain('Choose a PDF, DOC, DOCX, TXT, JPG, or PNG file.');
    expect(fixture.componentInstance.selectedFiles()[assignment.id]).toBeNull();

    // Valid PDF file displays selected filename and uploads with progress
    const validPdf = new File(['%PDF-1.4 content'], 'max-array-solution.pdf', { type: 'application/pdf' });
    fixture.componentInstance.fileSelected(assignment.id, { target: { files: [validPdf], value: 'max-array-solution.pdf' } } as unknown as Event);
    fixture.componentInstance.answers[assignment.id] = 'Attached my pseudocode solution.';
    fixture.detectChanges();
    expect(root.textContent).toContain('max-array-solution.pdf');

    fixture.componentInstance.submit(assignment);
    fixture.detectChanges();
    expect(api.submit).toHaveBeenCalledWith(assignment.id, 'Attached my pseudocode solution.', validPdf);

    // Emit progress event
    uploadStream$.next({ type: HttpEventType.UploadProgress, loaded: 50, total: 100 });
    fixture.detectChanges();
    const progressBar = root.querySelector('[role="progressbar"]') as HTMLElement | null;
    expect(progressBar).not.toBeNull();
    expect(progressBar?.getAttribute('aria-valuenow')).toBe('50');

    // Emit completion response
    const submissionView: AssignmentSubmissionView = {
      id: 99,
      student_enrollment_id: 500,
      student: { id: 10, registration_number: 'QA/9001/19', name: 'QA Student' },
      answer: 'Attached my pseudocode solution.',
      attachment: { original_name: 'max-array-solution.pdf', mime_type: 'application/pdf', size_bytes: 16 },
      status: 'submitted',
      submitted_at: '2027-12-07T09:00:00Z',
      score: null,
      feedback: null,
      graded_at: null,
    };
    uploadStream$.next(new HttpResponse({ status: 201, body: { data: submissionView } }));
    uploadStream$.complete();
    fixture.detectChanges();

    expect(root.textContent).toContain('Answer and file uploaded successfully.');
    expect(fixture.componentInstance.selectedFiles()[assignment.id]).toBeNull();
  });

  it('allows the assigned teacher to view and download a student attachment', async () => {
    const assignment = sampleAssignment();
    const submissionView: AssignmentSubmissionView = {
      id: 99,
      student_enrollment_id: 500,
      student: { id: 10, registration_number: 'QA/9001/19', name: 'QA Student' },
      answer: null,
      attachment: { original_name: 'lab-report.pdf', mime_type: 'application/pdf', size_bytes: 2048 },
      status: 'submitted',
      submitted_at: '2027-12-07T09:00:00Z',
      score: null,
      feedback: null,
      graded_at: null,
    };
    const api = {
      index: vi.fn(() => of({ data: [assignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
      submissions: vi.fn(() => of({ data: [submissionView], meta: { total: 1, current_page: 1, last_page: 1 } })),
      downloadAttachment: vi.fn(() => of(new Blob(['pdf-bytes'], { type: 'application/pdf' }))),
    };

    const createUrlSpy = vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:test-attachment');
    const revokeUrlSpy = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const anchorClickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 2, name: 'QA Teacher', email: 't@test', roles: ['teacher'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    fixture.detectChanges();

    fixture.componentInstance.loadSubmissions(assignment);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    // Compact submission card shows student name, ID, and status before opening detail modal
    const cardBtn = root.querySelector('#submission-card-99') as HTMLButtonElement | null;
    expect(cardBtn).not.toBeNull();
    expect(cardBtn?.textContent).toContain('QA Student');
    expect(cardBtn?.textContent).toContain('QA/9001/19');
    expect(cardBtn?.classList.contains('is-late')).toBe(false);
    expect(root.querySelector('#submission-detail-modal')).toBeNull();

    // Clicking the student card opens the submission detail modal with Open & Download actions
    const openSpy = vi.spyOn(window, 'open').mockReturnValue({} as Window);
    cardBtn?.click();
    fixture.detectChanges();

    const modal = root.querySelector('#submission-detail-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.textContent).toContain('lab-report.pdf');

    const openBtn = Array.from(modal?.querySelectorAll('button') ?? []).find((b) => b.textContent?.trim() === 'Open');
    const downloadBtn = Array.from(modal?.querySelectorAll('button') ?? []).find((b) => b.textContent?.trim() === 'Download');
    expect(openBtn).toBeDefined();
    expect(downloadBtn).toBeDefined();

    openBtn?.click();
    fixture.detectChanges();
    expect(api.downloadAttachment).toHaveBeenCalledWith(assignment.id, submissionView.id, 'inline');
    expect(openSpy).toHaveBeenCalledTimes(1);

    downloadBtn?.click();
    fixture.detectChanges();
    expect(api.downloadAttachment).toHaveBeenCalledWith(assignment.id, submissionView.id);
    expect(anchorClickSpy).toHaveBeenCalledTimes(1);

    openSpy.mockRestore();
    anchorClickSpy.mockRestore();
    createUrlSpy.mockRestore();
    revokeUrlSpy.mockRestore();
  });

  it('allows a teacher to attach a validated file when creating a draft and shows upload progress', async () => {
    const createStream$ = new Subject<HttpEvent<AssignmentEnvelope<AssignmentView>>>();
    const draftAssignment = sampleAssignment({
      status: 'draft',
      attachment: { original_name: 'worksheet-1.pdf', mime_type: 'application/pdf', size_bytes: 1024 },
    });
    const api = {
      index: vi.fn(() => of({ data: [draftAssignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
      create: vi.fn(() => createStream$.asObservable()),
      downloadAssignmentAttachment: vi.fn(() => of(new Blob(['pdf'], { type: 'application/pdf' }))),
    };

    const createUrlSpy = vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:assignment-file');
    const revokeUrlSpy = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const anchorClickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 2, name: 'QA Teacher', email: 't@test', roles: ['teacher'] }) } },
        {
          provide: AssessmentApiService,
          useValue: {
            options: vi.fn(() =>
              of({
                data: {
                  assignments: [
                    {
                      teacher_assignment_id: 7,
                      class_subject_id: 12,
                      academic_year_id: 1,
                      grade: 'Grade 9',
                      school_class: 'Class 9',
                      section: 'A',
                      subject: 'Computer Science',
                      terms: [{ id: 1, name: 'Term 1' }],
                    },
                  ],
                },
              }),
            ),
          },
        },
        { provide: AssignmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    // Invalid file type rejected inline on teacher draft form
    const badFile = new File(['bad'], 'shell.sh', { type: 'text/x-shellscript' });
    fixture.componentInstance.draftFileSelected({ target: { files: [badFile], value: 'shell.sh' } } as unknown as Event);
    fixture.detectChanges();
    expect(root.textContent).toContain('Choose a PDF, DOC, DOCX, TXT, JPG, or PNG file.');

    // Valid file accepted and uploaded with progress bar
    const validFile = new File(['%PDF-1.4'], 'worksheet-1.pdf', { type: 'application/pdf' });
    fixture.componentInstance.draftFileSelected({ target: { files: [validFile], value: 'worksheet-1.pdf' } } as unknown as Event);
    fixture.componentInstance.draft.assignmentKey = '7';
    fixture.componentInstance.draft.title = 'Algorithms Worksheet';
    fixture.componentInstance.draft.instructions = 'Solve problems 1 to 4.';
    fixture.detectChanges();

    expect(root.textContent).toContain('worksheet-1.pdf');

    fixture.componentInstance.save();
    fixture.detectChanges();
    expect(api.create).toHaveBeenCalledWith(expect.objectContaining({ title: 'Algorithms Worksheet' }), validFile);

    createStream$.next({ type: HttpEventType.UploadProgress, loaded: 60, total: 100 });
    fixture.detectChanges();
    const progressBar = root.querySelector('[role="progressbar"]') as HTMLElement | null;
    expect(progressBar?.getAttribute('aria-valuenow')).toBe('60');

    createStream$.next(new HttpResponse({ status: 201, body: { data: draftAssignment } }));
    createStream$.complete();
    fixture.detectChanges();
    expect(root.textContent).toContain('Assignment draft and file saved.');

    // Teacher can trigger protected download of assignment file
    const downloadAssignmentBtn = Array.from(root.querySelectorAll('button')).find((b) =>
      b.textContent?.includes('Download assignment file'),
    );
    expect(downloadAssignmentBtn).toBeDefined();
    downloadAssignmentBtn?.click();
    fixture.detectChanges();
    expect(api.downloadAssignmentAttachment).toHaveBeenCalledWith(draftAssignment.id);

    anchorClickSpy.mockRestore();
    createUrlSpy.mockRestore();
    revokeUrlSpy.mockRestore();
  });

  it('shows parents which child each assignment belongs to, offers protected download, and exposes no write controls', async () => {
    const parentAssignment = sampleAssignment({
      attachment: { original_name: 'reading-guide.pdf', mime_type: 'application/pdf', size_bytes: 4096 },
      linked_children: [{ id: 10, registration_number: 'QA/9001/19', name: 'QA Student' }],
      submissions: [
        {
          id: 88,
          student_enrollment_id: 500,
          student: { id: 10, registration_number: 'QA/9001/19', name: 'QA Student' },
          answer: 'Finished reading.',
          attachment: { original_name: 'qa-student-notes.pdf', mime_type: 'application/pdf', size_bytes: 512 },
          status: 'submitted',
          submitted_at: '2027-12-07T09:00:00Z',
          score: null,
          feedback: null,
          graded_at: null,
        },
      ],
    });
    const api = {
      index: vi.fn(() => of({ data: [parentAssignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
      downloadAssignmentAttachment: vi.fn(() => of(new Blob(['guide'], { type: 'application/pdf' }))),
      downloadAttachment: vi.fn(() => of(new Blob(['notes'], { type: 'application/pdf' }))),
    };

    const createUrlSpy = vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:parent-download');
    const revokeUrlSpy = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const anchorClickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 30, name: 'QA Parent', email: 'p@test', roles: ['parent'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.textContent).toContain('For child: QA Student (QA/9001/19)');
    expect(root.textContent).toContain('reading-guide.pdf');
    expect(root.textContent).toContain('qa-student-notes.pdf');

    // No create, edit, publish, delete, submit, or grade controls for parents
    expect(root.querySelector('form')).toBeNull();
    expect(root.textContent).not.toContain('Create an assignment');
    expect(root.textContent).not.toContain('Submit answer');
    expect(root.textContent).not.toContain('Publish');

    const downloadGuideBtn = Array.from(root.querySelectorAll('button')).find((b) =>
      b.textContent?.includes('Download assignment file'),
    );
    expect(downloadGuideBtn).toBeDefined();
    downloadGuideBtn?.click();
    fixture.detectChanges();
    expect(api.downloadAssignmentAttachment).toHaveBeenCalledWith(parentAssignment.id);

    anchorClickSpy.mockRestore();
    createUrlSpy.mockRestore();
    revokeUrlSpy.mockRestore();
  });

  it('displays teacher submission counts, validates scores, preserves grading success notice, refreshes submissions, and shows grades to students', async () => {
    const submittedView: AssignmentSubmissionView = {
      id: 99,
      student_enrollment_id: 500,
      student: { id: 10, registration_number: 'QA/9001/19', name: 'QA Student' },
      answer: 'My pseudocode solution',
      attachment: { original_name: 'solution.pdf', mime_type: 'application/pdf', size_bytes: 1024 },
      status: 'submitted',
      submitted_at: '2027-12-07T09:00:00Z',
      score: null,
      feedback: null,
      graded_at: null,
    };
    const gradedView: AssignmentSubmissionView = {
      ...submittedView,
      status: 'graded',
      score: '18.50',
      feedback: 'Clear pseudocode and boundary check.',
      graded_at: '2027-12-08T10:00:00Z',
    };
    const publishedAssignment = sampleAssignment({ submissions: [submittedView] });
    const updatedAssignment = sampleAssignment({ submissions: [gradedView] });

    const teacherApi = {
      index: vi.fn()
        .mockReturnValueOnce(of({ data: [publishedAssignment], meta: { total: 1, current_page: 1, last_page: 1 } }))
        .mockReturnValueOnce(of({ data: [updatedAssignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
      submissions: vi.fn()
        .mockReturnValueOnce(of({ data: [submittedView], meta: { total: 1, current_page: 1, last_page: 1 } }))
        .mockReturnValueOnce(of({ data: [gradedView], meta: { total: 1, current_page: 1, last_page: 1 } })),
      grade: vi.fn(() => of({ data: gradedView })),
    };

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 2, name: 'QA Teacher', email: 't@test', roles: ['teacher'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: teacherApi },
      ],
    }).compileComponents();

    const teacherFixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    teacherFixture.detectChanges();
    const teacherRoot = teacherFixture.nativeElement as HTMLElement;

    expect(teacherRoot.textContent).toContain('1 submission · 0 graded, 1 awaiting review');

    teacherFixture.componentInstance.loadSubmissions(publishedAssignment);
    teacherFixture.detectChanges();
    (teacherRoot.querySelector('#submission-card-99') as HTMLButtonElement | null)?.click();
    teacherFixture.detectChanges();

    const modal = teacherRoot.querySelector('#submission-detail-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.textContent).toContain('My pseudocode solution');

    // Empty or out-of-range score shows validation error inside modal without calling API
    teacherFixture.componentInstance.grades[99] = { score: 25, feedback: '' };
    teacherFixture.componentInstance.grade(publishedAssignment, submittedView);
    teacherFixture.detectChanges();
    expect(teacherApi.grade).not.toHaveBeenCalled();
    expect(modal?.textContent).toContain('Score cannot exceed maximum 20.00.');

    // API failure keeps submission modal open and shows server error
    teacherApi.grade.mockReturnValueOnce(throwError(() => new HttpErrorResponse({ status: 422, error: { message: 'Grading period closed.' } })) as never);
    teacherFixture.componentInstance.grades[99] = { score: 18.5, feedback: 'Clear pseudocode and boundary check.' };
    teacherFixture.componentInstance.grade(publishedAssignment, submittedView);
    teacherFixture.detectChanges();
    expect(teacherFixture.nativeElement.querySelector('#submission-detail-modal')).not.toBeNull();
    expect(modal?.textContent).toContain('Grading period closed.');

    // Valid grade saves, closes submission detail modal, preserves success notice after refreshing submissions, and returns focus
    teacherFixture.componentInstance.grades[99] = { score: 18.5, feedback: 'Clear pseudocode and boundary check.' };
    teacherFixture.componentInstance.grade(publishedAssignment, submittedView);
    teacherFixture.detectChanges();

    expect(teacherApi.grade).toHaveBeenCalledWith(42, 99, 18.5, 'Clear pseudocode and boundary check.');
    expect(teacherApi.submissions).toHaveBeenCalledTimes(2);
    expect(teacherRoot.querySelector('#submission-detail-modal')).toBeNull();
    expect(teacherFixture.componentInstance.gradingNotice()).toContain('Grade and feedback saved for QA Student.');
    expect(teacherRoot.textContent).toContain('Grade and feedback saved for QA Student.');
    expect(teacherRoot.textContent).toContain('Graded · 18.50 / 20.00');

    // Student view displays submitted answer, grade, maximum score, and teacher feedback, and hides submit form once graded
    TestBed.resetTestingModule();
    const studentApi = {
      index: vi.fn(() => of({ data: [updatedAssignment], meta: { total: 1, current_page: 1, last_page: 1 } })),
    };
    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 10, name: 'QA Student', email: 's@test', roles: ['student'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: studentApi },
      ],
    }).compileComponents();

    const studentFixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    studentFixture.detectChanges();
    const studentText = studentFixture.nativeElement.textContent as string;

    expect(studentText).toContain('Grade: 18.50 / 20.00');
    expect(studentText).toContain('Clear pseudocode and boundary check.');
    expect(studentText).toContain('My pseudocode solution');
    expect(studentFixture.nativeElement.querySelector('form')).toBeNull();
  });

  it('shows compact submission cards with late vs on-time badges, empty state when none submitted, and opens responsive detail modal without file actions when no file was uploaded', async () => {
    const emptyAssignment = sampleAssignment({ id: 41, title: 'Empty Exercise', submissions: [] });
    const deadlineAssignment = sampleAssignment({
      id: 42,
      due_at: '2027-12-10T12:00:00Z',
      submissions: [],
    });
    const onTimeSubmission: AssignmentSubmissionView = {
      id: 101,
      student_enrollment_id: 601,
      student: { id: 11, registration_number: 'UGR/1001/19', name: 'Mekdes Alemu' },
      answer: 'Submitted cleanly before deadline.',
      attachment: { original_name: 'mekdes-work.pdf', mime_type: 'application/pdf', size_bytes: 512 },
      status: 'submitted',
      submitted_at: '2027-12-10T11:30:00Z',
      score: null,
      feedback: null,
      graded_at: null,
    };
    const lateGradedSubmission: AssignmentSubmissionView = {
      id: 102,
      student_enrollment_id: 602,
      student: { id: 12, registration_number: 'UGR/1002/19', name: 'Dawit Gebre' },
      answer: 'Finished late, written explanation only.',
      attachment: null,
      status: 'graded',
      submitted_at: '2027-12-10T13:15:00Z',
      score: '17.00',
      feedback: 'Good work despite late submission.',
      graded_at: '2027-12-11T08:00:00Z',
    };
    deadlineAssignment.submissions = [onTimeSubmission, lateGradedSubmission];

    const api = {
      index: vi.fn(() => of({ data: [emptyAssignment, deadlineAssignment], meta: { total: 2, current_page: 1, last_page: 1 } })),
      submissions: vi.fn((assignmentId: number) =>
        of({
          data: assignmentId === 41 ? [] : [onTimeSubmission, lateGradedSubmission],
          meta: { total: assignmentId === 41 ? 0 : 2, current_page: 1, last_page: 1 },
        }),
      ),
    };

    await TestBed.configureTestingModule({
      imports: [AssignmentWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: { currentUser: signal({ id: 2, name: 'QA Teacher', email: 't@test', roles: ['teacher'] }) } },
        { provide: AssessmentApiService, useValue: { options: vi.fn(() => of({ data: { assignments: [] } })) } },
        { provide: AssignmentApiService, useValue: api },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssignmentWorkspaceComponent);
    fixture.detectChanges();
    const root = fixture.nativeElement as HTMLElement;

    // Empty submissions assignment shows clear empty state
    fixture.componentInstance.loadSubmissions(emptyAssignment);
    fixture.detectChanges();
    expect(root.textContent).toContain('No submissions have been received for this assignment yet.');

    // Assignment with submissions shows compact clickable cards without creating fake empty rows
    fixture.componentInstance.loadSubmissions(deadlineAssignment);
    fixture.detectChanges();

    const cards = Array.from(root.querySelectorAll('.submission-compact-card')) as HTMLButtonElement[];
    expect(cards.length).toBe(2);

    const onTimeCard = root.querySelector('#submission-card-101') as HTMLButtonElement;
    expect(onTimeCard.classList.contains('is-late')).toBe(false);
    expect(onTimeCard.textContent).toContain('Mekdes Alemu');
    expect(onTimeCard.textContent).toContain('UGR/1001/19');
    expect(onTimeCard.textContent).toContain('Pending review');
    expect(onTimeCard.textContent).not.toContain('Late');

    const lateCard = root.querySelector('#submission-card-102') as HTMLButtonElement;
    expect(lateCard.classList.contains('is-late')).toBe(true);
    expect(lateCard.textContent).toContain('Dawit Gebre');
    expect(lateCard.textContent).toContain('UGR/1002/19');
    expect(lateCard.textContent).toContain('Late');
    expect(lateCard.textContent).toContain('Graded · 17.00 / 20.00');
    expect(root.querySelector('#submission-detail-modal')).toBeNull();

    // Clicking the late graded card opens modal with details, existing grade/feedback, no file actions, and clear Close button
    lateCard.click();
    fixture.detectChanges();

    const modal = root.querySelector('#submission-detail-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.getAttribute('role')).toBe('dialog');
    expect(modal?.getAttribute('aria-modal')).toBe('true');
    expect(modal?.textContent).toContain('Dawit Gebre');
    expect(modal?.textContent).toContain('UGR/1002/19');
    expect(modal?.textContent).toContain('Submitted late (after deadline)');
    expect(modal?.textContent).toContain('Finished late, written explanation only.');
    expect(modal?.textContent).toContain('Grade: 17.00 / 20.00');
    expect(modal?.textContent).toContain('Good work despite late submission.');
    expect(Array.from(modal?.querySelectorAll('button') ?? []).some((b) => b.textContent?.trim() === 'Open')).toBe(false);
    expect(Array.from(modal?.querySelectorAll('button') ?? []).some((b) => b.textContent?.trim() === 'Download')).toBe(false);

    // Close button closes modal and keeps the submission list open
    const closeBtn = modal?.querySelector('#submission-modal-close') as HTMLButtonElement | null;
    closeBtn?.click();
    fixture.detectChanges();
    expect(root.querySelector('#submission-detail-modal')).toBeNull();
    expect(root.querySelectorAll('.submission-compact-card').length).toBe(2);
  });
});
