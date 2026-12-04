import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { ExamScheduleApiService, ExamSchedulePayload, ExamScheduleView } from './exam-schedule-api.service';

@Component({
  selector: 'app-exam-schedule-workspace',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School operations</p><h1>Exam schedule</h1></div><button type="button" class="secondary" (click)="load()" [disabled]="busy()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (busy()) { <p role="status">Loading exam schedule…</p> }
      @if (canManage() || canReview()) { <section class="panel filters">@if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label>School<select name="school" [(ngModel)]="schoolId" (ngModelChange)="schoolChanged()"><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
        @if (canManage() && options(); as setup) {
          <form class="form-grid" (ngSubmit)="save(setup)">
            <label>Academic year<select name="year" [(ngModel)]="draft.academic_year_id" (ngModelChange)="yearChanged()" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label>
            <label>Term<select name="term" [(ngModel)]="draft.term_id"><option [ngValue]="null">Whole year</option>@for (term of selectedYear(setup)?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label>
            <label>Class / section / subject<select name="classSubject" [(ngModel)]="draft.class_subject_id" (ngModelChange)="classSubjectChanged(setup)" required><option [ngValue]="null">Choose class and subject</option>@for (item of classSubjects(setup); track item.id) { <option [ngValue]="item.id">{{ classLabel(setup, item.section.school_class_id) }} / {{ item.section.name }} · {{ item.subject.name }}</option> }</select></label>
            <label>Assigned teacher<select name="teacher" [(ngModel)]="draft.teacher_id" required><option [ngValue]="null">Choose teacher</option>@for (assignment of selectedClassSubject(setup)?.teacher_assignments ?? []; track assignment.id) { @if (assignment.teacher.status === 'active') { <option [ngValue]="assignment.teacher_id">{{ assignment.teacher.first_name }} {{ assignment.teacher.last_name }}</option> } }</select></label>
            <label>Exam title<input name="title" [(ngModel)]="draft.title" maxlength="180" required></label>
            <label>Exam date<input name="exam_date" type="date" [(ngModel)]="draft.exam_date" required></label>
            <label>Starts at<input name="starts_at" type="time" [(ngModel)]="draft.starts_at" required></label>
            <label>Ends at<input name="ends_at" type="time" [(ngModel)]="draft.ends_at" required></label>
            <label>Room<input name="room" [(ngModel)]="draft.room" maxlength="100"></label>
            <div class="wide form-actions"><button type="submit" [disabled]="busy() || !schoolId">{{ editingId() ? 'Save changes' : 'Save draft' }}</button>@if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit()">Cancel</button> }</div>
          </form>
        }
      </section> }
      <section class="panel"><h2>Authorized exams <small>{{ entries().length }}</small></h2>
        @if (!entries().length && !busy()) { <p class="empty">No exams are available for your authorized classes or schools.</p> }
        <div class="table-wrap"><table><thead><tr><th>Exam</th><th>Date / time</th><th>Grade / class / section</th><th>Subject</th><th>Teacher</th><th>Room</th><th>Status</th><th>Actions</th></tr></thead><tbody>
          @for (entry of entries(); track entry.id) { <tr><td>{{ entry.title }}<small>{{ entry.term ?? entry.academic_year }}</small></td><td>{{ entry.exam_date }} · {{ entry.starts_at }}–{{ entry.ends_at }}</td><td>{{ entry.grade }} / {{ entry.school_class }} / {{ entry.section }}</td><td>{{ entry.subject }}</td><td>{{ entry.teacher?.name ?? '—' }}</td><td>{{ entry.room ?? '—' }}</td><td><span class="badge" [attr.data-tone]="entry.status === 'approved' ? 'ok' : entry.status === 'rejected' ? 'bad' : entry.status === 'pending' ? 'warn' : ''">{{ entry.status }}</span>@if (entry.review_note) { <small>{{ entry.review_note }}</small> }</td><td>
            @if (canManage() && ['draft', 'rejected'].includes(entry.status)) { <div class="table-actions"><button type="button" class="secondary" (click)="edit(entry)">Edit</button><button type="button" (click)="submit(entry)">Submit</button></div> }
            @else if (canReview() && entry.status === 'pending') { <div class="table-actions"><button type="button" (click)="review(entry, 'approved')">Approve</button><button type="button" class="danger" (click)="review(entry, 'rejected')">Reject</button></div> }
            @else { <span>—</span> }
          </td></tr> }
        </tbody></table></div>
      </section>
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class ExamScheduleWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly api = inject(ExamScheduleApiService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly canManage = computed(() => this.hasRole('record_officer'));
  readonly canReview = computed(() => this.hasRole('director'));
  readonly entries = signal<ExamScheduleView[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly editingId = signal<number | null>(null);
  schoolId: number | null = this.schools()[0]?.id ?? null;
  draft = this.emptyDraft();

  constructor() { if (this.canManage() && this.schoolId) this.schoolChanged(); else this.load(); }

  load(): void {
    this.busy.set(true);
    this.error.set(null);
    this.api.index({ school_id: this.canManage() || this.canReview() ? this.schoolId ?? undefined : undefined }).subscribe({
      next: (response) => { this.entries.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  schoolChanged(): void {
    this.options.set(null);
    this.draft = this.emptyDraft();
    if (!this.schoolId) { this.entries.set([]); return; }
    if (this.canManage()) this.studentsApi.academicOptions(this.schoolId).subscribe({ next: ({ data }) => this.options.set(data), error: (error: unknown) => this.fail(error) });
    this.load();
  }

  save(setup: AcademicOptions): void {
    const classSubject = this.selectedClassSubject(setup);
    const assignment = classSubject?.teacher_assignments.find((item) => item.teacher_id === this.draft.teacher_id && item.teacher.status === 'active');
    if (!this.schoolId || !this.draft.academic_year_id || !classSubject || !assignment || !this.draft.exam_date) return;
    const schoolClass = setup.classes.find((item) => item.id === classSubject.section.school_class_id);
    if (!schoolClass) return;
    const payload: ExamSchedulePayload = {
      school_id: this.schoolId, academic_year_id: this.draft.academic_year_id, term_id: this.draft.term_id,
      school_class_id: schoolClass.id, section_id: classSubject.section_id, subject_id: classSubject.subject_id,
      teacher_id: assignment.teacher_id, title: this.draft.title.trim(), exam_date: this.draft.exam_date,
      starts_at: this.draft.starts_at, ends_at: this.draft.ends_at, room: this.draft.room.trim() || null,
    };
    this.busy.set(true); this.error.set(null);
    const id = this.editingId();
    (id ? this.api.update(id, payload) : this.api.create(payload)).subscribe({
      next: () => { this.notice.set(id ? 'Exam schedule updated.' : 'Exam schedule draft created.'); this.cancelEdit(); this.load(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  submit(entry: ExamScheduleView): void { this.busy.set(true); this.api.submit(entry.id).subscribe({ next: () => { this.notice.set('Exam schedule submitted for Director review.'); this.load(); }, error: (error: unknown) => this.fail(error) }); }
  review(entry: ExamScheduleView, decision: 'approved' | 'rejected'): void {
    const reviewNote = window.prompt(decision === 'rejected' ? 'Reason for rejection:' : 'Review note (optional):');
    if (reviewNote === null) return;
    this.busy.set(true); this.api.review(entry.id, decision, reviewNote || null).subscribe({ next: () => { this.notice.set(`Exam schedule ${decision}.`); this.load(); }, error: (error: unknown) => this.fail(error) });
  }
  edit(entry: ExamScheduleView): void { this.editingId.set(entry.id); this.draft = { academic_year_id: entry.academic_year_id, term_id: entry.term_id, class_subject_id: this.options()?.class_subjects.find((item) => item.section_id === entry.section_id && item.subject_id === entry.subject_id)?.id ?? null, teacher_id: entry.teacher_id, title: entry.title, exam_date: entry.exam_date, starts_at: entry.starts_at, ends_at: entry.ends_at, room: entry.room ?? '' }; }
  cancelEdit(): void { this.editingId.set(null); this.draft = this.emptyDraft(); }
  yearChanged(): void { this.draft.term_id = null; if (!this.classSubjects(this.options()).some((item) => item.id === this.draft.class_subject_id)) { this.draft.class_subject_id = null; this.draft.teacher_id = null; } }
  classSubjectChanged(setup: AcademicOptions): void { this.draft.teacher_id = this.selectedClassSubject(setup)?.teacher_assignments.find((assignment) => assignment.teacher.status === 'active')?.teacher_id ?? null; }
  classSubjects(setup: AcademicOptions | null): AcademicOptions['class_subjects'] { return (setup?.class_subjects ?? []).filter((item) => setup?.classes.some((schoolClass) => schoolClass.id === item.section.school_class_id && schoolClass.academic_year_id === this.draft.academic_year_id)); }
  selectedClassSubject(setup: AcademicOptions): AcademicOptions['class_subjects'][number] | undefined { return setup.class_subjects.find((item) => item.id === this.draft.class_subject_id); }
  selectedYear(setup: AcademicOptions): AcademicOptions['academic_years'][number] | undefined { return setup.academic_years.find((item) => item.id === this.draft.academic_year_id); }
  classLabel(setup: AcademicOptions, id: number): string { const item = setup.classes.find((schoolClass) => schoolClass.id === id); return item ? `${item.grade_level.name} · ${item.name}` : 'Class'; }

  private emptyDraft(): { academic_year_id: number | null; term_id: number | null; class_subject_id: number | null; teacher_id: number | null; title: string; exam_date: string; starts_at: string; ends_at: string; room: string } { return { academic_year_id: null, term_id: null, class_subject_id: null, teacher_id: null, title: '', exam_date: '', starts_at: '08:00', ends_at: '09:00', room: '' }; }
  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }
  private fail(error: unknown): void { this.busy.set(false); const response = error as HttpErrorResponse; const errors = response.error?.errors as Record<string, string[]> | undefined; this.error.set(errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'The exam schedule request could not be completed.'); }
}
