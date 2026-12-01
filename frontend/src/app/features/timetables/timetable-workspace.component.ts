import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { TimetableApiService, TimetablePayload, TimetableView } from './timetable-api.service';

const WEEKDAYS = [
  { value: 1, label: 'Monday' },
  { value: 2, label: 'Tuesday' },
  { value: 3, label: 'Wednesday' },
  { value: 4, label: 'Thursday' },
  { value: 5, label: 'Friday' },
  { value: 6, label: 'Saturday' },
  { value: 7, label: 'Sunday' },
];

@Component({
  selector: 'app-timetable-workspace',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School operations</p><h1>Timetable</h1></div><button type="button" class="secondary" (click)="load()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (busy()) { <p role="status">Loading timetable…</p> }

      @if (isManager()) {
        <section class="panel filters">
          @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label>School<select name="school" [(ngModel)]="schoolId" (ngModelChange)="schoolChanged()"><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          @if (options(); as setup) { <label>Academic year<select name="filterYear" [(ngModel)]="academicYearId" (ngModelChange)="load()"><option [ngValue]="null">All years</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label> }
          <label>Weekday<select name="filterDay" [(ngModel)]="weekdayFilter" (ngModelChange)="load()"><option [ngValue]="null">All days</option>@for (day of weekdays; track day.value) { <option [ngValue]="day.value">{{ day.label }}</option> }</select></label>
        </section>
        @if (isRecordOfficer()) { @if (options(); as setup) {
          <section class="panel"><h2>{{ editingId() ? 'Edit timetable entry' : 'Add timetable entry' }}</h2>
            <form class="form-grid" (ngSubmit)="save()">
              <label>Academic year<select name="year" [(ngModel)]="draft.academic_year_id" (ngModelChange)="yearChanged(setup)" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label>
              <label>Term<select name="term" [(ngModel)]="draft.term_id"><option [ngValue]="null">Whole year</option>@for (term of selectedYear(setup)?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label>
              <label>Class, section and subject<select name="classSubject" [(ngModel)]="draft.class_subject_id" (ngModelChange)="classSubjectChanged(setup)" required><option [ngValue]="null">Choose subject</option>@for (item of classSubjects(setup); track item.id) { <option [ngValue]="item.id">{{ classLabel(setup, item.section.school_class_id) }} / {{ item.section.name }} · {{ item.subject.name }}</option> }</select></label>
              <label>Assigned teacher<select name="teacherAssignment" [(ngModel)]="draft.teacher_assignment_id" required><option [ngValue]="null">Choose teacher</option>@for (assignment of selectedSubject(setup)?.teacher_assignments ?? []; track assignment.id) { @if (assignment.teacher.status === 'active') { <option [ngValue]="assignment.id">{{ assignment.teacher.first_name }} {{ assignment.teacher.last_name }} · {{ assignment.teacher.employee_number }}</option> } }</select></label>
              <label>Weekday<select name="weekday" [(ngModel)]="draft.weekday" required>@for (day of weekdays; track day.value) { <option [ngValue]="day.value">{{ day.label }}</option> }</select></label>
              <label>Period number<input type="number" name="period" min="1" max="20" [(ngModel)]="draft.period_number" required></label>
              <label>Starts at<input type="time" name="starts_at" [(ngModel)]="draft.starts_at" required></label>
              <label>Ends at<input type="time" name="ends_at" [(ngModel)]="draft.ends_at" required></label>
              <div class="wide"><button type="submit" [disabled]="busy() || !schoolId">{{ editingId() ? 'Save changes' : 'Save draft' }}</button>@if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit()">Cancel</button> }</div>
            </form>
          </section>
        } }
      } @else if (isDirector()) {
        <section class="panel filters"><label>School<select name="directorSchool" [(ngModel)]="schoolId" (ngModelChange)="load()"><option [ngValue]="null">All authorized schools</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label></section>
      }

      <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Authorized schedule</p><h2>Weekly entries <small>{{ entries().length }}</small></h2></div></div>
        @if (!entries().length && !busy()) { <p class="empty">No timetable entries are available for this view.</p> }
        <div class="table-wrap"><table><thead><tr><th>Day / Period</th><th>Time</th><th>Grade / Class</th><th>Section</th><th>Subject</th><th>Teacher</th><th>Status</th><th>Actions</th></tr></thead><tbody>
          @for (entry of entries(); track entry.id) { <tr><td>{{ dayName(entry.weekday) }} · {{ entry.period_number }}</td><td>{{ entry.starts_at }}–{{ entry.ends_at }}</td><td>{{ entry.grade }} / {{ entry.school_class }}</td><td>{{ entry.section }}</td><td>{{ entry.subject }}</td><td>{{ entry.teacher.name }}</td><td>{{ entry.status }}{{ entry.review_note ? ' · ' + entry.review_note : '' }}</td><td>
            @if (isRecordOfficer() && ['draft', 'rejected'].includes(entry.status)) { <button type="button" class="secondary" (click)="edit(entry)">Edit</button><button type="button" (click)="submit(entry)">Submit</button> }
            @else if (isDirector() && entry.status === 'pending') { <button type="button" (click)="review(entry, 'approved')">Approve</button><button type="button" class="secondary" (click)="review(entry, 'rejected')">Reject</button> }
            @else { <span>—</span> }
          </td></tr> }
        </tbody></table></div>
      </section>
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class TimetableWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly api = inject(TimetableApiService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isManager = computed(() => this.isRecordOfficer() || this.isDirector());
  readonly entries = signal<TimetableView[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly editingId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly weekdays = WEEKDAYS;
  schoolId: number | null = this.schools()[0]?.id ?? null;
  academicYearId: number | null = null;
  weekdayFilter: number | null = null;
  draft = this.emptyDraft();

  constructor() {
    if (this.schoolId && (this.isRecordOfficer() || this.schools().length === 1)) this.schoolChanged();
    else this.load();
  }

  load(): void {
    this.busy.set(true);
    this.error.set(null);
    this.api.index({ school_id: this.isManager() ? this.schoolId ?? undefined : undefined, academic_year_id: this.academicYearId ?? undefined, weekday: this.weekdayFilter ?? undefined }).subscribe({
      next: (response) => { this.entries.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  schoolChanged(): void {
    this.options.set(null);
    this.academicYearId = null;
    this.draft = this.emptyDraft();
    if (!this.schoolId) return;
    this.studentsApi.academicOptions(this.schoolId).subscribe({
      next: (response) => this.options.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
    this.load();
  }

  save(): void {
    const setup = this.options();
    const subject = setup ? this.selectedSubject(setup) : undefined;
    if (!this.schoolId || !subject || !this.draft.academic_year_id || !this.draft.teacher_assignment_id) return;
    const payload: TimetablePayload = {
      school_id: this.schoolId,
      academic_year_id: this.draft.academic_year_id,
      term_id: this.draft.term_id,
      section_id: subject.section_id,
      class_subject_id: subject.id,
      teacher_assignment_id: this.draft.teacher_assignment_id,
      weekday: this.draft.weekday,
      period_number: this.draft.period_number,
      starts_at: this.draft.starts_at,
      ends_at: this.draft.ends_at,
    };
    const id = this.editingId();
    this.busy.set(true);
    const request = id ? this.api.update(id, payload) : this.api.create(payload);
    request.subscribe({
      next: () => { this.busy.set(false); this.notice.set(id ? 'Timetable entry updated.' : 'Timetable draft created.'); this.cancelEdit(); this.load(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  edit(entry: TimetableView): void {
    this.editingId.set(entry.id);
    this.draft = {
      academic_year_id: entry.academic_year_id,
      term_id: entry.term_id,
      class_subject_id: entry.class_subject_id,
      teacher_assignment_id: entry.teacher_assignment_id,
      weekday: entry.weekday,
      period_number: entry.period_number,
      starts_at: entry.starts_at,
      ends_at: entry.ends_at,
    };
  }

  cancelEdit(): void { this.editingId.set(null); this.draft = this.emptyDraft(); }

  submit(entry: TimetableView): void {
    if (!window.confirm('Submit this timetable entry for director review?')) return;
    this.api.submit(entry.id).subscribe({ next: () => { this.notice.set('Timetable submitted for review.'); this.load(); }, error: (error: unknown) => this.fail(error) });
  }

  review(entry: TimetableView, decision: 'approved' | 'rejected'): void {
    const note = window.prompt(decision === 'rejected' ? 'Reason for rejection:' : 'Review note (optional):');
    if (note === null) return;
    this.api.review(entry.id, decision, note || null).subscribe({ next: () => { this.notice.set(`Timetable ${decision}.`); this.load(); }, error: (error: unknown) => this.fail(error) });
  }

  classSubjects(setup: AcademicOptions): AcademicOptions['class_subjects'] {
    return setup.class_subjects.filter((item) => setup.classes.some((schoolClass) => schoolClass.id === item.section.school_class_id && schoolClass.academic_year_id === this.draft.academic_year_id));
  }

  selectedSubject(setup: AcademicOptions): AcademicOptions['class_subjects'][number] | undefined {
    return setup.class_subjects.find((item) => item.id === this.draft.class_subject_id);
  }

  selectedYear(setup: AcademicOptions): AcademicOptions['academic_years'][number] | undefined {
    return setup.academic_years.find((year) => year.id === this.draft.academic_year_id);
  }

  classLabel(setup: AcademicOptions, classId: number): string {
    const schoolClass = setup.classes.find((item) => item.id === classId);
    return schoolClass ? `${schoolClass.grade_level.name} · ${schoolClass.name}` : 'Class';
  }

  classSubjectChanged(setup: AcademicOptions): void {
    this.draft.teacher_assignment_id = this.selectedSubject(setup)?.teacher_assignments.find((assignment) => assignment.teacher.status === 'active')?.id ?? null;
  }

  yearChanged(setup: AcademicOptions): void {
    this.draft.term_id = null;
    const eligible = this.classSubjects(setup);
    if (!eligible.some((item) => item.id === this.draft.class_subject_id)) {
      this.draft.class_subject_id = null;
      this.draft.teacher_assignment_id = null;
    }
  }

  dayName(day: number): string { return this.weekdays.find((item) => item.value === day)?.label ?? ''; }

  private emptyDraft(): { academic_year_id: number | null; term_id: number | null; class_subject_id: number | null; teacher_assignment_id: number | null; weekday: number; period_number: number; starts_at: string; ends_at: string } {
    return { academic_year_id: null, term_id: null, class_subject_id: null, teacher_assignment_id: null, weekday: 1, period_number: 1, starts_at: '08:00', ends_at: '08:45' };
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private fail(error: unknown): void {
    this.busy.set(false);
    const response = error as HttpErrorResponse;
    const errors = response.error?.errors as Record<string, string[]> | undefined;
    this.error.set(errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'The timetable request could not be completed.');
  }
}
