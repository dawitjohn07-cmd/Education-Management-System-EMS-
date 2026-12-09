import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { RankingApiService, RankingResponse, RankingScope } from './ranking-api.service';

@Component({
  selector: 'app-ranking-workspace',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Academic reports</p><h1>Ranking preview</h1></div><button type="button" class="secondary" (click)="load()" [disabled]="busy()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      <section class="panel filters">
        @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label>School<select name="school" [(ngModel)]="schoolId" (ngModelChange)="schoolChanged()"><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
        @if (options(); as setup) {
          <label>Academic year<select name="year" [(ngModel)]="yearId" (ngModelChange)="yearChanged()"><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
          <label>Scope<select name="scope" [(ngModel)]="scope" (ngModelChange)="scopeChanged()"><option value="section">Section</option><option value="class">Class</option><option value="grade_level">Grade level</option><option value="school">Whole school</option></select></label>
          @if (scope === 'section') { <label>Section<select name="section" [(ngModel)]="sectionId" (ngModelChange)="load()" [disabled]="!yearId"><option [ngValue]="null">Choose section</option>@for (section of sectionOptions(setup); track section.id) { <option [ngValue]="section.id">{{ className(setup, section.school_class_id) }} · {{ section.name }}</option> }</select></label> }
          @if (scope === 'class') { <label>Class<select name="class" [(ngModel)]="classId" (ngModelChange)="load()" [disabled]="!yearId"><option [ngValue]="null">Choose class</option>@for (item of setup.classes; track item.id) { @if (item.academic_year_id === yearId) { <option [ngValue]="item.id">{{ item.grade_level.name }} · {{ item.name }}</option> } }</select></label> }
          @if (scope === 'grade_level') { <label>Grade level<select name="grade" [(ngModel)]="gradeId" (ngModelChange)="load()" [disabled]="!yearId"><option [ngValue]="null">Choose grade</option>@for (grade of setup.grade_levels; track grade.id) { <option [ngValue]="grade.id">{{ grade.name }}</option> }</select></label> }
          <label>Term<select name="term" [(ngModel)]="termId" (ngModelChange)="load()" [disabled]="!yearId"><option [ngValue]="null">All terms</option>@for (term of selectedYear(setup)?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label>
        }
      </section>
      @if (busy()) { <p role="status">Loading published results…</p> }
      @if (result(); as data) {
        <section class="panel"><p class="eyebrow">Provisional calculation</p><p class="notice" role="note">This is an unofficial preview, not an approved ranking. It uses published marks only, excludes students missing marks from any submitted, approved, or published assessment in the selected assessment set, and does not assign formal ranks or resolve ties. Cohort and score weighting remain subject to institutional policy.</p>
          <p>{{ data.policy.score_policy }}</p>
          @if (data.scope === 'school') { <p class="notice">Whole-school comparison spans grade levels. Cross-grade comparison policy needs institutional confirmation.</p> }
          @if (!data.ranked_students.length) { <p class="empty">No students have complete eligible published marks in this scope.</p> }
          <div class="table-wrap"><table><thead><tr><th>Student</th><th>Registration</th><th>Grade / Class / Section</th><th>Provisional percentage</th><th>Marks</th><th>Subjects</th></tr></thead><tbody>
            @for (student of data.ranked_students; track student.student_enrollment_id) { <tr><td>{{ student.student_name }}</td><td>{{ student.registration_number }}</td><td>{{ student.grade_level_name }} / {{ student.school_class_name }} / {{ student.section_name }}</td><td>{{ formatPercent(student.percentage) }}</td><td>{{ student.marks_obtained }} / {{ student.maximum_marks }}</td><td>{{ student.subject_count }}</td></tr> }
          </tbody></table></div>
        </section>
        @if (data.unranked_students.length) { <section class="panel"><h2>Excluded from score preview</h2><p>Students with no published marks or incomplete results for the selected assessment set are excluded. Missing marks are never counted as zero.</p><ul>@for (student of data.unranked_students; track student.student_enrollment_id) { <li>{{ student.student_name }} · {{ student.registration_number }} — {{ student.reason }}</li> }</ul></section> }
      } @else if (!busy() && !error()) { <section class="panel"><p class="empty">Choose an authorized school, year and ranking scope.</p></section> }
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class RankingWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly api = inject(RankingApiService);
  readonly schools = computed(() => this.auth.currentUser()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.auth.currentUser()?.roles.includes('record_officer') ?? false);
  readonly options = signal<AcademicOptions | null>(null);
  readonly result = signal<RankingResponse | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  schoolId: number | null = this.schools()[0]?.id ?? null;
  yearId: number | null = null;
  scope: RankingScope = 'section';
  sectionId: number | null = null;
  classId: number | null = null;
  gradeId: number | null = null;
  termId: number | null = null;

  constructor() { if (this.schoolId) this.schoolChanged(); }

  schoolChanged(): void {
    this.options.set(null);
    this.result.set(null);
    this.yearId = null;
    this.sectionId = null;
    this.classId = null;
    this.gradeId = null;
    this.termId = null;
    if (!this.schoolId) return;
    this.studentsApi.academicOptions(this.schoolId).subscribe({
      next: ({ data }) => { this.options.set(data); this.yearId = data.academic_years.find((year) => year.is_current)?.id ?? data.academic_years[0]?.id ?? null; this.load(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  scopeChanged(): void { this.sectionId = null; this.classId = null; this.gradeId = null; this.result.set(null); this.load(); }

  yearChanged(): void { this.sectionId = null; this.classId = null; this.gradeId = null; this.termId = null; this.result.set(null); this.load(); }

  load(): void {
    if (!this.schoolId || !this.yearId || (this.scope === 'section' && !this.sectionId) || (this.scope === 'class' && !this.classId) || (this.scope === 'grade_level' && !this.gradeId)) { this.result.set(null); return; }
    this.busy.set(true); this.error.set(null); this.notice.set(null);
    this.api.list({ school_id: this.schoolId, academic_year_id: this.yearId, scope: this.scope, term_id: this.termId ?? undefined, section_id: this.sectionId ?? undefined, school_class_id: this.classId ?? undefined, grade_level_id: this.gradeId ?? undefined }).subscribe({
      next: (result) => { this.result.set(result); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  sectionOptions(setup: AcademicOptions): Array<{ id: number; school_class_id: number; name: string }> {
    return setup.classes.filter((schoolClass) => schoolClass.academic_year_id === this.yearId)
      .flatMap((schoolClass) => schoolClass.sections.map((section) => ({ ...section, school_class_id: schoolClass.id })));
  }
  className(setup: AcademicOptions, classId: number): string { const schoolClass = setup.classes.find((item) => item.id === classId); return schoolClass ? `${schoolClass.grade_level.name} · ${schoolClass.name}` : 'Class'; }
  selectedYear(setup: AcademicOptions): AcademicOptions['academic_years'][number] | undefined { return setup.academic_years.find((year) => year.id === this.yearId); }
  formatPercent(value: number | null | undefined): string { return typeof value === 'number' && Number.isFinite(value) ? `${value.toFixed(2)}%` : '—'; }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.result.set(null);
    const response = error as HttpErrorResponse;
    const validation = response.error?.errors as Record<string, string[]> | undefined;
    this.error.set(validation ? Object.values(validation).flat().join(' ') : response.error?.message ?? 'The ranking could not be loaded.');
  }
}
