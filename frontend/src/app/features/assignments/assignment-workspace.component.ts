import { HttpErrorResponse } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AssignmentApiService, AssignmentPayload, AssignmentSubmissionView, AssignmentView } from './assignment-api.service';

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
          <p class="help">Assignment answers are submitted as text. Drafts are not visible to students until published.</p>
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
              @if (ownSubmission(item); as submission) { <p class="notice success">{{ submission.status }}@if (submission.score !== null) { · Score {{ submission.score }} }@if (submission.feedback) { · {{ submission.feedback }} }</p> }
              @if (cardFeedback()[item.id]; as feedback) { <p class="notice" [class.error]="feedback.tone === 'error'" [class.success]="feedback.tone === 'success'" [attr.role]="feedback.tone === 'error' ? 'alert' : 'status'">{{ feedback.message }}</p> }
              @if (item.status === 'published' && !isGraded(item)) { <form class="form-grid" (ngSubmit)="submit(item)"><label class="wide">Your answer<textarea [name]="'answer-' + item.id" rows="4" [(ngModel)]="answers[item.id]" maxlength="50000" required></textarea></label><button type="submit">Submit answer</button></form> }
            }
            @if (isParent()) { @for (submission of item.submissions ?? []; track submission.id) { <p class="help">{{ submission.student.name }}: {{ submission.status }}@if (submission.score !== null) { · Score {{ submission.score }} }@if (submission.feedback) { · {{ submission.feedback }} }</p> } }
          </article>
        }
      </section>

      @if (selectedForGrading(); as selected) { <section class="panel"><h2>Submissions · {{ selected.title }}</h2>
        @if (gradingError()) { <p class="notice error" role="alert">{{ gradingError() }}</p> }
        @if (gradingNotice()) { <p class="notice success" role="status">{{ gradingNotice() }}</p> }
        @if (!submissions().length) { <p class="empty">No submissions have been received.</p> }
        @for (submission of submissions(); track submission.id) { <article class="panel submission-card"><h3>{{ submission.student.name }} · {{ submission.student.registration_number }}</h3><p>{{ submission.answer }}</p><p class="help">{{ submission.submitted_at }} · {{ submission.status }}</p>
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
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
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

  submit(item: AssignmentView): void {
    const answer = this.answers[item.id]?.trim();
    if (!answer) return;
    this.api.submit(item.id, answer).subscribe({
      next: () => {
        this.cardFeedback.update((prev) => ({ ...prev, [item.id]: { tone: 'success', message: 'Answer submitted.' } }));
        this.answers[item.id] = '';
        this.load();
      },
      error: (error: unknown) => {
        this.cardFeedback.update((prev) => ({ ...prev, [item.id]: { tone: 'error', message: this.extractErrorMessage(error) } }));
      },
    });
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
