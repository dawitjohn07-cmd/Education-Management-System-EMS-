import { HttpEvent, HttpEventType, HttpResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject } from 'rxjs';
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

    expect(root.textContent).toContain('lab-report.pdf');
    const downloadBtn = Array.from(root.querySelectorAll('button')).find((b) => b.textContent?.includes('Download attachment'));
    expect(downloadBtn).toBeDefined();

    downloadBtn?.click();
    fixture.detectChanges();
    expect(api.downloadAttachment).toHaveBeenCalledWith(assignment.id, submissionView.id);
    expect(anchorClickSpy).toHaveBeenCalledTimes(1);

    anchorClickSpy.mockRestore();
    createUrlSpy.mockRestore();
    revokeUrlSpy.mockRestore();
  });
});
