import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { Component, HostListener, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { environment } from '../../../environments/environment';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AcademicOptions, StudentApiService, StudentView } from '../students/student-api.service';

type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';
type SessionType = 'daily' | 'periodic' | 'homeroom';

interface AttendanceSessionRecordView {
  id?: number;
  student_enrollment_id: number;
  status: AttendanceStatus;
  notes?: string | null;
  student: { id?: number; registration_number?: string; first_name: string; last_name: string };
}

interface AttendanceSessionSummary {
  total: number;
  present: number;
  absent: number;
  late: number;
  excused: number;
}

interface AttendanceSessionView {
  id: number;
  school_id?: number;
  academic_year_id?: number;
  section_id: number;
  section_label?: string | null;
  section?: { id: number; name: string; school_class: string | null; grade: string | null; academic_year: string | null } | null;
  attendance_date: string;
  is_future_dated?: boolean;
  session_type: SessionType;
  period_number?: number;
  status: 'draft' | 'submitted' | 'approved' | 'rejected';
  review_note?: string | null;
  summary?: AttendanceSessionSummary;
  records?: AttendanceSessionRecordView[];
}

interface AssignedSectionOption {
  section_id: number;
  school_id: number;
  academic_year_id: number;
  academic_year: string;
  academic_year_is_current?: boolean;
  active_student_count?: number;
  label: string;
  subjects: string[];
}

interface AttendanceHistoryRecord {
  id: number; attendance_date: string; session_type: string; period_number: number; status: string;
}

interface SchoolAttendanceReport {
  school_id: number;
  from_date: string;
  to_date: string;
  aggregation: string;
  current_enrollment: {
    student_count: number;
    basis: string;
    sections: Array<{ grade: string; class: string; section: string; student_count: number }>;
  };
  totals: { approved_session_count: number; attendance_record_count: number; present: number; absent: number; late: number; excused: number; other: number };
  sections: Array<{
    grade: string; class: string; section: string; session_type: string; approved_session_count: number; attendance_record_count: number;
    records_by_status: { present: number; absent: number; late: number; excused: number; other: number };
  }>;
}

interface SessionsResponse {
  data: AttendanceSessionView[];
  meta?: { current_page: number; last_page: number; total: number; per_page?: number };
}

