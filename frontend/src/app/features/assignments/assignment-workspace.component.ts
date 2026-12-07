import { HttpErrorResponse, HttpEventType } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AssignmentApiService, AssignmentPayload, AssignmentSubmissionView, AssignmentView } from './assignment-api.service';

const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png'] as const;
const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

@Component({
  selector: 'app-assignment-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Learning activities</p><h1>Assignments</h1></div><button type="button" class="secondary" (click)="load()">Refresh</button></header>
      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()">
      </app-confirm-dialog>
      @if (busy()) { <p role="status">Loading assignments…</p> }

      @if (isTeacher()) {
        <section class="panel"><h2>{{ editingId() ? 'Edit assignment draft' : 'Create an assignment' }}</h2>
          @if (formError()) { <p class="notice error" role="alert">{{ formError() }}</p> }
          @if (formNotice()) { <p class="notice success" role="status">{{ formNotice() }}</p> }
          <form class="form-grid" (ngSubmit)="save()">
            <label>Assigned class and subject<select name="assignment" [(ngModel)]="draft.assignmentKey" required><option value="">Choose assignment</option>@for (item of teachingAssignments(); track key(item)) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label>
            @if (selectedTeachingAssignment(); as teaching) { <label>Term<select name="term" [(ngModel)]="draft.term_id"><option [ngValue]="null">Whole year</option>@for (term of teaching.terms; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label> }
            <label>Title<input name="title" [(ngModel)]="draft.title" maxlength="180" required></label>
            <label>Due date and time<input name="due_at" type="datetime-local" [(ngModel)]="draft.due_at" required></label>
            <label>Maximum score (optional)<input name="maximum_score" type="number" min="0.01" step="0.01" [(ngModel)]="draft.maximum_score"></label>
            <label class="wide">Instructions<textarea name="instructions" rows="4" maxlength="20000" [(ngModel)]="draft.instructions" required></textarea></label>
            <div class="wide form-actions"><button type="submit" [disabled]="busy()">{{ editingId() ? 'Save draft' : 'Create draft' }}</button>@if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit()">Cancel</button> }</div>
          </form>
          <p class="help">Students can submit a text answer, upload a file (PDF, DOC, DOCX, TXT, JPG, or PNG up to 10 MB), or both. Drafts are not visible to students until published.</p>
        </section>
      }

      <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Authorized classes</p><h2>Assignment list <small>{{ assignments().length }}</small></h2></div>
        <label>Search<input name="search" type="search" [(ngModel)]="search" (ngModelChange)="searchChanged()" placeholder="Search assignment title"></label>
      </div>
        @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
        @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
        @if (!assignments().length && !busy()) { <p class="empty">No assignments are available for your account.</p> }
        @for (item of assignments(); track item.id) {
          <article class="panel assignment-card">
            <div class="panel-heading"><div><p class="eyebrow">{{ item.grade || item.school_class }} · {{ item.section }} · {{ item.subject }}</p><h3>{{ item.title }}</h3></div><span class="status" [attr.data-tone]="item.status === 'published' ? 'ok' : ''">{{ item.status }}</span></div>
            <p>{{ item.instructions }}</p><p class="help">Due {{ item.due_at | date:'medium' }}@if (item.maximum_score) { · Maximum {{ item.maximum_score }} }</p>
            @if (isTeacher()) {
              <div class="card-actions">
                @if (item.status === 'draft') { <button type="button" class="secondary" (click)="edit(item)">Edit</button><button type="button" class="danger" (click)="remove(item)">Delete</button><button type="button" (click)="publish(item)">Publish</button> }
                @if (item.status === 'published') { <button type="button" class="secondary" (click)="loadSubmissions(item)">View submissions</button> }
              </div>
            }
            @if (isStudent()) {
              @if (ownSubmission(item); as submission) {
                <div class="notice success submission-summary">
                  <div>
                    <strong>{{ submission.status }}</strong>@if (submission.score !== null) { · Score {{ submission.score }} }@if (submission.feedback) { · {{ submission.feedback }} }
                    @if (submission.attachment; as attachment) {
                      <div class="submission-attachment-row">
                        <span>Attached file: <strong>{{ attachment.original_name }}</strong>@if (attachment.size_bytes !== null) { ({{ formatFileSize(attachment.size_bytes) }}) }</span>
                        <button type="button" class="secondary" (click)="downloadAttachment(item, submission, 'card')" [disabled]="downloadingSubmissionId() === submission.id">
                          {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download file' }}
                        </button>
                      </div>
                    }
                  </div>
                </div>
              }
              @if (cardFeedback()[item.id]; as feedback) { <p class="notice" [class.error]="feedback.tone === 'error'" [class.success]="feedback.tone === 'success'" [attr.role]="feedback.tone === 'error' ? 'alert' : 'status'">{{ feedback.message }}</p> }
              @if (item.status === 'published' && !isGraded(item)) {
                <form class="form-grid submission-form" (ngSubmit)="submit(item, fileInput)">
                  <label class="wide">Your answer
                    <textarea [name]="'answer-' + item.id" rows="4" [(ngModel)]="answers[item.id]" maxlength="50000" placeholder="Write your answer here, or attach a file below (or both)" [disabled]="submitting()[item.id] ?? false"></textarea>
                  </label>
                  <div class="wide submission-file-box">
                    <label [attr.for]="'attachment-' + item.id">Attach file (optional)
                      <input
                        #fileInput
                        type="file"
                        [id]="'attachment-' + item.id"
                        [name]="'attachment-' + item.id"
                        [accept]="acceptedFileTypes"
                        [disabled]="submitting()[item.id] ?? false"
                        (change)="fileSelected(item.id, $event)"
                      >
                    </label>
                    <p class="help">Allowed file types: PDF, DOC, DOCX, TXT, JPG, PNG · Maximum size: 10 MB. You can submit text, a file, or both.</p>
                    @if (selectedFiles()[item.id]; as selectedFile) {
                      <div class="selected-file-row">
                        <span>Selected file: <strong>{{ selectedFile.name }}</strong> ({{ formatFileSize(selectedFile.size) }})</span>
                        <button type="button" class="secondary" (click)="clearSelectedFile(item.id, fileInput)" [disabled]="submitting()[item.id] ?? false">Remove file</button>
                      </div>
                    }
                    @if (submitting()[item.id]) {
                      <div class="upload-progress" role="progressbar" aria-label="Submission upload progress" aria-valuemin="0" aria-valuemax="100" [attr.aria-valuenow]="uploadProgress()[item.id] ?? 0">
                        <div class="upload-progress-head">
                          <span>{{ selectedFiles()[item.id] ? 'Uploading submission…' : 'Submitting answer…' }}</span>
                          <strong>{{ uploadProgress()[item.id] ?? 0 }}%</strong>
                        </div>
                        <div class="upload-progress-track"><span class="upload-progress-bar" [style.width.%]="uploadProgress()[item.id] ?? 0"></span></div>
                      </div>
                    }
                  </div>
                  <div class="wide form-actions">
                    <button type="submit" [disabled]="submitting()[item.id] ?? false">{{ submitting()[item.id] ? 'Submitting…' : 'Submit answer' }}</button>
                  </div>
                </form>
              }
            }
            @if (isDirector() && item.submissions?.length) {
              <div class="director-submissions">
                <p class="help"><strong>Submissions ({{ item.submissions?.length }})</strong></p>
                @for (submission of item.submissions ?? []; track submission.id) {
                  <div class="submission-attachment-row">
                    <span>{{ submission.student.name }} ({{ submission.student.registration_number }}) · {{ submission.status }}@if (submission.attachment) { · {{ submission.attachment.original_name }} }</span>
                    @if (submission.attachment) {
                      <button type="button" class="secondary" (click)="downloadAttachment(item, submission, 'page')" [disabled]="downloadingSubmissionId() === submission.id">
                        {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download attachment' }}
                      </button>
                    }
                  </div>
                }
              </div>
            }
            @if (isParent()) { @for (submission of item.submissions ?? []; track submission.id) { <p class="help">{{ submission.student.name }}: {{ submission.status }}@if (submission.attachment) { · File: {{ submission.attachment.original_name }} }@if (submission.score !== null) { · Score {{ submission.score }} }@if (submission.feedback) { · {{ submission.feedback }} }</p> } }
          </article>
        }
      </section>

      @if (selectedForGrading(); as selected) { <section class="panel"><h2>Submissions · {{ selected.title }}</h2>
        @if (gradingError()) { <p class="notice error" role="alert">{{ gradingError() }}</p> }
        @if (gradingNotice()) { <p class="notice success" role="status">{{ gradingNotice() }}</p> }
        @if (!submissions().length) { <p class="empty">No submissions have been received.</p> }
        @for (submission of submissions(); track submission.id) { <article class="panel submission-card"><h3>{{ submission.student.name }} · {{ submission.student.registration_number }}</h3>
          @if (submission.answer) { <p>{{ submission.answer }}</p> } @else { <p class="help">No written text provided — review the attached file below.</p> }
          @if (submission.attachment; as attachment) {
            <div class="submission-attachment-row">
              <span>Attachment: <strong>{{ attachment.original_name }}</strong>@if (attachment.size_bytes !== null) { ({{ formatFileSize(attachment.size_bytes) }}) }</span>
              <button type="button" class="secondary" (click)="downloadAttachment(selected, submission, 'grading')" [disabled]="downloadingSubmissionId() === submission.id">
                {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download attachment' }}
              </button>
            </div>
          }
          <p class="help">{{ submission.submitted_at | date:'medium' }} · {{ submission.status }}</p>
          <form class="form-grid" (ngSubmit)="grade(selected, submission)"><label>Score<input type="number" min="0" step="0.01" [name]="'score-' + submission.id" [(ngModel)]="grades[submission.id].score"></label><label class="wide">Feedback<textarea rows="2" [name]="'feedback-' + submission.id" [(ngModel)]="grades[submission.id].feedback"></textarea></label><button type="submit">Save feedback</button></form>
        </article> }
      </section> }
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class AssignmentWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly api = inject(AssignmentApiService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly acceptedFileTypes = '.pdf,.doc,.docx,.txt,.jpg,.jpeg,.png';
  readonly assignments = signal<AssignmentView[]>([]);
  readonly teachingAssignments = signal<AssessmentAssignment[]>([]);
  readonly submissions = signal<AssignmentSubmissionView[]>([]);
  readonly selectedForGrading = signal<AssignmentView | null>(null);
  readonly editingId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly formError = signal<string | null>(null);
  readonly formNotice = signal<string | null>(null);
  readonly gradingError = signal<string | null>(null);
  readonly gradingNotice = signal<string | null>(null);
  readonly cardFeedback = signal<Record<number, { tone: 'success' | 'error'; message: string }>>({});
  readonly selectedFiles = signal<Record<number, File | null>>({});
  readonly submitting = signal<Record<number, boolean>>({});
  readonly uploadProgress = signal<Record<number, number>>({});
  readonly downloadingSubmissionId = signal<number | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  private pendingDialogAction: (() => void) | null = null;
  answers: Record<number, string> = {};
  grades: Record<number, { score: number | null; feedback: string }> = {};
  search = '';
  private searchTimer: ReturnType<typeof setTimeout> | null = null;
  draft = this.emptyDraft();

  constructor() {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Assignments are not available for the Record Officer role.');
      return;
    }
    this.load();
    if (this.isTeacher()) {
      this.assessmentsApi.options().subscribe({
        next: (response) => this.teachingAssignments.set(response.data.assignments),
        error: (error: unknown) => this.fail(error),
      });
    }
  }

  load(): void {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Assignments are not available for the Record Officer role.');
      return;
    }
    this.busy.set(true);
    this.api.index({ search: this.search || undefined }).subscribe({
      next: (response) => { this.assignments.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  key(item: AssessmentAssignment): string { return `${item.teacher_assignment_id}`; }

  selectedTeachingAssignment(): AssessmentAssignment | undefined {
    return this.teachingAssignments().find((item) => this.key(item) === this.draft.assignmentKey);
  }

  save(): void {
    const assigned = this.selectedTeachingAssignment();
    if (!assigned) return;
    const payload: AssignmentPayload = {
      academic_year_id: assigned.academic_year_id,
      term_id: this.draft.term_id,
      class_subject_id: assigned.class_subject_id,
      teacher_assignment_id: assigned.teacher_assignment_id,
      title: this.draft.title,
      instructions: this.draft.instructions,
      due_at: new Date(this.draft.due_at).toISOString(),
      maximum_score: this.draft.maximum_score === null || this.draft.maximum_score === '' ? null : Number(this.draft.maximum_score),
    };
    this.busy.set(true);
    this.formError.set(null);
    this.formNotice.set(null);
    const request = this.editingId() ? this.api.update(this.editingId() as number, payload) : this.api.create(payload);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.formNotice.set('Assignment draft saved.');
        this.cancelEdit();
        this.load();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.formError.set(this.extractErrorMessage(error));
      },
    });
  }

  edit(item: AssignmentView): void {
    this.editingId.set(item.id);
    this.formError.set(null);
    this.formNotice.set(null);
    this.draft = {
      assignmentKey: String(item.teacher_assignment_id),
      term_id: item.term_id,
      title: item.title,
      instructions: item.instructions,
      due_at: item.due_at.slice(0, 16),
      maximum_score: item.maximum_score === null ? '' : Number(item.maximum_score),
    };
  }

  cancelEdit(): void { this.editingId.set(null); this.draft = this.emptyDraft(); }

  publish(item: AssignmentView): void {
    this.activeDialog.set({
      eyebrow: 'Confirm publication',
      title: `Publish “${item.title}”?`,
      message: 'Once published, enrolled students and linked parents will be able to see this assignment.',
      confirmLabel: 'Publish assignment',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.error.set(null);
      this.notice.set(null);
      this.api.publish(item.id).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.notice.set('Assignment published.');
          this.load();
        },
        error: (error: unknown) => {
          this.closeDialog();
          this.fail(error);
        },
      });
    };
  }

  remove(item: AssignmentView): void {
    this.activeDialog.set({
      eyebrow: 'Confirm deletion',
      title: `Delete draft “${item.title}”?`,
      message: 'This draft assignment will be permanently removed.',
      confirmLabel: 'Delete draft',
      tone: 'danger',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.error.set(null);
      this.notice.set(null);
      this.api.remove(item.id).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.notice.set('Draft deleted.');
          this.load();
        },
        error: (error: unknown) => {
          this.closeDialog();
          this.fail(error);
        },
      });
    };
  }

  confirmDialogAction(_note: string | null): void {
    const action = this.pendingDialogAction;
    if (action) action();
  }

  closeDialog(): void {
    this.activeDialog.set(null);
    this.pendingDialogAction = null;
  }

  fileSelected(assignmentId: number, event: Event): void {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0] ?? null;
    if (!file) {
      this.selectedFiles.update((prev) => ({ ...prev, [assignmentId]: null }));
      return;
    }

    const validationError = this.validateAttachment(file);
    if (validationError) {
      if (input) input.value = '';
      this.selectedFiles.update((prev) => ({ ...prev, [assignmentId]: null }));
      this.cardFeedback.update((prev) => ({ ...prev, [assignmentId]: { tone: 'error', message: validationError } }));
      return;
    }

    this.selectedFiles.update((prev) => ({ ...prev, [assignmentId]: file }));
    this.cardFeedback.update((prev) => {
      const next = { ...prev };
      delete next[assignmentId];
      return next;
    });
  }

  clearSelectedFile(assignmentId: number, fileInput?: HTMLInputElement): void {
    this.selectedFiles.update((prev) => ({ ...prev, [assignmentId]: null }));
    if (fileInput) fileInput.value = '';
  }

  submit(item: AssignmentView, fileInput?: HTMLInputElement): void {
    const answer = this.answers[item.id]?.trim() ?? '';
    const attachment = this.selectedFiles()[item.id] ?? null;
    if (!answer && !attachment) {
      this.cardFeedback.update((prev) => ({
        ...prev,
        [item.id]: { tone: 'error', message: 'Enter a text answer or attach a file before submitting.' },
      }));
      return;
    }
    if (attachment) {
      const validationError = this.validateAttachment(attachment);
      if (validationError) {
        this.cardFeedback.update((prev) => ({ ...prev, [item.id]: { tone: 'error', message: validationError } }));
        return;
      }
    }

    this.submitting.update((prev) => ({ ...prev, [item.id]: true }));
    this.uploadProgress.update((prev) => ({ ...prev, [item.id]: 0 }));
    this.cardFeedback.update((prev) => {
      const next = { ...prev };
      delete next[item.id];
      return next;
    });

    this.api.submit(item.id, answer, attachment).subscribe({
      next: (event) => {
        if (event.type === HttpEventType.UploadProgress) {
          const percent = event.total ? Math.min(99, Math.round((event.loaded / event.total) * 100)) : 50;
          this.uploadProgress.update((prev) => ({ ...prev, [item.id]: percent }));
          return;
        }
        if (event.type === HttpEventType.Response) {
          this.uploadProgress.update((prev) => ({ ...prev, [item.id]: 100 }));
          this.submitting.update((prev) => ({ ...prev, [item.id]: false }));
          const message = attachment
            ? (answer ? 'Answer and file uploaded successfully.' : 'File submitted successfully.')
            : 'Answer submitted.';
          this.cardFeedback.update((prev) => ({ ...prev, [item.id]: { tone: 'success', message } }));
          this.answers[item.id] = '';
          this.clearSelectedFile(item.id, fileInput);
          this.load();
        }
      },
      error: (error: unknown) => {
        this.submitting.update((prev) => ({ ...prev, [item.id]: false }));
        this.uploadProgress.update((prev) => ({ ...prev, [item.id]: 0 }));
        this.cardFeedback.update((prev) => ({ ...prev, [item.id]: { tone: 'error', message: this.extractErrorMessage(error) } }));
      },
    });
  }

  downloadAttachment(
    assignment: AssignmentView,
    submission: AssignmentSubmissionView,
    target: 'card' | 'grading' | 'page',
  ): void {
    const attachment = submission.attachment;
    if (!attachment) return;
    this.downloadingSubmissionId.set(submission.id);
    if (target === 'grading') this.gradingError.set(null);
    if (target === 'page') this.error.set(null);

    this.api.downloadAttachment(assignment.id, submission.id).subscribe({
      next: (blob) => {
        const objectUrl = URL.createObjectURL(blob);
        const link = window.document.createElement('a');
        link.href = objectUrl;
        link.download = attachment.original_name;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        this.downloadingSubmissionId.set(null);
      },
      error: (error: unknown) => {
        this.downloadingSubmissionId.set(null);
        const message = this.extractErrorMessage(error);
        if (target === 'grading') {
          this.gradingError.set(message);
        } else if (target === 'card') {
          this.cardFeedback.update((prev) => ({ ...prev, [assignment.id]: { tone: 'error', message } }));
        } else {
          this.error.set(message);
        }
      },
    });
  }

  formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  }

  private validateAttachment(file: File): string | null {
    if (file.size > MAX_ATTACHMENT_BYTES) {
      return 'The attachment must not be larger than 10 MB.';
    }
    const extension = file.name.split('.').pop()?.toLocaleLowerCase() ?? '';
    if (!ALLOWED_EXTENSIONS.includes(extension as (typeof ALLOWED_EXTENSIONS)[number])) {
      return 'Choose a PDF, DOC, DOCX, TXT, JPG, or PNG file.';
    }
    return null;
  }

  ownSubmission(item: AssignmentView): AssignmentSubmissionView | undefined { return item.submissions?.[0]; }
  isGraded(item: AssignmentView): boolean { return this.ownSubmission(item)?.status === 'graded'; }

  loadSubmissions(item: AssignmentView): void {
    this.selectedForGrading.set(item);
    this.gradingError.set(null);
    this.gradingNotice.set(null);
    this.api.submissions(item.id).subscribe({
      next: (response) => {
        this.submissions.set(response.data);
        this.grades = Object.fromEntries(response.data.map((submission) => [submission.id, {
          score: submission.score === null ? null : Number(submission.score),
          feedback: submission.feedback ?? '',
        }]));
      },
      error: (error: unknown) => this.gradingError.set(this.extractErrorMessage(error)),
    });
  }

  grade(item: AssignmentView, submission: AssignmentSubmissionView): void {
    const grade = this.grades[submission.id];
    this.gradingError.set(null);
    this.gradingNotice.set(null);
    this.api.grade(item.id, submission.id, grade.score, grade.feedback || null).subscribe({
      next: () => {
        this.gradingNotice.set('Feedback saved.');
        this.loadSubmissions(item);
        this.load();
      },
      error: (error: unknown) => this.gradingError.set(this.extractErrorMessage(error)),
    });
  }

  searchChanged(): void {
    if (this.searchTimer) clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.load(), 250);
  }

  private emptyDraft(): { assignmentKey: string; term_id: number | null; title: string; instructions: string; due_at: string; maximum_score: number | '' } {
    const date = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().slice(0, 16);
    return { assignmentKey: '', term_id: null, title: '', instructions: '', due_at: date, maximum_score: '' };
  }

  private isDeniedRecordOfficer(): boolean {
    return this.hasRole('record_officer')
      && !this.isTeacher()
      && !this.hasRole('director')
      && !this.isStudent()
      && !this.isParent();
  }
  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.extractErrorMessage(error));
  }

  private extractErrorMessage(error: unknown): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? 'The assignment request could not be completed.';
  }
}
