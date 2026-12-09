import { HttpErrorResponse, HttpEventType } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, HostListener, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import {
  AssignmentApiService,
  AssignmentAttachmentView,
  AssignmentPayload,
  AssignmentSubmissionView,
  AssignmentView,
} from './assignment-api.service';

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
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>
      @if (busy()) { <p role="status">Loading assignments…</p> }

      @if (isTeacher()) {
        <section class="panel"><h2>{{ editingId() ? 'Edit assignment draft' : 'Create an assignment' }}</h2>
          @if (formError()) { <p class="notice error" role="alert">{{ formError() }}</p> }
          @if (formNotice()) { <p class="notice success" role="status">{{ formNotice() }}</p> }
          <form class="form-grid" (ngSubmit)="save(draftFileInput)">
            <label>Assigned class and subject<select name="assignment" [(ngModel)]="draft.assignmentKey" [disabled]="savingDraft()" required><option value="">Choose assignment</option>@for (item of teachingAssignments(); track key(item)) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label>
            @if (selectedTeachingAssignment(); as teaching) { <label>Term<select name="term" [(ngModel)]="draft.term_id" [disabled]="savingDraft()"><option [ngValue]="null">Whole year</option>@for (term of teaching.terms; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label> }
            <label>Title<input name="title" [(ngModel)]="draft.title" maxlength="180" [disabled]="savingDraft()" required></label>
            <label>Due date and time<input name="due_at" type="datetime-local" [(ngModel)]="draft.due_at" [disabled]="savingDraft()" required></label>
            <label>Maximum score (optional)<input name="maximum_score" type="number" min="0.01" step="0.01" [(ngModel)]="draft.maximum_score" [disabled]="savingDraft()"></label>
            <label class="wide">Instructions<textarea name="instructions" rows="4" maxlength="20000" [(ngModel)]="draft.instructions" [disabled]="savingDraft()" required></textarea></label>
            <div class="wide submission-file-box">
              <label for="draft-attachment">Assignment file (optional)
                <input
                  #draftFileInput
                  id="draft-attachment"
                  name="draftAttachment"
                  type="file"
                  [accept]="acceptedFileTypes"
                  [disabled]="savingDraft()"
                  (change)="draftFileSelected($event)"
                >
              </label>
              <p class="help">Allowed file types: PDF, DOC, DOCX, TXT, JPG, PNG · Maximum size: 10 MB. Files are stored privately and shared only after you publish.</p>
              @if (draftSelectedFile(); as selectedFile) {
                <div class="selected-file-row">
                  <span>Selected file: <strong>{{ selectedFile.name }}</strong> ({{ formatFileSize(selectedFile.size) }})</span>
                  <button type="button" class="secondary" (click)="clearDraftFile(draftFileInput)" [disabled]="savingDraft()">Remove selected file</button>
                </div>
              } @else if (existingDraftAttachment(); as existingAttachment) {
                <div class="selected-file-row">
                  <span>
                    Current file: <strong>{{ existingAttachment.original_name }}</strong>
                    @if (existingAttachment.size_bytes !== null) { ({{ formatFileSize(existingAttachment.size_bytes) }}) }
                    @if (removeDraftAttachment()) { · <em>will be removed on save</em> }
                  </span>
                  <button
                    type="button"
                    class="secondary"
                    (click)="toggleRemoveDraftAttachment()"
                    [disabled]="savingDraft()"
                  >
                    {{ removeDraftAttachment() ? 'Keep current file' : 'Remove file' }}
                  </button>
                </div>
              }
              @if (savingDraft()) {
                <div class="upload-progress" role="progressbar" aria-label="Assignment file upload progress" aria-valuemin="0" aria-valuemax="100" [attr.aria-valuenow]="draftUploadProgress()">
                  <div class="upload-progress-head">
                    <span>{{ draftSelectedFile() ? 'Uploading assignment file…' : 'Saving assignment draft…' }}</span>
                    <strong>{{ draftUploadProgress() }}%</strong>
                  </div>
                  <div class="upload-progress-track"><span class="upload-progress-bar" [style.width.%]="draftUploadProgress()"></span></div>
                </div>
              }
            </div>
            <div class="wide form-actions">
              <button type="submit" [disabled]="busy() || savingDraft()">{{ savingDraft() ? 'Saving…' : (editingId() ? 'Save draft' : 'Create draft') }}</button>
              @if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit(draftFileInput)" [disabled]="savingDraft()">Cancel</button> }
            </div>
          </form>
          <p class="help">Assignments remain drafts until you publish them. Drafts are hidden from students and parents until published.</p>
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
            @if (isParent() && linkedChildrenLabel(item); as childLabel) {
              <p class="help"><strong>For child:</strong> {{ childLabel }}</p>
            }
            <p>{{ item.instructions }}</p>
            <p class="help">Due {{ item.due_at | date:'medium' }}@if (item.maximum_score) { · Maximum {{ item.maximum_score }} }@if (item.teacher) { · Teacher: {{ item.teacher }} }</p>
            @if (item.attachment; as assignmentFile) {
              <div class="submission-attachment-row">
                <span>Assignment file: <strong>{{ assignmentFile.original_name }}</strong>@if (assignmentFile.size_bytes !== null) { ({{ formatFileSize(assignmentFile.size_bytes) }}) }</span>
                <button
                  type="button"
                  class="secondary"
                  (click)="downloadAssignmentAttachment(item)"
                  [disabled]="downloadingAssignmentId() === item.id"
                >
                  {{ downloadingAssignmentId() === item.id ? 'Downloading…' : 'Download assignment file' }}
                </button>
              </div>
            }
            @if (!isStudent() && cardFeedback()[item.id]; as feedback) {
              <p class="notice" [class.error]="feedback.tone === 'error'" [class.success]="feedback.tone === 'success'" [attr.role]="feedback.tone === 'error' ? 'alert' : 'status'">{{ feedback.message }}</p>
            }
            @if (isTeacher()) {
              <p class="help"><strong>{{ submissionSummaryText(item) }}</strong></p>
              <div class="card-actions">
                @if (item.status === 'draft') { <button type="button" class="secondary" (click)="edit(item)">Edit</button><button type="button" class="danger" (click)="remove(item)">Delete</button><button type="button" (click)="publish(item)">Publish</button> }
                @if (item.status === 'published') { <button type="button" class="secondary" (click)="loadSubmissions(item, true, true)">{{ selectedForGrading()?.id === item.id ? 'Refresh submissions' : 'View submissions (' + (item.submissions?.length ?? 0) + ')' }}</button> }
              </div>
            }
            @if (isStudent()) {
              @if (ownSubmission(item); as submission) {
                <div class="notice submission-summary" [class.success]="submission.status === 'graded' || submission.status === 'submitted'">
                  <div>
                    <div class="submission-status-line">
                      <strong>Status: {{ statusLabel(submission.status) }}</strong>
                      @if (submission.submitted_at) { · Submitted {{ submission.submitted_at | date:'medium' }} }
                    </div>
                    @if (submission.status === 'graded') {
                      <div class="submission-grade-line">
                        @if (submission.score !== null) {
                          <strong>Grade: {{ submission.score }}@if (item.maximum_score) { / {{ item.maximum_score }} }</strong>
                        } @else {
                          <strong>Graded</strong>
                        }
                        @if (submission.graded_at) { · Graded {{ submission.graded_at | date:'medium' }} }
                        @if (submission.feedback) { <p class="submission-feedback-text">Teacher feedback: {{ submission.feedback }}</p> }
                      </div>
                    } @else if (submission.score !== null || submission.feedback) {
                      <div class="submission-grade-line">
                        @if (submission.score !== null) { <strong>Score: {{ submission.score }}@if (item.maximum_score) { / {{ item.maximum_score }} }</strong> }
                        @if (submission.feedback) { <p class="submission-feedback-text">Teacher feedback: {{ submission.feedback }}</p> }
                      </div>
                    }
                    @if (submission.answer) {
                      <p class="submission-answer-text"><strong>Your submitted answer:</strong> {{ submission.answer }}</p>
                    }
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
              @if (canStudentSubmit(item)) {
                <form class="form-grid submission-form" (ngSubmit)="submit(item, fileInput)">
                  <label class="wide">{{ ownSubmission(item) ? 'Update your answer' : 'Your answer' }}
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
                    <button type="submit" [disabled]="submitting()[item.id] ?? false">{{ submitting()[item.id] ? 'Submitting…' : (ownSubmission(item) ? 'Update submission' : 'Submit answer') }}</button>
                  </div>
                </form>
              } @else if (item.status === 'published' && ownSubmission(item) && !isGraded(item) && isDuePassed(item)) {
                <p class="help">The due date has passed, so your submitted work is locked while awaiting grading.</p>
              }
            }
            @if (isDirector() && item.submissions?.length) {
              <div class="director-submissions">
                <p class="help"><strong>Submissions ({{ item.submissions?.length }})</strong></p>
                @for (submission of item.submissions ?? []; track submission.id) {
                  <div class="submission-attachment-row">
                    <span>{{ submission.student.name }} ({{ submission.student.registration_number }}) · {{ statusLabel(submission.status) }}@if (submission.attachment) { · {{ submission.attachment.original_name }} }</span>
                    @if (submission.attachment) {
                      <button type="button" class="secondary" (click)="downloadAttachment(item, submission, 'page')" [disabled]="downloadingSubmissionId() === submission.id">
                        {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download attachment' }}
                      </button>
                    }
                  </div>
                }
              </div>
            }
            @if (isParent()) {
              @if (item.submissions?.length) {
                @for (submission of item.submissions ?? []; track submission.id) {
                  <div class="submission-attachment-row">
                    <span>
                      <strong>{{ submission.student.name }}</strong>: {{ statusLabel(submission.status) }}
                      @if (submission.attachment) { · Submitted file: {{ submission.attachment.original_name }} }
                      @if (submission.score !== null) { · Grade {{ submission.score }}@if (item.maximum_score) { / {{ item.maximum_score }} } }
                      @if (submission.feedback) { · {{ submission.feedback }} }
                    </span>
                    @if (submission.attachment) {
                      <button type="button" class="secondary" (click)="downloadAttachment(item, submission, 'card')" [disabled]="downloadingSubmissionId() === submission.id">
                        {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download submission' }}
                      </button>
                    }
                  </div>
                }
              } @else {
                <p class="help">No student submission recorded yet.</p>
              }
            }
          </article>
        }
      </section>

      @if (isTeacher() && selectedForGrading(); as selected) {
        <section class="panel" id="teacher-submissions-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Student work & grading</p>
              <h2>Submissions · {{ selected.title }}</h2>
              <p class="submission-panel-subtitle">
                {{ selected.grade || selected.school_class }} · {{ selected.section }} · {{ selected.subject }} · Due {{ selected.due_at | date:'medium' }}
              </p>
            </div>
            <div class="card-actions">
              <button type="button" class="secondary" (click)="loadSubmissions(selected, true)" [disabled]="submissionsLoading()">{{ submissionsLoading() ? 'Refreshing…' : 'Refresh submissions' }}</button>
              <button type="button" class="secondary" (click)="closeSubmissionsPanel()">Close</button>
            </div>
          </div>
          @if (submissionsLoading()) { <p role="status">Loading student submissions…</p> }
          @if (!activeSubmission() && gradingError()) { <p class="notice error" role="alert">{{ gradingError() }}</p> }
          @if (!activeSubmission() && gradingNotice()) { <p class="notice success" role="status">{{ gradingNotice() }}</p> }
          @if (!submissionsLoading() && !submissions().length && !gradingError()) {
            <p class="empty">No submissions have been received for this assignment yet.</p>
          }
          @if (submissions().length) {
            <div class="submission-compact-list" role="list">
              @for (submission of submissions(); track submission.id) {
                <button
                  type="button"
                  role="listitem"
                  class="submission-compact-card"
                  [id]="'submission-card-' + submission.id"
                  [class.is-late]="isLateSubmission(selected, submission)"
                  (click)="openSubmissionDetail(submission, $event.currentTarget)"
                >
                  <span class="submission-compact-main">
                    <span class="submission-avatar" aria-hidden="true">{{ studentInitials(submission.student.name) }}</span>
                    <span class="submission-compact-identity">
                      <span class="submission-student-row">
                        <strong class="submission-student-name">{{ submission.student.name }}</strong>
                        <span class="submission-student-id">{{ submission.student.registration_number }}</span>
                      </span>
                      <span class="submission-meta-line">
                        <span>Submitted {{ submission.submitted_at | date:'medium' }}</span>
                      </span>
                    </span>
                  </span>
                  <span class="submission-compact-aside">
                    @if (isLateSubmission(selected, submission)) {
                      <span class="status submission-late-badge" data-tone="bad">Late</span>
                    }
                    <span class="status" [attr.data-tone]="submission.status === 'graded' ? 'ok' : 'info'">
                      @if (submission.status === 'graded') {
                        Graded@if (submission.score !== null) { · {{ submission.score }}@if (selected.maximum_score) { / {{ selected.maximum_score }} } }
                      } @else {
                        Pending review
                      }
                    </span>
                    <span class="submission-open-hint" aria-hidden="true">View →</span>
                  </span>
                </button>
              }
            </div>
          }
        </section>

        @if (activeSubmission(); as submission) {
          <div class="submission-modal-backdrop" (click)="onSubmissionBackdropClick($event)">
            <div
              id="submission-detail-modal"
              class="submission-modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="submission-modal-title"
              (keydown)="onSubmissionModalKeydown($event)"
            >
              <div class="submission-modal-header" [class.is-late]="isLateSubmission(selected, submission)">
                <div class="submission-modal-title-group">
                  <p class="eyebrow">{{ selected.grade || selected.school_class }} · {{ selected.section }} · {{ selected.subject }} · {{ selected.title }}</p>
                  <h2 id="submission-modal-title">{{ submission.student.name }}</h2>
                  <div class="submission-modal-student-meta">
                    <span class="submission-student-id">{{ submission.student.registration_number }}</span>
                    @if (isLateSubmission(selected, submission)) {
                      <span class="status submission-late-badge" data-tone="bad">Late</span>
                    } @else {
                      <span class="status" data-tone="ok">On time</span>
                    }
                    <span class="status" [attr.data-tone]="submission.status === 'graded' ? 'ok' : 'info'">
                      {{ submission.status === 'graded' ? 'Graded' : 'Pending review' }}
                    </span>
                  </div>
                </div>
                <div class="submission-modal-header-actions">
                  <button
                    id="submission-modal-close"
                    type="button"
                    class="secondary"
                    aria-label="Close submission detail"
                    (click)="closeSubmissionDetail()"
                  >
                    Close
                  </button>
                </div>
              </div>

              <div class="submission-modal-body">
                @if (gradingError()) { <p class="notice error" role="alert">{{ gradingError() }}</p> }
                @if (gradingNotice()) { <p class="notice success" role="status">{{ gradingNotice() }}</p> }

                <div class="submission-timing-grid">
                  <div class="submission-timing-item">
                    <span class="submission-timing-label">Submitted</span>
                    <span class="submission-timing-value">{{ submission.submitted_at | date:'medium' }}</span>
                  </div>
                  <div class="submission-timing-item">
                    <span class="submission-timing-label">Deadline</span>
                    <span class="submission-timing-value">{{ selected.due_at | date:'medium' }}</span>
                  </div>
                  <div class="submission-timing-item">
                    <span class="submission-timing-label">Timeliness</span>
                    <span class="submission-timing-value">
                      {{ isLateSubmission(selected, submission) ? 'Submitted late (after deadline)' : 'Submitted on time' }}
                    </span>
                  </div>
                </div>

                @if (submission.status === 'graded' || submission.score !== null || submission.feedback) {
                  <section class="submission-existing-grade" aria-label="Existing grade and feedback">
                    <div class="submission-existing-grade-head">
                      <strong>
                        @if (submission.score !== null) {
                          Grade: {{ submission.score }}@if (selected.maximum_score) { / {{ selected.maximum_score }} }
                        } @else {
                          Graded
                        }
                      </strong>
                      @if (submission.graded_at) {
                        <small>Graded {{ submission.graded_at | date:'medium' }}</small>
                      }
                    </div>
                    @if (submission.feedback) {
                      <p class="submission-feedback-text"><strong>Feedback:</strong> {{ submission.feedback }}</p>
                    }
                  </section>
                }

                @if (submission.answer) {
                  <section class="submission-detail-block" aria-label="Submitted text answer">
                    <h3>Submitted answer</h3>
                    <p class="submission-detail-answer">{{ submission.answer }}</p>
                  </section>
                }

                @if (submission.attachment; as attachment) {
                  <section class="submission-file-card" aria-label="Uploaded submission file">
                    <div class="submission-file-info">
                      <span class="submission-file-name">{{ attachment.original_name }}</span>
                      <span class="submission-file-meta">
                        Uploaded file@if (attachment.size_bytes !== null) { · {{ formatFileSize(attachment.size_bytes) }} }
                      </span>
                    </div>
                    <div class="submission-file-actions">
                      <button
                        type="button"
                        class="secondary"
                        (click)="openAttachment(selected, submission)"
                        [disabled]="openingSubmissionId() === submission.id || downloadingSubmissionId() === submission.id"
                      >
                        {{ openingSubmissionId() === submission.id ? 'Opening…' : 'Open' }}
                      </button>
                      <button
                        type="button"
                        class="secondary"
                        (click)="downloadAttachment(selected, submission, 'grading')"
                        [disabled]="downloadingSubmissionId() === submission.id || openingSubmissionId() === submission.id"
                      >
                        {{ downloadingSubmissionId() === submission.id ? 'Downloading…' : 'Download' }}
                      </button>
                    </div>
                  </section>
                }

                <form class="form-grid submission-grade-form" (ngSubmit)="grade(selected, submission)">
                  <h3>{{ submission.status === 'graded' ? 'Update grade & feedback' : 'Grade submission' }}</h3>
                  <label>
                    Score@if (selected.maximum_score) { (0–{{ selected.maximum_score }}) }
                    <input
                      type="number"
                      min="0"
                      [max]="selected.maximum_score ?? null"
                      step="0.01"
                      [name]="'score-' + submission.id"
                      [(ngModel)]="grades[submission.id].score"
                      [disabled]="gradingSubmissionId() === submission.id"
                    >
                  </label>
                  <label class="wide">
                    Feedback
                    <textarea
                      rows="3"
                      [name]="'feedback-' + submission.id"
                      [(ngModel)]="grades[submission.id].feedback"
                      maxlength="10000"
                      [disabled]="gradingSubmissionId() === submission.id"
                      placeholder="Optional written feedback for the student"
                    ></textarea>
                  </label>
                  <div class="wide form-actions">
                    <button type="submit" [disabled]="gradingSubmissionId() === submission.id">
                      {{ gradingSubmissionId() === submission.id ? 'Saving grade…' : (submission.status === 'graded' ? 'Update grade & feedback' : 'Save grade & feedback') }}
                    </button>
                    <button type="button" class="secondary" (click)="closeSubmissionDetail()" [disabled]="gradingSubmissionId() === submission.id">
                      Close
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        }
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './assignment-workspace.component.scss'],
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
  readonly activeSubmissionId = signal<number | null>(null);
  readonly activeSubmission = computed(
    () => this.submissions().find((entry) => entry.id === this.activeSubmissionId()) ?? null,
  );
  readonly editingId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly submissionsLoading = signal(false);
  readonly gradingSubmissionId = signal<number | null>(null);
  readonly openingSubmissionId = signal<number | null>(null);
  private lastSubmissionTrigger: HTMLElement | null = null;
  private lastSubmissionId: number | null = null;
  readonly savingDraft = signal(false);
  readonly draftUploadProgress = signal(0);
  readonly draftSelectedFile = signal<File | null>(null);
  readonly existingDraftAttachment = signal<AssignmentAttachmentView | null>(null);
  readonly removeDraftAttachment = signal(false);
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
  readonly downloadingAssignmentId = signal<number | null>(null);
  readonly downloadingSubmissionId = signal<number | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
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
      next: (response) => {
        this.assignments.set(response.data);
        if (this.isStudent()) {
          for (const item of response.data) {
            const sub = this.ownSubmission(item);
            if (sub && sub.status !== 'graded' && !(item.id in this.answers)) {
              this.answers[item.id] = sub.answer ?? '';
            }
          }
        }
        const openAssignment = this.selectedForGrading();
        if (this.isTeacher() && openAssignment) {
          const freshMatch = response.data.find((item) => item.id === openAssignment.id);
          if (freshMatch) {
            this.loadSubmissions(freshMatch, false, false);
          } else {
            this.closeSubmissionsPanel();
          }
        }
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  key(item: AssessmentAssignment): string { return `${item.teacher_assignment_id}`; }

  selectedTeachingAssignment(): AssessmentAssignment | undefined {
    return this.teachingAssignments().find((item) => this.key(item) === this.draft.assignmentKey);
  }

  linkedChildrenLabel(item: AssignmentView): string | null {
    const children = item.linked_children ?? [];
    if (!children.length) return null;
    return children.map((child) => `${child.name} (${child.registration_number})`).join(', ');
  }

  draftFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0] ?? null;
    if (!file) {
      this.draftSelectedFile.set(null);
      return;
    }

    const validationError = this.validateAttachment(file);
    if (validationError) {
      if (input) input.value = '';
      this.draftSelectedFile.set(null);
      this.formError.set(validationError);
      return;
    }

    this.draftSelectedFile.set(file);
    this.removeDraftAttachment.set(false);
    this.formError.set(null);
  }

  clearDraftFile(fileInput?: HTMLInputElement): void {
    this.draftSelectedFile.set(null);
    if (fileInput) fileInput.value = '';
  }

  toggleRemoveDraftAttachment(): void {
    this.removeDraftAttachment.update((current) => !current);
  }

  save(fileInput?: HTMLInputElement): void {
    const assigned = this.selectedTeachingAssignment();
    if (!assigned) {
      this.formError.set('Choose one of your assigned classes and subjects first.');
      return;
    }
    const attachment = this.draftSelectedFile();
    if (attachment) {
      const validationError = this.validateAttachment(attachment);
      if (validationError) {
        this.formError.set(validationError);
        return;
      }
    }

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

    this.savingDraft.set(true);
    this.draftUploadProgress.set(0);
    this.formError.set(null);
    this.formNotice.set(null);

    const request = this.editingId()
      ? this.api.update(this.editingId() as number, payload, attachment, this.removeDraftAttachment())
      : this.api.create(payload, attachment);

    request.subscribe({
      next: (event) => {
        if (event.type === HttpEventType.UploadProgress) {
          const percent = event.total ? Math.min(99, Math.round((event.loaded / event.total) * 100)) : 50;
          this.draftUploadProgress.set(percent);
          return;
        }
        if (event.type === HttpEventType.Response) {
          this.draftUploadProgress.set(100);
          this.savingDraft.set(false);
          this.formNotice.set(
            attachment ? 'Assignment draft and file saved.' : 'Assignment draft saved.',
          );
          this.cancelEdit(fileInput);
          this.load();
        }
      },
      error: (error: unknown) => {
        this.savingDraft.set(false);
        this.draftUploadProgress.set(0);
        this.formError.set(this.extractErrorMessage(error));
      },
    });
  }

  edit(item: AssignmentView): void {
    this.editingId.set(item.id);
    this.formError.set(null);
    this.formNotice.set(null);
    this.draftSelectedFile.set(null);
    this.existingDraftAttachment.set(item.attachment ?? null);
    this.removeDraftAttachment.set(false);
    this.draft = {
      assignmentKey: String(item.teacher_assignment_id),
      term_id: item.term_id,
      title: item.title,
      instructions: item.instructions,
      due_at: item.due_at.slice(0, 16),
      maximum_score: item.maximum_score === null ? '' : Number(item.maximum_score),
    };
  }

  cancelEdit(fileInput?: HTMLInputElement): void {
    this.editingId.set(null);
    this.draft = this.emptyDraft();
    this.draftSelectedFile.set(null);
    this.existingDraftAttachment.set(null);
    this.removeDraftAttachment.set(false);
    this.draftUploadProgress.set(0);
    if (fileInput) fileInput.value = '';
  }

  publish(item: AssignmentView): void {
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm publication',
      title: `Publish “${item.title}”?`,
      message: 'Once published, enrolled students and linked parents will be able to see this assignment.',
      confirmLabel: 'Publish assignment',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.dialogError.set(null);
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
          const message = this.extractErrorMessage(error);
          this.busy.set(false);
          this.dialogError.set(message);
          this.error.set(message);
        },
      });
    };
  }

  remove(item: AssignmentView): void {
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm deletion',
      title: `Delete draft “${item.title}”?`,
      message: 'This draft assignment will be permanently removed.',
      confirmLabel: 'Delete draft',
      tone: 'danger',
      fallbackFocusSelector: '.page',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.dialogError.set(null);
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
          const message = this.extractErrorMessage(error);
          this.busy.set(false);
          this.dialogError.set(message);
          this.error.set(message);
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
    this.dialogError.set(null);
    this.pendingDialogAction = null;
  }

  downloadAssignmentAttachment(assignment: AssignmentView): void {
    const attachment = assignment.attachment;
    if (!attachment) return;
    this.downloadingAssignmentId.set(assignment.id);
    this.cardFeedback.update((prev) => {
      const next = { ...prev };
      delete next[assignment.id];
      return next;
    });

    this.api.downloadAssignmentAttachment(assignment.id).subscribe({
      next: (blob) => {
        const objectUrl = URL.createObjectURL(blob);
        const link = window.document.createElement('a');
        link.href = objectUrl;
        link.download = attachment.original_name;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        this.downloadingAssignmentId.set(null);
      },
      error: (error: unknown) => {
        this.downloadingAssignmentId.set(null);
        this.cardFeedback.update((prev) => ({
          ...prev,
          [assignment.id]: { tone: 'error', message: this.extractErrorMessage(error) },
        }));
      },
    });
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
          this.answers[item.id] = event.body?.data?.answer ?? answer;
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

  openAttachment(assignment: AssignmentView, submission: AssignmentSubmissionView): void {
    const attachment = submission.attachment;
    if (!attachment) return;
    this.openingSubmissionId.set(submission.id);
    this.gradingError.set(null);

    this.api.downloadAttachment(assignment.id, submission.id, 'inline').subscribe({
      next: (blob) => {
        const typedBlob = attachment.mime_type && blob.type !== attachment.mime_type
          ? new Blob([blob], { type: attachment.mime_type })
          : blob;
        const objectUrl = URL.createObjectURL(typedBlob);
        const openedWindow = typeof window !== 'undefined'
          ? window.open(objectUrl, '_blank', 'noopener,noreferrer')
          : null;
        if (!openedWindow) {
          const link = window.document.createElement('a');
          link.href = objectUrl;
          link.download = attachment.original_name;
          link.click();
        }
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60000);
        this.openingSubmissionId.set(null);
      },
      error: (error: unknown) => {
        this.openingSubmissionId.set(null);
        this.gradingError.set(this.extractErrorMessage(error));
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
  isDuePassed(item: AssignmentView): boolean { return Boolean(item.due_at) && Date.parse(item.due_at) < Date.now(); }
  canStudentSubmit(item: AssignmentView): boolean {
    if (item.status !== 'published' || this.isGraded(item)) return false;
    return !(this.ownSubmission(item) !== undefined && this.isDuePassed(item));
  }

  statusLabel(status: string): string {
    return status ? status.charAt(0).toUpperCase() + status.slice(1) : status;
  }

  isLateSubmission(assignment: AssignmentView, submission: AssignmentSubmissionView): boolean {
    if (typeof submission.is_late === 'boolean') {
      return submission.is_late;
    }
    const submittedMs = Date.parse(submission.submitted_at);
    const dueMs = Date.parse(assignment.due_at);
    if (Number.isFinite(submittedMs) && Number.isFinite(dueMs)) {
      return submittedMs > dueMs;
    }
    return submission.status === 'late';
  }

  studentInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'ST';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
  }

  openSubmissionDetail(submission: AssignmentSubmissionView, trigger?: EventTarget | null): void {
    this.lastSubmissionTrigger = trigger instanceof HTMLElement ? trigger : null;
    this.lastSubmissionId = submission.id;
    this.gradingError.set(null);
    this.gradingNotice.set(null);
    this.activeSubmissionId.set(submission.id);
    if (typeof document !== 'undefined') {
      setTimeout(() => document.getElementById('submission-modal-close')?.focus({ preventScroll: true }), 0);
    }
  }

  closeSubmissionDetail(): void {
    const closedId = this.activeSubmissionId() ?? this.lastSubmissionId;
    if (closedId === null) return;
    this.activeSubmissionId.set(null);
    this.gradingError.set(null);
    const trigger = this.lastSubmissionTrigger;
    this.lastSubmissionTrigger = null;
    this.lastSubmissionId = null;
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        if (trigger?.isConnected) {
          trigger.focus({ preventScroll: true });
        } else {
          document.getElementById(`submission-card-${closedId}`)?.focus({ preventScroll: true });
        }
      }, 0);
    }
  }

  onSubmissionBackdropClick(event: MouseEvent): void {
    if (event.target === event.currentTarget && this.gradingSubmissionId() === null) {
      this.closeSubmissionDetail();
    }
  }

  onSubmissionModalKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab') return;
    const modal = event.currentTarget as HTMLElement | null;
    if (!modal) return;
    const focusables = Array.from(
      modal.querySelectorAll<HTMLElement>(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ).filter((el) => el.offsetParent !== null || el.getClientRects().length > 0);
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus({ preventScroll: true });
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus({ preventScroll: true });
    }
  }

  @HostListener('document:keydown.escape')
  handleEscapeKey(): void {
    if (this.activeSubmission() !== null && this.gradingSubmissionId() === null) {
      this.closeSubmissionDetail();
    }
  }

  submissionSummaryText(item: AssignmentView): string {
    if (item.status === 'draft') {
      return 'Draft — hidden from students and parents until published.';
    }
    const list = item.submissions ?? [];
    if (list.length === 0) {
      return '0 submissions received yet.';
    }
    const gradedCount = list.filter((sub) => sub.status === 'graded').length;
    const pendingCount = list.length - gradedCount;
    return `${list.length} submission${list.length === 1 ? '' : 's'} · ${gradedCount} graded, ${pendingCount} awaiting review`;
  }

  closeSubmissionsPanel(): void {
    this.activeSubmissionId.set(null);
    this.lastSubmissionTrigger = null;
    this.selectedForGrading.set(null);
    this.submissions.set([]);
    this.gradingError.set(null);
    this.gradingNotice.set(null);
  }

  loadSubmissions(item: AssignmentView, clearFeedback = true, scrollIntoView = false): void {
    const isDifferentAssignment = this.selectedForGrading()?.id !== item.id;
    if (isDifferentAssignment) {
      this.activeSubmissionId.set(null);
      this.lastSubmissionTrigger = null;
      this.submissions.set([]);
    }
    this.selectedForGrading.set(item);
    this.submissionsLoading.set(true);
    if (clearFeedback) {
      this.gradingError.set(null);
      this.gradingNotice.set(null);
    }
    if (scrollIntoView && typeof document !== 'undefined') {
      setTimeout(() => document.getElementById('teacher-submissions-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 40);
    }
    this.api.submissions(item.id).subscribe({
      next: (response) => {
        if (this.selectedForGrading()?.id !== item.id) return;
        this.submissionsLoading.set(false);
        this.submissions.set(response.data);
        if (this.activeSubmissionId() !== null && !response.data.some((entry) => entry.id === this.activeSubmissionId())) {
          this.activeSubmissionId.set(null);
        }
        this.grades = Object.fromEntries(response.data.map((submission) => [submission.id, {
          score: submission.score === null ? null : Number(submission.score),
          feedback: submission.feedback ?? '',
        }]));
      },
      error: (error: unknown) => {
        if (this.selectedForGrading()?.id !== item.id) return;
        this.submissionsLoading.set(false);
        this.gradingError.set(this.extractErrorMessage(error));
      },
    });
  }

  grade(item: AssignmentView, submission: AssignmentSubmissionView): void {
    const grade = this.grades[submission.id];
    const score = grade?.score === undefined || grade?.score === null || String(grade.score).trim() === ''
      ? null
      : Number(grade.score);
    const feedback = (grade?.feedback ?? '').trim() || null;

    this.gradingError.set(null);
    this.gradingNotice.set(null);

    if (score === null && feedback === null) {
      this.gradingError.set('Enter a score or feedback before saving the grade.');
      return;
    }
    if (score !== null && (!Number.isFinite(score) || score < 0)) {
      this.gradingError.set('Score must be zero or greater.');
      return;
    }
    if (score !== null && item.maximum_score !== null && score > Number(item.maximum_score)) {
      this.gradingError.set(`Score cannot exceed maximum ${item.maximum_score}.`);
      return;
    }

    this.gradingSubmissionId.set(submission.id);
    this.api.grade(item.id, submission.id, score, feedback).subscribe({
      next: (response) => {
        this.gradingSubmissionId.set(null);
        const updated = response?.data;
        if (updated) {
          this.submissions.update((list) => list.map((entry) => (entry.id === updated.id ? updated : entry)));
          this.grades[updated.id] = {
            score: updated.score === null ? null : Number(updated.score),
            feedback: updated.feedback ?? '',
          };
        }
        this.closeSubmissionDetail();
        this.gradingNotice.set(`Grade and feedback saved for ${submission.student.name}.`);
        this.loadSubmissions(item, false, false);
        this.api.index({ search: this.search || undefined }).subscribe({
          next: (listResponse) => this.assignments.set(listResponse.data),
          error: () => { /* list already refreshed on next manual load */ },
        });
      },
      error: (error: unknown) => {
        this.gradingSubmissionId.set(null);
        this.gradingError.set(this.extractErrorMessage(error));
      },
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