@Component({
  selector: 'app-attendance-workspace',
  standalone: true,
  imports: [FormsModule, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School operations</p><h1>Attendance</h1></div><button type="button" class="secondary" (click)="refresh()">Refresh</button></header>
      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy() || saving()"
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>
      @if (busy()) { <p role="status">Loading attendance…</p> }

      @if (canSchoolReport()) {
        <section class="panel">
          <h2>School attendance report</h2>
          <form class="form-grid" (ngSubmit)="loadSchoolReport()">
            @if (schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> } @else { <label>School<select name="reportSchool" [(ngModel)]="reportSchoolId" required><option [ngValue]="null">Choose a school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
            <label>From date<input type="date" name="reportFrom" [(ngModel)]="reportFromDate" required></label>
            <label>To date<input type="date" name="reportTo" [(ngModel)]="reportToDate" required></label>
            <div><button type="submit" [disabled]="reportLoading() || !reportSchoolId">Load report</button></div>
          </form>
          @if (reportLoading()) { <p role="status">Loading approved attendance totals…</p> }
          @if (reportError()) { <p class="notice error" role="alert">{{ reportError() }}</p> }
          @if (schoolReport(); as report) {
            <div class="panel-heading"><p>{{ report.aggregation }}</p><button type="button" class="secondary" (click)="downloadSchoolReport()" [disabled]="reportLoading()">Download aggregate CSV</button></div>
            <p><strong>{{ report.totals.approved_session_count }}</strong> approved sessions · <strong>{{ report.totals.attendance_record_count }}</strong> attendance records</p>
            <h3>Current enrollment snapshot</h3><p><strong>{{ report.current_enrollment.student_count }}</strong> distinct students · {{ report.current_enrollment.basis }}</p>
            @if (report.current_enrollment.sections.length) { <div class="table-wrap"><table><thead><tr><th>Grade / class / section</th><th>Active students</th></tr></thead><tbody>@for (row of report.current_enrollment.sections; track row.grade + ':' + row.class + ':' + row.section) { <tr><td>{{ row.grade }} · {{ row.class }} / {{ row.section }}</td><td>{{ row.student_count }}</td></tr> }</tbody></table></div> }
            <div class="table-wrap"><table><thead><tr><th>Grade / class / section</th><th>Session</th><th>Sessions</th><th>Records</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Other</th></tr></thead><tbody>
              @for (row of report.sections; track row.grade + ':' + row.class + ':' + row.section + ':' + row.session_type) { <tr><td>{{ row.grade }} · {{ row.class }} / {{ row.section }}</td><td>{{ row.session_type }}</td><td>{{ row.approved_session_count }}</td><td>{{ row.attendance_record_count }}</td><td>{{ row.records_by_status.present }}</td><td>{{ row.records_by_status.absent }}</td><td>{{ row.records_by_status.late }}</td><td>{{ row.records_by_status.excused }}</td><td>{{ row.records_by_status.other }}</td></tr> }
            </tbody></table></div>
            @if (!report.sections.length) { <p class="empty">No approved attendance sessions were recorded for this period.</p> }
          }
        </section>
      }

      @if (historyOnly()) {
        <section class="panel"><h2>Attendance history</h2>
          @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
          @if (isParent()) { <label>Child<select name="child" [ngModel]="historyStudentId()" (ngModelChange)="loadHistory($event)"><option [ngValue]="null">Choose a child</option>@for (child of children(); track child.id) { <option [ngValue]="child.id">{{ child.first_name }} {{ child.last_name }} · {{ child.registration_number }}</option> }</select></label> }
          @if (!history().length && !busy()) { <p class="empty">No submitted or approved attendance records are available.</p> }
          <div class="table-wrap"><table><thead><tr><th>Date</th><th>Session</th><th>Period</th><th>Status</th></tr></thead><tbody>@for (record of history(); track record.id) { <tr><td>{{ record.attendance_date }}</td><td>{{ record.session_type }}</td><td>{{ record.period_number || '—' }}</td><td><span class="badge" [attr.data-tone]="record.status === 'present' ? 'ok' : record.status === 'absent' ? 'bad' : record.status === 'late' ? 'warn' : 'info'">{{ record.status }}</span></td></tr> }</tbody></table></div>
        </section>
      } @else {
        @if (canRecord()) {
          <section class="panel" id="record-attendance-panel">
            <div class="panel-heading">
              <div>
                <p class="eyebrow">Teacher roll call</p>
                <h2>{{ editingSessionId() ? 'Edit attendance draft' : 'Record a section attendance session' }}</h2>
              </div>
              @if (hasUnsavedChanges()) {
                <span class="unsaved-pill" role="status">Unsaved changes</span>
              }
            </div>

            @if (recordError()) { <p class="notice error" role="alert">{{ recordError() }}</p> }
            @if (recordNotice()) { <p class="notice success" role="status">{{ recordNotice() }}</p> }

            <div class="form-grid">
              <label>Assigned section
                <select
                  name="assignment"
                  [ngModel]="sectionId"
                  (ngModelChange)="sectionSelected($event)"
                  [disabled]="editingSessionId() !== null || saving()"
                >
                  <option [ngValue]="null">Choose assigned section</option>
                  @for (section of assignedSections(); track section.section_id) {
                    <option [ngValue]="section.section_id">
                      {{ section.label }} ({{ section.academic_year }}) · {{ section.subjects.join(', ') }}@if (section.active_student_count !== undefined) { · {{ section.active_student_count }} {{ section.active_student_count === 1 ? 'student' : 'students' }} }
                    </option>
                  }
                </select>
              </label>

              <label>Date
                <input
                  type="date"
                  name="date"
                  [max]="todayDate"
                  [ngModel]="attendanceDate"
                  (ngModelChange)="dateChanged($event)"
                  [disabled]="editingSessionId() !== null || saving()"
                  required
                >
                @if (isFutureDateSelected()) {
                  <small class="field-error" role="alert">Attendance cannot be recorded for a future date. Choose today or an earlier date.</small>
                }
              </label>

              <label>Session type
                <select
                  name="sessionType"
                  [ngModel]="sessionType"
                  (ngModelChange)="sessionTypeChanged($event)"
                  [disabled]="editingSessionId() !== null || saving()"
                >
                  <option value="daily">Daily</option>
                  <option value="periodic">Periodic</option>
                  <option value="homeroom">Homeroom</option>
                </select>
              </label>

              @if (sessionType === 'periodic') {
                <label>Period number
                  <input
                    type="number"
                    name="periodNumber"
                    min="1"
                    max="20"
                    [ngModel]="periodNumber"
                    (ngModelChange)="periodNumberChanged($event)"
                    [disabled]="editingSessionId() !== null || saving()"
                    required
                  >
                </label>
              }
            </div>

            @if (editingSession(); as editing) {
              <div class="editing-banner" role="status">
                <span>Editing draft session: {{ sessionSectionLabel(editing) }} · {{ editing.attendance_date }} ({{ sessionTypeLabel(editing) }})</span>
                <button type="button" class="secondary" (click)="requestCancelEdit()" [disabled]="saving()">Cancel edit</button>
              </div>
            } @else if (existingMatchingSession(); as existing) {
              <div class="existing-session-banner" [class.is-locked]="existing.status !== 'draft'" role="status">
                <div class="existing-session-copy">
                  <strong>Attendance is already recorded for {{ sessionSectionLabel(existing) }} on {{ existing.attendance_date }} ({{ sessionTypeLabel(existing) }})</strong>
                  @if (existing.status === 'draft') {
                    <p>Status: Draft. You can edit this draft or submit it for Director review. Duplicate sessions are prevented.</p>
                  } @else {
                    <p>Status: {{ statusLabel(existing.status) }}. Once submitted or reviewed, attendance cannot be edited or duplicated.</p>
                  }
                </div>
                <div class="existing-session-actions">
                  @if (existing.status === 'draft') {
                    <button type="button" (click)="startEditSession(existing)" [disabled]="saving()">Edit draft</button>
                    <button type="button" class="secondary" (click)="submit(existing)" [disabled]="saving()">Submit for review</button>
                  } @else {
                    @let existingTotals = sessionCounts(existing);
                    <div class="session-totals">
                      <span class="total-mini" data-tone="present">P {{ existingTotals.present }}</span>
                      <span class="total-mini" data-tone="absent">A {{ existingTotals.absent }}</span>
                      <span class="total-mini" data-tone="late">L {{ existingTotals.late }}</span>
                      <span class="total-mini" data-tone="excused">E {{ existingTotals.excused }}</span>
                    </div>
                  }
                </div>
              </div>
            }

            @if (optionsLoading()) {
              <p class="loading" role="status">Loading your assigned sections…</p>
            } @else if (optionsError()) {
              <div class="notice error" role="alert">
                {{ optionsError() }}
                <button type="button" class="secondary" (click)="loadTeacherAssignments()">Retry</button>
              </div>
            } @else if (rosterLoading()) {
              <p class="loading" role="status">Loading active students for {{ selectedSectionLabel() || 'this section' }}…</p>
            } @else if (rosterError()) {
              <div class="notice error" role="alert">
                {{ rosterError() }}
                <button type="button" class="secondary" (click)="loadRoster()">Retry</button>
              </div>
            } @else if (!assignedSections().length) {
              <p class="empty">No active section assignments are available for your account.</p>
            } @else if (sectionId === null) {
              <p class="empty">Choose one of your assigned sections to load its active students.</p>
            } @else if (!rosterRows().length) {
              <p class="empty">No active students are enrolled in {{ selectedSectionLabel() }}. Choose another assigned section above.</p>
            } @else if (!existingMatchingSession() || editingSessionId() !== null) {
              @let counts = liveCounts();
              <div class="attendance-summary-bar" aria-label="Live attendance totals">
                <div class="attendance-counts">
                  <span class="count-chip">Total {{ counts.total }}</span>
                  <span class="count-chip" data-tone="present">Present {{ counts.present }}</span>
                  <span class="count-chip" data-tone="absent">Absent {{ counts.absent }}</span>
                  <span class="count-chip" data-tone="late">Late {{ counts.late }}</span>
                  <span class="count-chip" data-tone="excused">Excused {{ counts.excused }}</span>
                </div>
                <div class="bulk-actions">
                  <button type="button" class="secondary" (click)="markAll('present')" [disabled]="saving()">Mark all present</button>
                  <button type="button" class="secondary" (click)="markAll('absent')" [disabled]="saving()">Mark all absent</button>
                </div>
              </div>

              <div class="attendance-toolbar">
                <label class="attendance-search">Search students
                  <input
                    type="search"
                    name="studentSearch"
                    [ngModel]="studentSearch()"
                    (ngModelChange)="studentSearch.set($event)"
                    placeholder="Filter by student name or registration number"
                  >
                </label>
                @if (studentSearch().trim()) {
                  <span class="help">Showing {{ filteredRosterRows().length }} of {{ rosterRows().length }} students</span>
                }
              </div>

              @if (!filteredRosterRows().length) {
                <p class="empty">No students in this section matched “{{ studentSearch() }}”.</p>
              } @else {
                <div class="rollcall-list" role="list" aria-label="Section students">
                  @for (row of filteredRosterRows(); track row.enrollmentId) {
                    <div class="rollcall-row" role="listitem">
                      <div class="rollcall-student">
                        <strong>{{ row.name }}</strong>
                        <small>{{ row.registrationNumber }}</small>
                      </div>
                      <div class="status-group" role="group" [attr.aria-label]="'Attendance status for ' + row.name">
                        @for (choice of statusChoices; track choice.value) {
                          <button
                            type="button"
                            class="secondary status-choice"
                            [class.is-active]="(marks[row.enrollmentId] ?? 'present') === choice.value"
                            [attr.data-status]="choice.value"
                            [attr.aria-pressed]="(marks[row.enrollmentId] ?? 'present') === choice.value"
                            [disabled]="saving()"
                            (click)="setStatus(row.enrollmentId, choice.value)"
                          >
                            {{ choice.label }}
                          </button>
                        }
                      </div>
                      <input
                        class="rollcall-note"
                        type="text"
                        [name]="'note-' + row.enrollmentId"
                        [attr.aria-label]="'Note for ' + row.name"
                        maxlength="1000"
                        placeholder="Optional note…"
                        [disabled]="saving()"
                        [ngModel]="notes[row.enrollmentId] ?? ''"
                        (ngModelChange)="setNote(row.enrollmentId, $event)"
                      >
                    </div>
                  }
                </div>
              }

              <div class="rollcall-footer">
                <span class="help">
                  @if (editingSessionId()) {
                    Updating draft session. Submit from the list below when ready for Director review.
                  } @else {
                    Saved as a draft first so you can review or submit to the Director.
                  }
                </span>
                <div class="rollcall-footer-actions">
                  @if (editingSessionId()) {
                    <button type="button" class="secondary" (click)="requestCancelEdit()" [disabled]="saving()">Cancel</button>
                    <button type="button" (click)="requestSaveSession()" [disabled]="!canSaveForm()">
                      {{ saving() ? 'Saving changes…' : 'Save draft changes' }}
                    </button>
                  } @else {
                    <button type="button" (click)="requestSaveSession()" [disabled]="!canSaveForm()">
                      {{ saving() ? 'Saving draft…' : 'Save attendance draft' }}
                    </button>
                  }
                </div>
              </div>
            }
          </section>
        }

        <section class="panel" id="attendance-sessions-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Recorded sessions</p>
              <h2>Attendance sessions <small>{{ totalSessions() }}</small></h2>
            </div>
          </div>

          @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
          @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }

          <div class="session-filters">
            @if (filterSectionOptions().length) {
              <label>Section
                <select name="filterSection" [ngModel]="filterSectionId" (ngModelChange)="filterChanged('section', $event)">
                  <option [ngValue]="null">All sections</option>
                  @for (sec of filterSectionOptions(); track sec.id) {
                    <option [ngValue]="sec.id">{{ sec.label }}</option>
                  }
                </select>
              </label>
            }
            <label>Status
              <select name="filterStatus" [ngModel]="filterStatus" (ngModelChange)="filterChanged('status', $event)">
                <option value="">All statuses</option>
                <option value="draft">Draft</option>
                <option value="submitted">Submitted</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
              </select>
            </label>
            <label>Session type
              <select name="filterType" [ngModel]="filterSessionType" (ngModelChange)="filterChanged('type', $event)">
                <option value="">All types</option>
                <option value="daily">Daily</option>
                <option value="periodic">Periodic</option>
                <option value="homeroom">Homeroom</option>
              </select>
            </label>
            <label>From date
              <input type="date" name="filterFrom" [ngModel]="filterFromDate" (ngModelChange)="filterChanged('from', $event)">
            </label>
            <label>To date
              <input type="date" name="filterTo" [ngModel]="filterToDate" (ngModelChange)="filterChanged('to', $event)">
            </label>
            @if (hasActiveFilters()) {
              <div>
                <button type="button" class="secondary" (click)="clearFilters()">Clear filters</button>
              </div>
            }
          </div>

          @if (!sessions().length && !busy()) { <p class="empty">No attendance sessions matched your filters.</p> }
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Section</th>
                  <th>Type</th>
                  <th>Totals</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                @for (session of sessions(); track session.id) {
                  @let totals = sessionCounts(session);
                  <tr>
                    <td>
                      {{ session.attendance_date }}
                      @if (isFutureDatedSession(session)) {
                        <span class="future-flag" title="Recorded with a future date">Future-dated</span>
                      }
                    </td>
                    <td>{{ sessionSectionLabel(session) }}</td>
                    <td>{{ sessionTypeLabel(session) }}</td>
                    <td>
                      @if (totals.total > 0) {
                        <div class="session-totals">
                          <span class="total-mini" data-tone="present">P {{ totals.present }}</span>
                          <span class="total-mini" data-tone="absent">A {{ totals.absent }}</span>
                          <span class="total-mini" data-tone="late">L {{ totals.late }}</span>
                          <span class="total-mini" data-tone="excused">E {{ totals.excused }}</span>
                        </div>
                      } @else {
                        <span>—</span>
                      }
                    </td>
                    <td>
                      <span class="badge" [attr.data-tone]="session.status === 'approved' ? 'ok' : session.status === 'rejected' ? 'bad' : session.status === 'submitted' ? 'info' : ''">{{ statusLabel(session.status) }}</span>
                      @if (session.review_note) { <small>{{ session.review_note }}</small> }
                    </td>
                    <td>
                      @if (isDirector() && session.status === 'submitted') {
                        <div class="table-actions">
                          <button type="button" (click)="review(session, 'approved')">Approve</button>
                          <button type="button" class="danger" (click)="review(session, 'rejected')">Reject</button>
                        </div>
                      } @else if (canRecord() && session.status === 'draft') {
                        <div class="table-actions">
                          <button type="button" class="secondary" (click)="startEditSession(session)">Edit</button>
                          <button type="button" (click)="submit(session)">Submit for review</button>
                        </div>
                      } @else {
                        <span>—</span>
                      }
                    </td>
                  </tr>
                }
              </tbody>
            </table>
          </div>

          @if (lastPage() > 1) {
            <div class="pagination-bar" aria-label="Attendance sessions pagination">
              <span>Page {{ currentPage() }} of {{ lastPage() }} · {{ totalSessions() }} sessions</span>
              <div class="pagination-actions">
                <button type="button" class="secondary" (click)="goToPage(currentPage() - 1)" [disabled]="busy() || currentPage() <= 1">Previous</button>
                <button type="button" class="secondary" (click)="goToPage(currentPage() + 1)" [disabled]="busy() || currentPage() >= lastPage()">Next</button>
              </div>
            </div>
          }
        </section>
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './attendance-workspace.component.scss'],
})
export class AttendanceWorkspaceComponent {
  private readonly http = inject(HttpClient);
  private readonly studentsApi = inject(StudentApiService);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly auth = inject(AuthService);
  private readonly api = `${environment.apiUrl}/attendance/sessions`;
  private readonly user = computed(() => this.auth.currentUser());

  readonly canRecord = computed(() => this.hasRole('teacher'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canSchoolReport = computed(() => this.isDirector());
  readonly historyOnly = computed(() => this.isStudent() || this.isParent());
  readonly schools = computed(() => this.user()?.schools ?? []);

  get todayDate(): string {
    return this.localToday();
  }

  readonly statusChoices: ReadonlyArray<{ value: AttendanceStatus; label: string }> = [
    { value: 'present', label: 'Present' },
    { value: 'absent', label: 'Absent' },
    { value: 'late', label: 'Late' },
    { value: 'excused', label: 'Excused' },
  ];

  readonly students = signal<StudentView[]>([]);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly sessions = signal<AttendanceSessionView[]>([]);
  private readonly knownSessions = signal<AttendanceSessionView[]>([]);
  readonly currentPage = signal(1);
  readonly lastPage = signal(1);
  readonly totalSessions = signal(0);
  readonly children = signal<Array<{ id: number; registration_number: string; first_name: string; last_name: string }>>([]);
  readonly history = signal<AttendanceHistoryRecord[]>([]);
  readonly historyStudentId = signal<number | null>(null);
  private readonly ownStudentId = signal<number | null>(null);

  readonly busy = signal(false);
  readonly saving = signal(false);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly rosterLoading = signal(false);
  readonly rosterError = signal<string | null>(null);
  readonly reportLoading = signal(false);
  readonly schoolReport = signal<SchoolAttendanceReport | null>(null);
  readonly reportError = signal<string | null>(null);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly recordError = signal<string | null>(null);
  readonly recordNotice = signal<string | null>(null);
  readonly editingSessionId = signal<number | null>(null);
  readonly studentSearch = signal('');
  readonly hasUnsavedChanges = signal(false);
  private readonly formStateRevision = signal(0);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;

  schoolId: number | null = this.user()?.schools?.[0]?.id ?? null;
  reportSchoolId: number | null = this.user()?.schools?.[0]?.id ?? null;
  reportFromDate = this.dateOffset(-30);
  reportToDate = this.todayDate;
  sectionId: number | null = null;
  attendanceDate = this.todayDate;
  sessionType: SessionType = 'daily';
  periodNumber: number | null = null;
  marks: Record<number, AttendanceStatus> = {};
  notes: Record<number, string> = {};
  assignmentKey = '';

  filterSectionId: number | null = null;
  filterStatus = '';
  filterSessionType = '';
  filterFromDate = '';
  filterToDate = '';

  readonly assignedSections = computed<AssignedSectionOption[]>(() => {
    const bySection = new Map<number, AssignedSectionOption>();
    for (const item of this.assignments()) {
      const existing = bySection.get(item.section_id);
      if (existing) {
        if (!existing.subjects.includes(item.subject)) {
          existing.subjects.push(item.subject);
        }
        continue;
      }
      bySection.set(item.section_id, {
        section_id: item.section_id,
        school_id: item.school_id,
        academic_year_id: item.academic_year_id,
        academic_year: item.academic_year,
        academic_year_is_current: item.academic_year_is_current,
        active_student_count: item.active_student_count,
        label: `${item.grade} · ${item.school_class} / ${item.section}`,
        subjects: [item.subject],
      });
    }
    return [...bySection.values()].sort((a, b) => {
      const aHasStudents = (a.active_student_count ?? 0) > 0 ? 1 : 0;
      const bHasStudents = (b.active_student_count ?? 0) > 0 ? 1 : 0;
      if (a.active_student_count !== undefined && b.active_student_count !== undefined && aHasStudents !== bHasStudents) {
        return bHasStudents - aHasStudents;
      }
      const aCurrent = a.academic_year_is_current ? 1 : 0;
      const bCurrent = b.academic_year_is_current ? 1 : 0;
      if (aCurrent !== bCurrent) {
        return bCurrent - aCurrent;
      }
      return b.academic_year.localeCompare(a.academic_year) || a.label.localeCompare(b.label);
    });
  });

  readonly filterSectionOptions = computed<Array<{ id: number; label: string }>>(() => {
    if (this.isTeacher()) {
      return this.assignedSections().map((sec) => ({ id: sec.section_id, label: `${sec.label} (${sec.academic_year})` }));
    }
    const fromOptions = (this.options()?.classes ?? []).flatMap((schoolClass) =>
      schoolClass.sections.map((section) => ({
        id: section.id,
        label: `${schoolClass.grade_level.name} · ${schoolClass.name} / ${section.name}`,
      })),
    );
    if (fromOptions.length) return fromOptions;
    const fromSessions = new Map<number, string>();
    for (const session of this.knownSessions()) {
      fromSessions.set(session.section_id, this.sessionSectionLabel(session));
    }
    return [...fromSessions.entries()].map(([id, label]) => ({ id, label }));
  });

  readonly rosterRows = computed(() => {
    this.formStateRevision();
    return this.students().flatMap((student) =>
      this.sectionEnrollments(student).map((enrollment) => ({
        enrollmentId: enrollment.id,
        studentId: student.id,
        name: `${student.first_name} ${student.last_name}`.trim(),
        registrationNumber: student.registration_number,
      })),
    );
  });

  readonly filteredRosterRows = computed(() => {
    const term = this.studentSearch().trim().toLowerCase();
    const rows = this.rosterRows();
    if (!term) return rows;
    return rows.filter(
      (row) => row.name.toLowerCase().includes(term) || row.registrationNumber.toLowerCase().includes(term),
    );
  });

  readonly liveCounts = computed<AttendanceSessionSummary>(() => {
    this.formStateRevision();
    const rows = this.rosterRows();
    const counts: AttendanceSessionSummary = { total: rows.length, present: 0, absent: 0, late: 0, excused: 0 };
    for (const row of rows) {
      const status = this.marks[row.enrollmentId] ?? 'present';
      counts[status]++;
    }
    return counts;
  });

  readonly editingSession = computed<AttendanceSessionView | null>(() => {
    const id = this.editingSessionId();
    if (id === null) return null;
    return this.knownSessions().find((item) => item.id === id)
      ?? this.sessions().find((item) => item.id === id)
      ?? null;
  });

  readonly existingMatchingSession = computed<AttendanceSessionView | null>(() => {
    this.formStateRevision();
    if (this.sectionId === null || !this.attendanceDate) return null;
    const expectedPeriod = this.sessionType === 'periodic' ? Number(this.periodNumber ?? 0) : 0;
    const pool = this.knownSessions().length ? this.knownSessions() : this.sessions();
    return pool.find((session) =>
      Number(session.section_id) === Number(this.sectionId)
      && session.attendance_date === this.attendanceDate
      && session.session_type === this.sessionType
      && Number(session.period_number ?? 0) === expectedPeriod,
    ) ?? null;
  });

  @HostListener('window:beforeunload', ['$event'])
  onBeforeUnload(event: BeforeUnloadEvent): void {
    if (this.hasUnsavedChanges()) {
      event.preventDefault();
      event.returnValue = '';
    }
  }

  constructor() {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Attendance is not available for the Record Officer role.');
      return;
    }
    if (this.isTeacher()) {
      this.loadSessions(1);
      this.loadTeacherAssignments();
    } else {
      this.refresh();
      if (!this.historyOnly()) {
        this.loadOptions();
      }
    }
  }

  loadTeacherAssignments(): void {
    this.optionsLoading.set(true);
    this.optionsError.set(null);
    this.assessmentsApi.options().subscribe({
      next: (response) => {
        this.assignments.set(response.data.assignments);
        this.optionsLoading.set(false);
        const sections = this.assignedSections();
        const existingValid = this.sectionId !== null && sections.some((sec) => sec.section_id === this.sectionId);
        if (existingValid) {
          if (!this.hasUnsavedChanges()) {
            this.loadRoster();
          }
          return;
        }
        const firstSection = sections[0];
        if (firstSection) {
          this.applySectionSelection(firstSection.section_id);
        }
      },
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.extractErrorMessage(error, 'Assigned sections could not be loaded.'));
      },
    });
  }

  assignedSchoolName(): string { return this.schools()[0]?.name ?? 'Not assigned'; }

  selectedSectionLabel(): string {
    if (this.sectionId === null) return '';
    return this.assignedSections().find((sec) => sec.section_id === this.sectionId)?.label ?? `Section #${this.sectionId}`;
  }

  isFutureDateSelected(): boolean {
    const selected = this.normalizeDateOnly(this.attendanceDate);
    return Boolean(selected) && selected > this.todayDate;
  }

  isFutureDatedSession(session: AttendanceSessionView): boolean {
    const sessionDate = this.normalizeDateOnly(session.attendance_date);
    return Boolean(session.is_future_dated) || (Boolean(sessionDate) && sessionDate > this.todayDate);
  }

  canSaveForm(): boolean {
    this.formStateRevision();
    if (this.saving() || this.rosterLoading() || this.sectionId === null || !this.rosterRows().length) {
      return false;
    }
    if (this.isFutureDateSelected()) {
      return false;
    }
    if (this.sessionType === 'periodic' && (!this.periodNumber || this.periodNumber < 1)) {
      return false;
    }
    if (this.editingSessionId() === null && this.existingMatchingSession() !== null) {
      return false;
    }
    return true;
  }

  hasActiveFilters(): boolean {
    return this.filterSectionId !== null
      || this.filterStatus !== ''
      || this.filterSessionType !== ''
      || this.filterFromDate !== ''
      || this.filterToDate !== '';
  }

  refresh(): void {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Attendance is not available for the Record Officer role.');
      return;
    }
    this.error.set(null);
    if (this.isStudent()) {
      this.busy.set(true);
      this.assessmentsApi.myResults().subscribe({
        next: (response) => {
          const studentId = response.data.student.id;
          this.ownStudentId.set(studentId);
          this.loadHistory(studentId);
        },
        error: (error: unknown) => this.fail(error),
      });
      return;
    }

    if (this.isParent()) {
      this.busy.set(true);
      this.assessmentsApi.children().subscribe({
        next: (response) => {
          this.children.set(response.data);
          const selectedChild = response.data.find((child) => child.id === this.historyStudentId()) ?? response.data[0];
          this.loadHistory(selectedChild?.id ?? null);
        },
        error: (error: unknown) => this.fail(error),
      });
      return;
    }

    this.loadSessions(this.currentPage());
    if (this.isTeacher() && !this.hasUnsavedChanges()) {
      if (!this.assignedSections().length && !this.optionsLoading()) {
        this.loadTeacherAssignments();
      } else if (this.sectionId !== null && !this.rosterLoading()) {
        this.loadRoster();
      }
    }
  }

  loadSessions(page = 1): void {
    this.busy.set(true);
    this.error.set(null);
    let params = new HttpParams().set('per_page', 50);
    if (page > 1) params = params.set('page', page);
    if (this.filterSectionId !== null) params = params.set('section_id', this.filterSectionId);
    if (this.filterStatus) params = params.set('status', this.filterStatus);
    if (this.filterSessionType) params = params.set('session_type', this.filterSessionType);
    if (this.filterFromDate) params = params.set('from_date', this.filterFromDate);
    if (this.filterToDate) params = params.set('to_date', this.filterToDate);

    this.http.get<SessionsResponse>(this.api, { params }).subscribe({
      next: (response) => {
        const list = response.data ?? [];
        this.sessions.set(list);
        this.mergeKnownSessions(list);
        this.currentPage.set(response.meta?.current_page ?? page);
        this.lastPage.set(response.meta?.last_page ?? 1);
        this.totalSessions.set(response.meta?.total ?? list.length);
        this.busy.set(false);
        this.formStateRevision.update((v) => v + 1);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  filterChanged(kind: 'section' | 'status' | 'type' | 'from' | 'to', value: number | string | null): void {
    if (kind === 'section') this.filterSectionId = value === null || value === '' ? null : Number(value);
    if (kind === 'status') this.filterStatus = String(value ?? '');
    if (kind === 'type') this.filterSessionType = String(value ?? '');
    if (kind === 'from') this.filterFromDate = String(value ?? '');
    if (kind === 'to') this.filterToDate = String(value ?? '');
    this.loadSessions(1);
  }

  clearFilters(): void {
    this.filterSectionId = null;
    this.filterStatus = '';
    this.filterSessionType = '';
    this.filterFromDate = '';
    this.filterToDate = '';
    this.loadSessions(1);
  }

  goToPage(page: number): void {
    if (page < 1 || page > this.lastPage()) return;
    this.loadSessions(page);
  }

  sectionSelected(nextSectionId: number | null): void {
    const normalized = nextSectionId === null ? null : Number(nextSectionId);
    this.guardUnsavedChanges(() => this.applySectionSelection(normalized));
  }

  dateChanged(nextDate: string): void {
    this.guardUnsavedChanges(() => {
      this.attendanceDate = nextDate;
      this.recordError.set(null);
      this.recordNotice.set(null);
      this.formStateRevision.update((v) => v + 1);
    });
  }

  sessionTypeChanged(nextType: SessionType): void {
    this.guardUnsavedChanges(() => {
      this.sessionType = nextType;
      if (nextType === 'periodic' && (!this.periodNumber || this.periodNumber < 1)) {
        this.periodNumber = 1;
      }
      if (nextType !== 'periodic') {
        this.periodNumber = null;
      }
      this.recordError.set(null);
      this.recordNotice.set(null);
      this.formStateRevision.update((v) => v + 1);
    });
  }

  periodNumberChanged(nextPeriod: number | string | null): void {
    this.periodNumber = nextPeriod === null || nextPeriod === '' ? null : Number(nextPeriod);
    this.recordError.set(null);
    this.formStateRevision.update((v) => v + 1);
  }

  setStatus(enrollmentId: number, status: AttendanceStatus): void {
    this.marks[enrollmentId] = status;
    this.hasUnsavedChanges.set(true);
    this.recordError.set(null);
    this.formStateRevision.update((v) => v + 1);
  }

  setNote(enrollmentId: number, note: string): void {
    this.notes[enrollmentId] = note;
    this.hasUnsavedChanges.set(true);
    this.formStateRevision.update((v) => v + 1);
  }

  markAll(status: AttendanceStatus): void {
    const targets = this.filteredRosterRows();
    if (!targets.length) return;
    for (const row of targets) {
      this.marks[row.enrollmentId] = status;
    }
    this.hasUnsavedChanges.set(true);
    this.recordError.set(null);
    this.formStateRevision.update((v) => v + 1);
  }

  startEditSession(session: AttendanceSessionView): void {
    if (session.status !== 'draft') return;
    this.guardUnsavedChanges(() => {
      this.editingSessionId.set(session.id);
      this.sectionId = session.section_id;
      const assigned = this.assignedSections().find((sec) => sec.section_id === session.section_id);
      if (assigned) {
        this.schoolId = assigned.school_id;
      }
      this.attendanceDate = session.attendance_date;
      this.sessionType = session.session_type;
      this.periodNumber = session.session_type === 'periodic' ? (session.period_number || 1) : null;
      this.recordError.set(null);
      this.recordNotice.set(null);
      this.studentSearch.set('');
      this.loadRoster(session.records ?? []);
      this.formStateRevision.update((v) => v + 1);
    });
  }

  requestCancelEdit(): void {
    this.guardUnsavedChanges(() => this.cancelEdit());
  }

  cancelEdit(): void {
    this.editingSessionId.set(null);
    this.hasUnsavedChanges.set(false);
    this.recordError.set(null);
    this.attendanceDate = this.todayDate;
    this.sessionType = 'daily';
    this.periodNumber = null;
    this.resetMarksToPresent();
    this.formStateRevision.update((v) => v + 1);
  }

  requestSaveSession(): void {
    if (!this.canSaveForm()) {
      if (this.isFutureDateSelected()) {
        this.recordError.set('Attendance cannot be recorded for a future date.');
      }
      return;
    }

    const counts = this.liveCounts();
    const isEdit = this.editingSessionId() !== null;
    const summary = `Present: ${counts.present}, Absent: ${counts.absent}, Late: ${counts.late}, Excused: ${counts.excused} (${counts.total} students).`;
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: isEdit ? 'Confirm draft update' : 'Confirm attendance draft',
      title: `${isEdit ? 'Save changes for' : 'Save attendance draft for'} ${this.selectedSectionLabel()}?`,
      message: `${this.attendanceDate} (${this.sessionType}${this.sessionType === 'periodic' && this.periodNumber ? ` · Period ${this.periodNumber}` : ''}) — ${summary}`,
      confirmLabel: isEdit ? 'Save draft changes' : 'Save attendance draft',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      if (isEdit) {
        this.updateSession();
      } else {
        this.createSession();
      }
    };
  }

  loadRoster(prefillRecords?: AttendanceSessionRecordView[]): void {
    if (!this.sectionId || (!this.isTeacher() && !this.schoolId)) {
      this.students.set([]);
      this.marks = {};
      this.notes = {};
      this.formStateRevision.update((v) => v + 1);
      return;
    }

    const targetSectionId = Number(this.sectionId);
    this.rosterLoading.set(true);
    this.rosterError.set(null);
    this.students.set([]);
    const filters = this.isTeacher()
      ? { section_id: targetSectionId, per_page: 100 }
      : { school_id: this.schoolId ?? undefined, section_id: targetSectionId, per_page: 100 };
    this.studentsApi.list(filters).subscribe({
      next: (response) => {
        if (Number(this.sectionId) !== targetSectionId) return;
        const loadedStudents = Array.isArray(response?.data) ? response.data : [];
        this.students.set(loadedStudents);
        const byEnrollment = new Map<number, AttendanceSessionRecordView>(
          (prefillRecords ?? []).map((record) => [Number(record.student_enrollment_id), record]),
        );
        const nextMarks: Record<number, AttendanceStatus> = {};
        const nextNotes: Record<number, string> = {};
        for (const student of loadedStudents) {
          for (const enrollment of this.sectionEnrollments(student)) {
            const existing = byEnrollment.get(enrollment.id);
            nextMarks[enrollment.id] = existing?.status ?? 'present';
            nextNotes[enrollment.id] = existing?.notes ?? '';
          }
        }
        this.marks = nextMarks;
        this.notes = nextNotes;
        this.hasUnsavedChanges.set(false);
        this.rosterLoading.set(false);
        this.formStateRevision.update((v) => v + 1);
      },
      error: (error: unknown) => {
        if (Number(this.sectionId) !== targetSectionId) return;
        this.rosterLoading.set(false);
        this.rosterError.set(this.extractErrorMessage(error, 'Active students could not be loaded for this section.'));
      },
    });
  }

  sectionEnrollments(student: StudentView): StudentView['enrollments'] {
    return (student.enrollments ?? []).filter(
      (enrollment) =>
        enrollment.status === 'active'
        && (this.sectionId === null || Number(enrollment.section_id) === Number(this.sectionId)),
    );
  }

  loadOptions(): void {
    if (!this.schoolId || this.isTeacher()) return;
    this.studentsApi.academicOptions(this.schoolId).subscribe({
      next: (response) => { this.options.set(response.data); this.sectionId = null; this.students.set([]); },
      error: (error: unknown) => this.fail(error),
    });
  }

  assignmentChanged(): void {
    const assignment = this.assignments().find((item) => this.key(item) === this.assignmentKey);
    this.applySectionSelection(assignment?.section_id ?? null);
  }

  key(assignment: AssessmentAssignment): string { return `${assignment.section_id}:${assignment.subject_id}`; }

  loadHistory(studentId: number | null): void {
    if (studentId === null) {
      this.historyStudentId.set(null);
      this.history.set([]);
      this.busy.set(false);
      this.error.set(null);
      return;
    }

    if (this.isStudent() && studentId !== this.ownStudentId()) {
      return;
    }

    if (this.isParent() && !this.children().some((child) => child.id === studentId)) {
      this.historyStudentId.set(null);
      this.history.set([]);
      this.busy.set(false);
      this.error.set('Choose a child linked to your parent account.');
      return;
    }

    this.historyStudentId.set(studentId);
    this.busy.set(true);
    this.error.set(null);
    this.http.get<{ data: AttendanceHistoryRecord[] }>(`${environment.apiUrl}/attendance/students/${studentId}/records`).subscribe({
      next: (response) => { this.history.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  createSession(): void {
    const records = this.buildPayloadRecords();
    if (!this.sectionId || !records.length) return;
    if (this.isFutureDateSelected()) {
      this.recordError.set('Attendance cannot be recorded for a future date.');
      return;
    }

    this.saving.set(true);
    this.dialogError.set(null);
    this.recordError.set(null);
    this.recordNotice.set(null);
    this.http.post<{ data: AttendanceSessionView }>(this.api, {
      section_id: this.sectionId,
      attendance_date: this.attendanceDate,
      session_type: this.sessionType,
      period_number: this.sessionType === 'periodic' ? this.periodNumber : null,
      records,
    }).subscribe({
      next: (response) => {
        this.saving.set(false);
        this.closeDialog();
        this.hasUnsavedChanges.set(false);
        if (response?.data?.id) {
          this.mergeKnownSessions([response.data]);
        }
        this.recordNotice.set('Attendance saved as a draft. You can edit it or submit it for Director review below.');
        this.notice.set('Attendance saved as a draft.');
        this.refresh();
      },
      error: (error: unknown) => {
        const message = this.extractErrorMessage(error, 'Attendance draft could not be saved.');
        this.saving.set(false);
        this.dialogError.set(message);
        this.recordError.set(message);
      },
    });
  }

  updateSession(): void {
    const sessionId = this.editingSessionId();
    const records = this.buildPayloadRecords();
    if (sessionId === null || !records.length) return;

    this.saving.set(true);
    this.dialogError.set(null);
    this.recordError.set(null);
    this.recordNotice.set(null);
    this.http.put<{ data: AttendanceSessionView }>(`${this.api}/${sessionId}`, { records }).subscribe({
      next: (response) => {
        this.saving.set(false);
        this.closeDialog();
        this.hasUnsavedChanges.set(false);
        if (response?.data?.id) {
          this.mergeKnownSessions([response.data]);
        }
        this.editingSessionId.set(null);
        this.recordNotice.set('Attendance draft updated successfully.');
        this.notice.set('Attendance draft updated.');
        this.refresh();
      },
      error: (error: unknown) => {
        const message = this.extractErrorMessage(error, 'Attendance draft could not be updated.');
        this.saving.set(false);
        this.dialogError.set(message);
        this.recordError.set(message);
      },
    });
  }

  review(session: AttendanceSessionView, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject attendance' : 'Approve attendance',
      title: `${isReject ? 'Reject' : 'Approve'} ${this.sessionSectionLabel(session)} · ${session.attendance_date}?`,
      message: isReject
        ? 'Provide a clear reason so the teacher can review the decision.'
        : 'Approved attendance sessions are included in school and regional attendance reports.',
      confirmLabel: isReject ? 'Reject session' : 'Approve session',
      tone: isReject ? 'danger' : 'primary',
      showNote: true,
      noteLabel: isReject ? 'Reason for rejection' : 'Review note (optional)',
      notePlaceholder: isReject ? 'Explain why this attendance session is rejected' : 'Optional review note',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (reviewNote) => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.error.set(null);
      this.notice.set(null);
      this.http.post(`${this.api}/${session.id}/review`, { decision, review_note: reviewNote }).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.notice.set(`Attendance ${decision}.`);
          this.refresh();
        },
        error: (error: unknown) => {
          const message = this.extractErrorMessage(error, 'Attendance review could not be saved.');
          this.busy.set(false);
          this.dialogError.set(message);
          this.error.set(message);
        },
      });
    };
  }

  submit(session: AttendanceSessionView): void {
    const counts = this.sessionCounts(session);
    const countText = counts.total > 0
      ? ` (Present ${counts.present}, Absent ${counts.absent}, Late ${counts.late}, Excused ${counts.excused})`
      : '';
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm submission',
      title: 'Submit attendance session for review?',
      message: `Submit ${this.sessionSectionLabel(session)} on ${session.attendance_date} (${this.sessionTypeLabel(session)})${countText} for Director review? Once submitted, marks can no longer be edited.`,
      confirmLabel: 'Submit for review',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.error.set(null);
      this.notice.set(null);
      this.http.post<{ data: AttendanceSessionView }>(`${this.api}/${session.id}/submit`, {}).subscribe({
        next: (response) => {
          this.busy.set(false);
          this.closeDialog();
          if (response?.data?.id) {
            this.mergeKnownSessions([response.data]);
          }
          if (this.editingSessionId() === session.id) {
            this.editingSessionId.set(null);
            this.hasUnsavedChanges.set(false);
          }
          this.notice.set('Attendance submitted for Director review.');
          this.recordNotice.set('Attendance submitted for Director review.');
          this.refresh();
        },
        error: (error: unknown) => {
          const message = this.extractErrorMessage(error, 'Attendance submission could not be completed.');
          this.busy.set(false);
          this.dialogError.set(message);
          this.error.set(message);
        },
      });
    };
  }

  loadSchoolReport(): void {
    if (!this.reportSchoolId || !this.reportFromDate || !this.reportToDate || this.reportFromDate > this.reportToDate) {
      this.reportError.set('Choose a school and a valid date range.');
      return;
    }
    this.reportLoading.set(true);
    this.reportError.set(null);
    this.schoolReport.set(null);
    const params = new HttpParams()
      .set('school_id', this.reportSchoolId)
      .set('from_date', this.reportFromDate)
      .set('to_date', this.reportToDate);
    this.http.get<{ data: SchoolAttendanceReport }>(`${environment.apiUrl}/attendance/reports/school-summary`, { params }).subscribe({
      next: ({ data }) => { this.schoolReport.set(data); this.reportLoading.set(false); },
      error: (error: unknown) => {
        this.reportLoading.set(false);
        this.reportError.set(this.extractErrorMessage(error, 'The school attendance report could not be loaded.'));
      },
    });
  }

  downloadSchoolReport(): void {
    if (!this.reportSchoolId || !this.schoolReport()) return;
    const params = new HttpParams()
      .set('school_id', this.reportSchoolId)
      .set('from_date', this.reportFromDate)
      .set('to_date', this.reportToDate);
    this.reportLoading.set(true);
    this.reportError.set(null);
    this.http.get(`${environment.apiUrl}/attendance/reports/school-summary/export`, { params, responseType: 'blob' }).subscribe({
      next: (blob) => {
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.href = url;
        link.download = 'ems-school-attendance-summary.csv';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        this.reportLoading.set(false);
        this.notice.set('Aggregate school attendance CSV downloaded.');
      },
      error: (error: unknown) => {
        this.reportLoading.set(false);
        this.reportError.set(this.extractErrorMessage(error, 'The school attendance export could not be downloaded.'));
      },
    });
  }

  sessionSectionLabel(session: AttendanceSessionView): string {
    if (session.section_label) return session.section_label;
    if (session.section) {
      const base = [session.section.grade, session.section.school_class].filter(Boolean).join(' · ');
      return session.section.name ? `${base} / ${session.section.name}` : base;
    }
    const assigned = this.assignedSections().find((sec) => sec.section_id === session.section_id);
    if (assigned) return assigned.label;
    return `Section #${session.section_id}`;
  }

  sessionTypeLabel(session: AttendanceSessionView): string {
    const base = session.session_type.charAt(0).toUpperCase() + session.session_type.slice(1);
    return session.session_type === 'periodic' && session.period_number ? `${base} · P${session.period_number}` : base;
  }

  statusLabel(status: string): string {
    return status.charAt(0).toUpperCase() + status.slice(1);
  }

  sessionCounts(session: AttendanceSessionView): AttendanceSessionSummary {
    if (session.summary) return session.summary;
    const records = session.records ?? [];
    const counts: AttendanceSessionSummary = { total: records.length, present: 0, absent: 0, late: 0, excused: 0 };
    for (const record of records) {
      if (record.status in counts) {
        counts[record.status]++;
      }
    }
    return counts;
  }

  confirmDialogAction(note: string | null): void {
    const action = this.pendingDialogAction;
    if (action) action(note);
  }

  closeDialog(): void {
    this.activeDialog.set(null);
    this.dialogError.set(null);
    this.pendingDialogAction = null;
  }

  private applySectionSelection(nextSectionId: number | null): void {
    const option = nextSectionId === null ? undefined : this.assignedSections().find((item) => item.section_id === nextSectionId);
    this.sectionId = option?.section_id ?? nextSectionId;
    this.schoolId = option?.school_id ?? this.user()?.schools?.[0]?.id ?? null;
    this.editingSessionId.set(null);
    this.hasUnsavedChanges.set(false);
    this.studentSearch.set('');
    this.recordError.set(null);
    this.recordNotice.set(null);
    this.formStateRevision.update((v) => v + 1);
    this.loadRoster();
  }

  private guardUnsavedChanges(proceed: () => void): void {
    if (!this.hasUnsavedChanges()) {
      proceed();
      return;
    }
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Unsaved changes',
      title: 'Discard unsaved attendance marks?',
      message: 'You have unsaved attendance changes in the current form. Continuing will discard those edits.',
      confirmLabel: 'Discard changes',
      tone: 'danger',
    });
    this.pendingDialogAction = () => {
      this.closeDialog();
      this.hasUnsavedChanges.set(false);
      proceed();
    };
  }

  private resetMarksToPresent(): void {
    const nextMarks: Record<number, AttendanceStatus> = {};
    const nextNotes: Record<number, string> = {};
    for (const row of this.rosterRows()) {
      nextMarks[row.enrollmentId] = 'present';
      nextNotes[row.enrollmentId] = '';
    }
    this.marks = nextMarks;
    this.notes = nextNotes;
  }

  private buildPayloadRecords(): Array<{ student_enrollment_id: number; status: AttendanceStatus; notes?: string }> {
    return this.students().flatMap((student) =>
      this.sectionEnrollments(student).map((enrollment) => {
        const note = (this.notes[enrollment.id] ?? '').trim();
        return note
          ? { student_enrollment_id: enrollment.id, status: this.marks[enrollment.id] ?? 'present', notes: note }
          : { student_enrollment_id: enrollment.id, status: this.marks[enrollment.id] ?? 'present' };
      }),
    );
  }

  private mergeKnownSessions(incoming: AttendanceSessionView[]): void {
    const byId = new Map<number, AttendanceSessionView>(this.knownSessions().map((item) => [item.id, item]));
    for (const item of incoming) {
      byId.set(item.id, item);
    }
    this.knownSessions.set([...byId.values()]);
  }

  private isDeniedRecordOfficer(): boolean {
    return this.hasRole('record_officer')
      && !this.isTeacher()
      && !this.isDirector()
      && !this.isStudent()
      && !this.isParent()
      && !this.hasRole('education_officer');
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private normalizeDateOnly(value: string | null | undefined): string {
    const trimmed = (value ?? '').trim();
    const match = /^(\d{4}-\d{2}-\d{2})/.exec(trimmed);
    return match ? match[1] : '';
  }

  private localToday(): string {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
  }

  private dateOffset(days: number): string {
    const date = new Date();
    date.setDate(date.getDate() + days);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
  }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.extractErrorMessage(error, 'Attendance request failed. Check your access and try again.'));
  }

  private extractErrorMessage(error: unknown, fallback: string): string {
    if (error instanceof HttpErrorResponse) {
      const errors = error.error?.errors as Record<string, string[]> | undefined;
      if (errors) {
        const unique = [...new Set(Object.values(errors).flat().filter(Boolean))];
        if (unique.length) return unique.join(' ');
      }
      if (typeof error.error?.message === 'string' && error.error.message.trim()) {
        return error.error.message;
      }
    }
    return error instanceof Error ? error.message : fallback;
  }
}
