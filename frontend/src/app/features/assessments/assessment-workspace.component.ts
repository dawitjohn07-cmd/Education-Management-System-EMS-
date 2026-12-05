import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AssessmentApiService } from './assessment-api.service';
import { AssessmentAssignment, AssessmentRecord, AssessmentRosterEntry, StudentResults, StudentTranscript } from './assessment.models';
import { StudentApiService, AcademicOptions } from '../students/student-api.service';

@Component({
  selector: 'app-assessment-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header class="topbar"><div><p class="eyebrow">Education Management System</p><h1>Assessments & results</h1></div>
        <button type="button" class="secondary" (click)="refresh()">Refresh</button></header>

      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()">
      </app-confirm-dialog>

      @if (busy()) { <p class="loading" role="status">Loading…</p> }

      @if (isTeacher()) {
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Teacher</p><h2>Create assessment</h2></div></div>
          @if (createError()) { <div class="notice error" role="alert">{{ createError() }}</div> }
          @if (createNotice()) { <div class="notice success" role="status">{{ createNotice() }}</div> }
          @if (assignments().length === 0) { <p class="empty">No active subject and section assignments are available.</p> }
          @else {
            <form (ngSubmit)="createAssessment()" class="form-grid">
              <label class="wide">Assigned section and subject<select name="assignment" [(ngModel)]="selectedAssignmentKey" (ngModelChange)="assignmentChanged()" required>
                @for (assignment of assignments(); track assignment.section_id + ':' + assignment.subject_id) {
                  <option [value]="assignment.section_id + ':' + assignment.subject_id">{{ assignment.grade }} · {{ assignment.school_class }} / {{ assignment.section }} · {{ assignment.subject }} ({{ assignment.academic_year }})</option>
                }
              </select></label>
              <label>Assessment title<input name="title" [(ngModel)]="draft.title" maxlength="180" required></label>
              <label>Type<select name="type" [(ngModel)]="draft.type" required>@for (type of types(); track type) { <option [value]="type">{{ type }}</option> }</select></label>
              <label>Maximum marks<input name="maximum_marks" type="number" min="0.01" step="0.01" [(ngModel)]="draft.maximum_marks" required></label>
              <label>Assessment date<input name="assessment_date" type="date" [(ngModel)]="draft.assessment_date"></label>
              <label>Term<select name="term_id" [(ngModel)]="draft.term_id"><option [ngValue]="null">No term</option>@for (term of selectedAssignment()?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label>
              <label>Submission deadline<input name="submission_deadline" type="datetime-local" [(ngModel)]="draft.submission_deadline"></label>
              <label class="wide">Instructions<textarea name="instructions" rows="3" [(ngModel)]="draft.instructions"></textarea></label>
              <div class="wide"><button type="submit" [disabled]="busy()">Save draft</button></div>
            </form>
          }
        </section>

        <section class="panel"><div class="section-heading"><div><p class="eyebrow">My work</p><h2>Assessments</h2></div></div>
          @if (listError()) { <div class="notice error" role="alert">{{ listError() }}</div> }
          @if (listNotice()) { <div class="notice success" role="status">{{ listNotice() }}</div> }
          @if (assessments().length === 0) { <p class="empty">No assessments yet.</p> }
          <div class="card-list">@for (assessment of assessments(); track assessment.id) {
            <article class="assessment-card"><div><h3>{{ assessment.title }}</h3><p>{{ assessment.subject?.name }} · {{ assessment.school_class?.name }} / {{ assessment.section?.name }} · {{ assessment.maximum_marks }} marks</p></div>
              <div class="card-actions"><span class="badge" [attr.data-tone]="(assessment.result_batch?.status ?? assessment.status) === 'published' || (assessment.result_batch?.status ?? assessment.status) === 'approved' ? 'ok' : (assessment.result_batch?.status ?? assessment.status) === 'submitted' || (assessment.result_batch?.status ?? assessment.status) === 'open' ? 'info' : ''">{{ assessment.result_batch?.status ?? assessment.status }}</span>
                @if (assessment.status === 'draft') { <button type="button" class="secondary" (click)="activate(assessment)">Open</button> }
                @if (assessment.status === 'open' && !['submitted','approved','published'].includes(assessment.result_batch?.status ?? '')) { <button type="button" (click)="openRoster(assessment)">Enter marks</button> }
              </div>
            </article>
          }</div>
        </section>

        @if (selectedAssessment(); as selected) {
          <section class="panel"><div class="section-heading"><div><p class="eyebrow">{{ selected.title }}</p><h2>Student marks</h2></div><button type="button" class="secondary" (click)="closeRoster()">Close</button></div>
            @if (marksError()) { <div class="notice error" role="alert">{{ marksError() }}</div> }
            @if (marksNotice()) { <div class="notice success" role="status">{{ marksNotice() }}</div> }
            @if (roster().length === 0) { <p class="empty">No active students are enrolled in this section.</p> }
            <div class="table-wrap"><table><thead><tr><th>Student</th><th>Registration</th><th>Mark / {{ selected.maximum_marks }}</th><th>Feedback</th></tr></thead><tbody>
              @for (entry of roster(); track entry.student_enrollment_id) { <tr><td>{{ entry.student.first_name }} {{ entry.student.last_name }}</td><td>{{ entry.student.registration_number }}</td>
                <td><input class="mark-input" type="number" min="0" [max]="selected.maximum_marks" step="0.01" [(ngModel)]="entry.markInput" [name]="'mark-' + entry.student_enrollment_id" required></td>
                <td><input type="text" [(ngModel)]="entry.feedbackInput" [name]="'feedback-' + entry.student_enrollment_id" maxlength="2000"></td></tr> }
            </tbody></table></div>
            @if (roster().length > 0) { <div class="actions"><button type="button" class="secondary" (click)="saveMarks()" [disabled]="busy()">Save draft marks</button><button type="button" (click)="submitMarks()" [disabled]="busy()">Submit for review</button></div> }
          </section>
        }
      }

      @if (isDirector()) {
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Director</p><h2>Submitted results</h2></div></div>
          @if (reviewError()) { <div class="notice error" role="alert">{{ reviewError() }}</div> }
          @if (reviewNotice()) { <div class="notice success" role="status">{{ reviewNotice() }}</div> }
          @if (reviewQueue().length === 0) { <p class="empty">There are no submitted result batches to review.</p> }
          <div class="card-list">@for (item of reviewQueue(); track item.id) { <article class="assessment-card"><div><h3>{{ item.title }}</h3><p>{{ item.subject?.name }} · {{ item.school_class?.name }} / {{ item.section?.name }} · {{ item.teacher?.first_name }} {{ item.teacher?.last_name }}</p><p>{{ item.marks?.length ?? 0 }} student marks</p></div>
            <div class="card-actions"><button type="button" class="secondary" (click)="inspectReview(item)">Review marks</button><button type="button" (click)="decide(item, 'approved')">Approve</button><button type="button" class="danger" (click)="decide(item, 'rejected')">Reject</button></div>
          </article> }</div>
        </section>
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Approved</p><h2>Ready to publish</h2></div></div>
          @if (approvedQueue().length === 0) { <p class="empty">No approved results are waiting for publication.</p> }
          <div class="card-list">@for (item of approvedQueue(); track item.id) { <article class="assessment-card"><div><h3>{{ item.title }}</h3><p>{{ item.subject?.name }} · {{ item.school_class?.name }} / {{ item.section?.name }}</p></div><button type="button" (click)="publish(item)">Publish results</button></article> }</div>
        </section>
        @if (selectedAssessment(); as selected) { <section class="panel"><div class="section-heading"><div><p class="eyebrow">Review details</p><h2>{{ selected.title }}</h2></div><button class="secondary" type="button" (click)="closeRoster()">Close</button></div>
          <div class="table-wrap"><table><thead><tr><th>Student</th><th>Registration</th><th>Mark</th><th>Feedback</th></tr></thead><tbody>@for (mark of selected.marks ?? []; track mark.id) { <tr><td>{{ mark.student.first_name }} {{ mark.student.last_name }}</td><td>{{ mark.student.registration_number }}</td><td>{{ mark.marks_obtained }} / {{ selected.maximum_marks }}</td><td>{{ mark.feedback || '—' }}</td></tr> }</tbody></table></div>
          @for (event of selected.workflow_history ?? []; track $index) { <p class="history">{{ event.event }} · {{ event.actor }} · {{ event.occurred_at }} @if (event.note) { <span>— {{ event.note }}</span> }</p> }
        </section> }
      }

      @if (isStudent() || isParent()) {
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Published only</p><h2>Student results</h2></div></div>
          @if (resultsError()) { <div class="notice error" role="alert">{{ resultsError() }}</div> }
          @if (isParent()) { <label class="child-select">Choose linked child<select name="child" [ngModel]="selectedChildId()" (ngModelChange)="loadChildResults($event)"><option [ngValue]="null">Select a child</option>@for (child of children(); track child.id) { <option [ngValue]="child.id">{{ child.first_name }} {{ child.last_name }} · {{ child.registration_number }}</option> }</select></label> }
          @if (results(); as result) { <p class="student-name">{{ result.student.first_name }} {{ result.student.last_name }} · {{ result.student.registration_number }}</p>
            <div class="summary"><strong>{{ result.overall['percentage'] ?? '—' }}%</strong><span>Overall published performance · {{ result.overall['grade'] ?? 'No grade configured' }}</span></div>
            <div class="table-wrap"><table><thead><tr><th>School</th><th>Year</th><th>Term</th><th>Subject</th><th>Marks</th><th>Percent</th><th>Grade</th></tr></thead><tbody>@for (subject of result.subject_results; track subject.school_id + ':' + subject.academic_year_id + ':' + subject.term_id + ':' + subject.subject_id) { <tr><td>{{ subject.school_name }}</td><td>{{ subject.academic_year }}</td><td>{{ subject.term || '—' }}</td><td>{{ subject.subject }}</td><td>{{ subject.marks_obtained }} / {{ subject.maximum_marks }}</td><td>{{ subject.percentage ?? '—' }}%</td><td>{{ subject.grade ?? '—' }}</td></tr> }</tbody></table></div>
            <h3>Assessment marks</h3><div class="table-wrap"><table><thead><tr><th>School</th><th>Assessment</th><th>Subject</th><th>Date</th><th>Marks</th><th>Feedback</th></tr></thead><tbody>@for (assessment of result.assessment_results; track assessment.id) { <tr><td>{{ assessment.school_name }}</td><td>{{ assessment.title }}</td><td>{{ assessment.subject.name }}</td><td>{{ assessment.assessment_date || '—' }}</td><td>{{ assessment.marks_obtained }} / {{ assessment.maximum_marks }}</td><td>{{ assessment.feedback || '—' }}</td></tr> }</tbody></table></div>
          } @else if (!busy() && (!isParent() || selectedChildId())) { <p class="empty">No published results are available for this learner.</p> }
          @if (results()) { <button type="button" class="secondary" (click)="printTranscript()" [disabled]="busy()">Prepare and print unofficial transcript</button> }
        </section>
      }

      @if (transcript(); as document) {
        <section class="panel transcript-sheet">
          <p class="eyebrow">Unofficial student transcript</p>
          <h2>{{ document.student.first_name }} {{ document.student.middle_name || '' }} {{ document.student.last_name }}</h2>
          <p>{{ document.student.registration_number }} · Generated {{ document.generated_at | date:'medium' }}</p>
          <h3>Published subjects</h3>
          <div class="table-wrap"><table><thead><tr><th>School</th><th>Year</th><th>Term</th><th>Subject</th><th>Marks</th><th>Percent</th><th>Grade</th></tr></thead><tbody>
            @for (subject of document.subject_results; track subject.school_id + ':' + subject.academic_year_id + ':' + subject.term_id + ':' + subject.subject_id) { <tr><td>{{ subject.school_name }}</td><td>{{ subject.academic_year }}</td><td>{{ subject.term || '—' }}</td><td>{{ subject.subject }}</td><td>{{ subject.marks_obtained }} / {{ subject.maximum_marks }}</td><td>{{ subject.percentage ?? '—' }}%</td><td>{{ subject.grade ?? '—' }}</td></tr> }
          </tbody></table></div>
          <p>Overall: {{ document.overall['percentage'] ?? '—' }}% · {{ document.overall['grade'] ?? 'No grade configured' }}</p>
          <p class="help">This transcript includes published assessment results only and is not an official certified record.</p>
        </section>
      }

      @if (canReport()) { <section class="panel" id="class-result-export"><div class="section-heading"><div><p class="eyebrow">Reporting</p><h2>Class result export</h2></div></div>
        @if (reportOptionsLoading()) { <p class="loading" role="status">Loading your school report options…</p> }
        @if (reportOptionsError()) {
          <div class="notice error" role="alert">{{ reportOptionsError() }}</div>
          <p><button type="button" class="secondary" (click)="reloadReportOptions()">Retry loading report options</button></p>
        }
        @if (exportError()) { <div class="notice error" role="alert">{{ exportError() }}</div> }
        @if (exportNotice()) { <div class="notice success" role="status">{{ exportNotice() }}</div> }
        @if (!reportSchools().length && !reportOptionsLoading()) { <p class="empty">No active school membership is available for class reports.</p> }
        @if (reportSchools().length) {
          <form class="form-grid" (ngSubmit)="exportReport()">
            @if (isRecordOfficer() || reportSchools().length === 1) { <p class="school-scope-label wide">Assigned school: <strong>{{ reportSchools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label class="wide">School<select name="reportSchool" [(ngModel)]="report.school_id" (ngModelChange)="reportSchoolChanged($event)" required><option [ngValue]="null">Choose a school</option>@for (school of reportSchools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
            <div class="report-filters-row">
              <label>Academic year<select name="reportYear" [(ngModel)]="report.academic_year_id" (ngModelChange)="reportYearChanged()" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !(reportAcademicOptions()?.academic_years?.length)" required><option [ngValue]="null">Choose an academic year</option>@for (year of reportAcademicOptions()?.academic_years ?? []; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
              <label>Grade level<select name="reportGradeLevel" [(ngModel)]="report.grade_level_id" (ngModelChange)="reportGradeChanged()" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !report.academic_year_id || !reportGradeLevels().length"><option [ngValue]="null">All grade levels</option>@for (grade of reportGradeLevels(); track grade.id) { <option [ngValue]="grade.id">{{ grade.name }}</option> }</select></label>
              <label>Section<select name="reportSection" [(ngModel)]="report.section_id" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !report.academic_year_id || !reportSections().length"><option [ngValue]="null">All sections</option>@for (section of reportSections(); track section.id) { <option [ngValue]="section.id">{{ section.label }}</option> }</select></label>
            </div>
            @if (selectedSchoolReportYear()?.terms?.length) { <label>Term (optional)<select name="reportTerm" [(ngModel)]="report.term_id"><option [ngValue]="null">All terms</option>@for (term of selectedSchoolReportYear()?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label> }
            @if (reportAcademicOptions() && !reportOptionsLoading() && !reportAcademicOptions()?.academic_years?.length) {
              <p class="empty wide">No academic years are configured for this school yet.</p>
            } @else if (report.academic_year_id && !reportOptionsLoading() && !reportGradeLevels().length) {
              <p class="empty wide">No grade levels are configured for this school yet.</p>
            } @else if (report.academic_year_id && !reportOptionsLoading() && !reportSections().length) {
              <p class="empty wide">{{ report.grade_level_id ? 'No sections are configured for the selected grade level in this academic year.' : 'No sections are configured for the selected academic year.' }}</p>
            }
            <div class="wide report-actions"><button type="submit" [disabled]="busy() || reportOptionsLoading() || reportExporting() || !report.academic_year_id">{{ reportExporting() ? 'Downloading CSV…' : 'Download class results CSV' }}</button></div>
          </form>
        }
        <p class="help">The export contains published student-level results for your assigned school. The server verifies your school access.</p>
      </section> }
    </main>
  `,
  styleUrl: './assessment-workspace.component.scss',
})
export class AssessmentWorkspaceComponent {
  private readonly api = inject(AssessmentApiService);
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);

  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly createError = signal<string | null>(null);
  readonly createNotice = signal<string | null>(null);
  readonly listError = signal<string | null>(null);
  readonly listNotice = signal<string | null>(null);
  readonly marksError = signal<string | null>(null);
  readonly marksNotice = signal<string | null>(null);
  readonly reviewError = signal<string | null>(null);
  readonly reviewNotice = signal<string | null>(null);
  readonly resultsError = signal<string | null>(null);
  readonly exportError = signal<string | null>(null);
  readonly exportNotice = signal<string | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly types = signal<string[]>([]);
  readonly assessments = signal<AssessmentRecord[]>([]);
  readonly reviewQueue = signal<AssessmentRecord[]>([]);
  readonly approvedQueue = signal<AssessmentRecord[]>([]);
  readonly roster = signal<Array<AssessmentRosterEntry & { markInput: number | null; feedbackInput: string }>>([]);
  readonly selectedAssessment = signal<AssessmentRecord | null>(null);
  readonly children = signal<Array<{ id: number; registration_number: string; first_name: string; middle_name: string; last_name: string }>>([]);
  readonly results = signal<StudentResults | null>(null);
  readonly transcript = signal<StudentTranscript | null>(null);
  readonly selectedChildId = signal<number | null>(null);
  readonly user = computed(() => this.auth.currentUser());
  readonly reportSchools = computed(() => this.user()?.schools ?? []);
  readonly reportOptionsLoading = signal(false);
  readonly reportOptionsError = signal<string | null>(null);
  readonly reportExporting = signal(false);
  readonly reportAcademicOptions = signal<AcademicOptions | null>(null);
  private readonly reportFilterVersion = signal(0);
  readonly reportGradeLevels = computed<Array<{ id: number; name: string; sequence: number }>>(() => {
    this.reportFilterVersion();
    const options = this.reportAcademicOptions();
    const academicYearId = this.report.academic_year_id;
    if (!options || academicYearId === null) return [];

    const configured = [...(options.grade_levels ?? [])].sort((a, b) => a.sequence - b.sequence);
    if (configured.length > 0) return configured;

    const byId = new Map<number, { id: number; name: string; sequence: number }>();
    for (const schoolClass of options.classes ?? []) {
      if (schoolClass.academic_year_id === academicYearId && schoolClass.grade_level) {
        byId.set(schoolClass.grade_level.id, schoolClass.grade_level);
      }
    }
    return [...byId.values()].sort((a, b) => a.sequence - b.sequence);
  });
  readonly reportSections = computed<Array<{ id: number; label: string }>>(() => {
    this.reportFilterVersion();
    const options = this.reportAcademicOptions();
    const academicYearId = this.report.academic_year_id;
    if (!options || academicYearId === null) return [];

    const gradeLevelId = this.report.grade_level_id;
    return (options.classes ?? [])
      .filter((schoolClass) => {
        if (schoolClass.academic_year_id !== academicYearId) return false;
        if (gradeLevelId === null) return true;
        return (schoolClass.grade_level_id ?? schoolClass.grade_level?.id) === gradeLevelId;
      })
      .flatMap((schoolClass) => schoolClass.sections.map((section) => ({
        id: section.id,
        label: `${schoolClass.grade_level?.name ?? 'Grade'} · ${schoolClass.name} / ${section.name}`,
      })));
  });
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canReport = computed(() => this.hasRole('record_officer') || this.isDirector());

  selectedAssignmentKey = '';
  draft = { title: '', type: 'Quiz', maximum_marks: 100, assessment_date: '', submission_deadline: '', term_id: null as number | null, instructions: '' };
  report = {
    school_id: null as number | null,
    academic_year_id: null as number | null,
    term_id: null as number | null,
    grade_level_id: null as number | null,
    section_id: null as number | null,
  };

  constructor() {
    this.refresh();
    this.loadReportOptions();
  }

  private loadReportOptions(): void {
    if (this.canReport()) {
      const firstSchoolId = this.reportSchools()[0]?.id ?? null;
      this.report.school_id = firstSchoolId;
      if (firstSchoolId !== null) {
        this.reportSchoolChanged(firstSchoolId);
      }
    }
  }

  reloadReportOptions(): void {
    const schoolId = this.report.school_id ?? this.reportSchools()[0]?.id ?? null;
    this.reportSchoolChanged(schoolId);
  }

  reportSchoolChanged(schoolId: number | null): void {
    this.report.school_id = schoolId;
    this.report.academic_year_id = null;
    this.report.term_id = null;
    this.report.grade_level_id = null;
    this.report.section_id = null;
    this.reportAcademicOptions.set(null);
    this.reportOptionsError.set(null);
    this.reportFilterVersion.update((v) => v + 1);
    if (schoolId === null) return;

    this.reportOptionsLoading.set(true);
    this.studentsApi.academicOptions(schoolId).subscribe({
      next: (response) => {
        if (this.report.school_id === schoolId) {
          this.reportAcademicOptions.set(response.data);
          const years = response.data.academic_years ?? [];
          const preferred = years.find((year) => year.is_current && year.status === 'active')
            ?? years.find((year) => year.is_current)
            ?? years[0]
            ?? null;
          this.report.academic_year_id = preferred?.id ?? null;
          this.reportFilterVersion.update((v) => v + 1);
        }
        this.reportOptionsLoading.set(false);
      },
      error: (error: unknown) => {
        this.reportOptionsLoading.set(false);
        this.reportOptionsError.set(this.extractErrorMessage(error, 'Report filter options could not be loaded.'));
      },
    });
  }

  reportYearChanged(): void {
    this.report.term_id = null;
    this.report.grade_level_id = null;
    this.report.section_id = null;
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.reportFilterVersion.update((v) => v + 1);
  }

  reportGradeChanged(): void {
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.reportFilterVersion.update((v) => v + 1);
    if (this.report.section_id !== null && !this.reportSections().some((section) => section.id === this.report.section_id)) {
      this.report.section_id = null;
      this.reportFilterVersion.update((v) => v + 1);
    }
  }

  selectedSchoolReportYear(): AcademicOptions['academic_years'][number] | undefined {
    return this.reportAcademicOptions()?.academic_years.find((year) => year.id === this.report.academic_year_id);
  }

  refresh(): void {
    this.error.set(null);
    this.busy.set(true);
    if (this.isTeacher()) {
      this.api.options().subscribe({
        next: (response) => { this.assignments.set(response.data.assignments); this.types.set(response.data.assessment_types); if (!this.selectedAssignmentKey && response.data.assignments[0]) { this.selectedAssignmentKey = this.key(response.data.assignments[0]); this.assignmentChanged(); } this.loadAssessments(); },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isDirector()) {
      let pending = 2;
      const done = (): void => { pending -= 1; if (pending === 0) this.busy.set(false); };
      this.api.reviewQueue().subscribe({ next: (response) => { this.reviewQueue.set(response.data); done(); }, error: (error: unknown) => this.fail(error) });
      this.api.reviewQueue('approved').subscribe({ next: (response) => { this.approvedQueue.set(response.data); done(); }, error: (error: unknown) => this.fail(error) });
    } else if (this.isParent()) {
      this.api.children().subscribe({
        next: (response) => {
          this.children.set(response.data);
          const preferredChildId = this.selectedChildId() ?? response.data[0]?.id ?? null;
          if (preferredChildId !== null) {
            this.loadChildResults(preferredChildId);
          } else {
            this.busy.set(false);
          }
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isStudent()) {
      this.api.myResults().subscribe({ next: (response) => { this.results.set(response.data); this.busy.set(false); }, error: (error: unknown) => this.fail(error) });
    } else { this.busy.set(false); }
  }

  selectedAssignment(): AssessmentAssignment | undefined { return this.assignments().find((item) => this.key(item) === this.selectedAssignmentKey); }
  assignmentChanged(): void { this.draft.term_id = this.selectedAssignment()?.terms[0]?.id ?? null; }

  createAssessment(): void {
    const assignment = this.selectedAssignment();
    if (!assignment) return;
    this.runFor('create', this.api.create({
      section_id: assignment.section_id, subject_id: assignment.subject_id, term_id: this.draft.term_id,
      title: this.draft.title, type: this.draft.type, maximum_marks: this.draft.maximum_marks,
      assessment_date: this.draft.assessment_date || null, submission_deadline: this.draft.submission_deadline || null,
      instructions: this.draft.instructions || null,
    }), 'Assessment draft created.', () => { this.draft.title = ''; this.loadAssessments(); });
  }

  activate(item: AssessmentRecord): void { this.runFor('list', this.api.activate(item.id), 'Assessment opened for mark entry.', () => this.loadAssessments()); }

  openRoster(item: AssessmentRecord): void {
    this.busy.set(true);
    this.marksError.set(null);
    this.marksNotice.set(null);
    this.api.assessment(item.id).subscribe({
      next: (response) => {
        this.selectedAssessment.set(response.data);
        this.api.roster(item.id).subscribe({
          next: (rosterResponse) => {
            this.roster.set(rosterResponse.data.map((entry) => ({ ...entry, markInput: entry.mark ? Number(entry.mark.marks_obtained) : null, feedbackInput: entry.mark?.feedback ?? '' })));
            this.busy.set(false);
          },
          error: (error: unknown) => this.failTarget('marks', error),
        });
      },
      error: (error: unknown) => this.failTarget('list', error),
    });
  }

  saveMarks(): void {
    const selected = this.selectedAssessment(); if (!selected) return;
    const marks = this.roster().map((entry) => ({ student_enrollment_id: entry.student_enrollment_id, marks_obtained: Number(entry.markInput), feedback: entry.feedbackInput || null }));
    if (marks.some((entry) => !Number.isFinite(entry.marks_obtained) || entry.marks_obtained < 0 || entry.marks_obtained > Number(selected.maximum_marks))) {
      this.marksError.set('Every mark must be between zero and the maximum marks.');
      this.error.set('Every mark must be between zero and the maximum marks.');
      return;
    }
    this.runFor('marks', this.api.saveMarks(selected.id, marks), 'Draft marks saved.', () => this.openRoster(selected));
  }

  submitMarks(): void {
    const selected = this.selectedAssessment(); if (!selected) return;
    this.activeDialog.set({
      eyebrow: 'Confirm submission',
      title: `Submit marks for “${selected.title}”?`,
      message: 'Submit all marks for Director review? You will not be able to edit them unless they are rejected.',
      confirmLabel: 'Submit for review',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.runFor('marks', this.api.submit(selected.id), 'Results submitted for review.', () => {
        this.closeDialog();
        this.selectedAssessment.set(null);
        this.listNotice.set('Results submitted for review.');
        this.loadAssessments();
      }, () => this.closeDialog());
    };
  }

  closeRoster(): void { this.selectedAssessment.set(null); this.roster.set([]); this.marksError.set(null); this.marksNotice.set(null); }
  inspectReview(item: AssessmentRecord): void { this.api.assessment(item.id).subscribe({ next: (response) => this.selectedAssessment.set(response.data), error: (error: unknown) => this.failTarget('review', error) }); }

  decide(item: AssessmentRecord, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject results' : 'Approve results',
      title: `${isReject ? 'Reject' : 'Approve'} results for “${item.title}”?`,
      message: isReject
        ? 'Enter a reason so the teacher knows what to correct before resubmitting.'
        : 'Approved results will move to the Ready to publish queue.',
      confirmLabel: isReject ? 'Reject results' : 'Approve results',
      tone: isReject ? 'danger' : 'primary',
      showNote: isReject,
      noteLabel: 'Reason for rejection',
      notePlaceholder: 'Explain why these results are being rejected',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (note) => {
      this.runFor('review', this.api.decide(item.id, decision, note ?? undefined), `Results ${decision}.`, () => {
        this.closeDialog();
        this.selectedAssessment.set(null);
        this.refresh();
      }, () => this.closeDialog());
    };
  }

  publish(item: AssessmentRecord): void {
    this.activeDialog.set({
      eyebrow: 'Confirm publication',
      title: `Publish results for “${item.title}”?`,
      message: 'Published results become visible to enrolled students, linked parents, and authorized school reports.',
      confirmLabel: 'Publish results',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.runFor('review', this.api.publish(item.id), 'Results published.', () => {
        this.closeDialog();
        this.refresh();
      }, () => this.closeDialog());
    };
  }

  confirmDialogAction(note: string | null): void {
    const action = this.pendingDialogAction;
    if (action) action(note);
  }

  closeDialog(): void {
    this.activeDialog.set(null);
    this.pendingDialogAction = null;
  }

  loadChildResults(id: number | null = this.selectedChildId()): void {
    this.transcript.set(null);
    if (!id) { this.results.set(null); return; }
    this.selectedChildId.set(id); this.busy.set(true); this.resultsError.set(null);
    this.api.results(id).subscribe({ next: (response) => { this.results.set(response.data); this.busy.set(false); }, error: (error: unknown) => this.failTarget('results', error) });
  }

  printTranscript(): void {
    const studentId = this.isParent() ? this.selectedChildId() : this.results()?.student.id;
    if (!studentId) return;
    this.busy.set(true); this.resultsError.set(null);
    this.api.transcript(studentId).subscribe({
      next: (response) => {
        this.transcript.set(response.data);
        this.busy.set(false);
        setTimeout(() => window.print(), 100);
      },
      error: (error: unknown) => this.failTarget('results', error),
    });
  }

  exportReport(): void {
    if (this.report.academic_year_id === null || (!this.isRecordOfficer() && !this.report.school_id)) {
      const msg = 'Choose an academic year for the class results export.';
      this.exportError.set(msg);
      this.error.set(msg);
      return;
    }
    this.busy.set(true);
    this.reportExporting.set(true);
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.exportClassResults({
      schoolId: this.isRecordOfficer() ? undefined : this.report.school_id,
      academicYearId: this.report.academic_year_id,
      termId: this.report.term_id,
      gradeLevelId: this.report.grade_level_id,
      sectionId: this.report.section_id,
    }).subscribe({
      next: (blob) => {
        void this.readBlobText(blob)
          .then((csvText) => {
            const nonEmptyLines = csvText.split(/\r?\n/).filter((line) => line.trim().length > 0);
            const dataRowCount = Math.max(0, nonEmptyLines.length - 1);
            this.busy.set(false);
            this.reportExporting.set(false);
            if (dataRowCount === 0) {
              const emptyMsg = 'No published assessment results matched the selected filters. Choose an academic year, grade level, section, or term with published results.';
              this.exportError.set(emptyMsg);
              this.error.set(emptyMsg);
              return;
            }
            this.downloadCsv(blob, 'ems-class-results.csv');
            const okMsg = `Class results CSV downloaded (${dataRowCount} row${dataRowCount === 1 ? '' : 's'}).`;
            this.exportNotice.set(okMsg);
            this.notice.set(okMsg);
          })
          .catch(() => {
            this.downloadCsv(blob, 'ems-class-results.csv');
            this.busy.set(false);
            this.reportExporting.set(false);
            this.exportNotice.set('Class results CSV downloaded.');
            this.notice.set('Class results CSV downloaded.');
          });
      },
      error: (error: unknown) => {
        this.reportExporting.set(false);
        this.failTarget('export', error);
      },
    });
  }

  private downloadCsv(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  private loadAssessments(): void { this.api.assessments().subscribe({ next: (response) => { this.assessments.set(response.data); this.busy.set(false); }, error: (error: unknown) => this.failTarget('list', error) }); }

  private runFor<T>(
    target: 'create' | 'list' | 'marks' | 'review',
    request: import('rxjs').Observable<T>,
    message: string,
    after: () => void,
    onError?: () => void,
  ): void {
    this.busy.set(true);
    this.setFeedback(target, null, null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.setFeedback(target, null, message);
        after();
      },
      error: (error: unknown) => {
        onError?.();
        this.failTarget(target, error);
      },
    });
  }

  private setFeedback(target: 'create' | 'list' | 'marks' | 'review' | 'results' | 'export', err: string | null, ok: string | null): void {
    this.error.set(err);
    this.notice.set(ok);
    if (target === 'create') { this.createError.set(err); this.createNotice.set(ok); }
    else if (target === 'list') { this.listError.set(err); this.listNotice.set(ok); }
    else if (target === 'marks') { this.marksError.set(err); this.marksNotice.set(ok); }
    else if (target === 'review') { this.reviewError.set(err); this.reviewNotice.set(ok); }
    else if (target === 'results') { this.resultsError.set(err); }
    else if (target === 'export') { this.exportError.set(err); this.exportNotice.set(ok); }
  }

  private failTarget(target: 'create' | 'list' | 'marks' | 'review' | 'results' | 'export', error: unknown): void {
    this.busy.set(false);
    const response = error as HttpErrorResponse;
    if (typeof Blob !== 'undefined' && response?.error instanceof Blob) {
      void this.readBlobText(response.error)
        .then((raw) => {
          try {
            const parsed = JSON.parse(raw) as { errors?: Record<string, string[]>; message?: string };
            const errors = parsed.errors;
            const msg = errors ? Object.values(errors).flat().join(' ') : parsed.message ?? 'The request could not be completed.';
            this.setFeedback(target, msg, null);
          } catch {
            this.setFeedback(target, 'The request could not be completed.', null);
          }
        })
        .catch(() => {
          this.setFeedback(target, 'The request could not be completed.', null);
        });
      return;
    }
    this.setFeedback(target, this.extractErrorMessage(error, 'The request could not be completed.'), null);
  }

  private fail(error: unknown): void {
    this.failTarget(this.isDirector() ? 'review' : this.isTeacher() ? 'list' : 'results', error);
  }
  private readBlobText(blob: Blob): Promise<string> {
    if (typeof (blob as { text?: unknown }).text === 'function') {
      return blob.text();
    }
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
      reader.onerror = () => reject(reader.error);
      reader.readAsText(blob);
    });
  }
  private extractErrorMessage(error: unknown, fallback: string): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? fallback;
  }
  private key(item: AssessmentAssignment): string { return `${item.section_id}:${item.subject_id}`; }
  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }
}
