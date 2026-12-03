import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { environment } from '../../../environments/environment';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AcademicOptions, StudentApiService, StudentView } from '../students/student-api.service';

interface AttendanceSessionView {
  id: number; section_id: number; attendance_date: string; session_type: string; status: string;
  records?: Array<{ student_enrollment_id: number; status: string; student: { first_name: string; last_name: string } }>;
}

interface AttendanceHistoryRecord {
  id: number; attendance_date: string; session_type: string; period_number: number; status: string;
}

interface TeacherAttendanceRecordView {
  id: number;
  attendance_date: string;
  status: string;
  teacher: { id: number; employee_number: string; name: string };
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

@Component({
  selector: 'app-attendance-workspace',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School operations</p><h1>Attendance</h1></div><button type="button" class="secondary" (click)="refresh()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (busy()) { <p role="status">Loading attendance…</p> }
      @if (canSchoolReport()) {
        <section class="panel">
          <h2>School attendance report</h2>
          <form class="form-grid" (ngSubmit)="loadSchoolReport()">
            @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> } @else { <label>School<select name="reportSchool" [(ngModel)]="reportSchoolId" required><option [ngValue]="null">Choose a school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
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
          @if (isParent()) { <label>Child<select name="child" [ngModel]="historyStudentId()" (ngModelChange)="loadHistory($event)"><option [ngValue]="null">Choose a child</option>@for (child of children(); track child.id) { <option [ngValue]="child.id">{{ child.first_name }} {{ child.last_name }} · {{ child.registration_number }}</option> }</select></label> }
          @if (!history().length && !busy()) { <p class="empty">No submitted or approved attendance records are available.</p> }
          <div class="table-wrap"><table><thead><tr><th>Date</th><th>Session</th><th>Period</th><th>Status</th></tr></thead><tbody>@for (record of history(); track record.id) { <tr><td>{{ record.attendance_date }}</td><td>{{ record.session_type }}</td><td>{{ record.period_number || '—' }}</td><td>{{ record.status }}</td></tr> }</tbody></table></div>
        </section>
      } @else {
      @if (canRecord()) {
        <section class="panel">
          <h2>Record a section attendance session</h2>
          <div class="form-grid">
            @if (isTeacher()) {
              <label>Assigned section<select name="assignment" [(ngModel)]="assignmentKey" (ngModelChange)="assignmentChanged()"><option value="">Choose assignment</option>@for (assignment of assignments(); track assignment.section_id + ':' + assignment.subject_id) { <option [value]="key(assignment)">{{ assignment.grade }} · {{ assignment.school_class }} / {{ assignment.section }} · {{ assignment.subject }}</option> }</select></label>
            } @else {
              @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> } @else { <label>School<select name="schoolId" [(ngModel)]="schoolId" (ngModelChange)="loadOptions()"><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
              @if (options(); as setup) { <label>Section<select name="sectionId" [(ngModel)]="sectionId" (ngModelChange)="loadRoster()"><option [ngValue]="null">Choose section</option>@for (schoolClass of setup.classes; track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.grade_level.name }} · {{ schoolClass.name }} / {{ section.name }}</option> } }</select></label> }
            }
            <label>Date<input type="date" name="date" [(ngModel)]="attendanceDate" required></label>
            <label>Session type<select name="sessionType" [(ngModel)]="sessionType"><option value="daily">Daily</option><option value="periodic">Periodic</option><option value="homeroom">Homeroom</option></select></label>
            @if (sessionType === 'periodic') { <label>Period number<input type="number" name="periodNumber" min="1" [(ngModel)]="periodNumber" required></label> }
          </div>
          @if (students().length) {
            <div class="table-wrap"><table><thead><tr><th>Student</th><th>Registration</th><th>Attendance</th></tr></thead><tbody>
              @for (student of students(); track student.id) { @for (enrollment of student.enrollments; track enrollment.id) {
                <tr><td>{{ student.first_name }} {{ student.last_name }}</td><td>{{ student.registration_number }}</td><td><select [name]="'status-' + enrollment.id" [(ngModel)]="marks[enrollment.id]"><option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="excused">Excused</option></select></td></tr>
              } }
            </tbody></table></div>
            <button type="button" (click)="createSession()" [disabled]="busy()">Save attendance draft</button>
          } @else { <p class="empty">Choose one of your assigned sections to load its active students.</p> }
        </section>
      }
      @if (isRecordOfficer()) {
        <section class="panel">
          <h2>Teacher daily attendance</h2>
          <p class="help">Record attendance for a teacher at your assigned school. The school is taken from your account assignment.</p>
          @if (teacherAttendanceError()) { <p class="notice error" role="alert">{{ teacherAttendanceError() }}</p> }
          @if (teacherAttendanceNotice()) { <p class="notice success" role="status">{{ teacherAttendanceNotice() }}</p> }
          <form class="form-grid" (ngSubmit)="recordTeacherAttendance()">
            <label>Teacher
              <select name="teacherAttendanceTeacher" [(ngModel)]="teacherAttendanceTeacherId" required>
                <option [ngValue]="null">Choose a teacher</option>
                @for (teacher of options()?.teachers ?? []; track teacher.id) {
                  <option [ngValue]="teacher.id">{{ teacher.first_name }} {{ teacher.last_name }} · {{ teacher.employee_number }}</option>
                }
              </select>
            </label>
            <label>Date<input type="date" name="teacherAttendanceDate" [(ngModel)]="teacherAttendanceDate" [max]="today" required></label>
            <label>Status<select name="teacherAttendanceStatus" [(ngModel)]="teacherAttendanceStatus" required>
              <option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="excused">Excused</option>
            </select></label>
            <div><button type="submit" [disabled]="teacherAttendanceLoading() || !teacherAttendanceTeacherId">{{ teacherAttendanceLoading() ? 'Saving…' : 'Record teacher attendance' }}</button></div>
          </form>
          <h3>Recorded teacher attendance</h3>
          @if (teacherAttendanceLoading()) { <p role="status">Loading teacher attendance…</p> }
          @if (!teacherAttendanceRecords().length && !teacherAttendanceLoading()) { <p class="empty">No teacher attendance records are available for this school.</p> }
          @if (teacherAttendanceRecords().length) {
            <div class="table-wrap"><table><thead><tr><th>Date</th><th>Teacher</th><th>Employee number</th><th>Status</th></tr></thead><tbody>
              @for (record of teacherAttendanceRecords(); track record.id) {
                <tr><td>{{ record.attendance_date }}</td><td>{{ record.teacher.name }}</td><td>{{ record.teacher.employee_number }}</td><td>{{ record.status }}</td></tr>
              }
            </tbody></table></div>
          }
        </section>
      }
      <section class="panel"><h2>Attendance sessions</h2>
        @if (!sessions().length && !busy()) { <p class="empty">No attendance sessions are available to your account.</p> }
        <div class="table-wrap"><table><thead><tr><th>Date</th><th>Section</th><th>Type</th><th>Status</th><th>Action</th></tr></thead><tbody>
          @for (session of sessions(); track session.id) { <tr><td>{{ session.attendance_date }}</td><td>{{ session.section_id }}</td><td>{{ session.session_type }}</td><td>{{ session.status }}</td><td>
            @if (isDirector() && session.status === 'submitted') { <button type="button" (click)="review(session, 'approved')">Approve</button><button type="button" class="secondary" (click)="review(session, 'rejected')">Reject</button> }
            @else if (canRecord() && session.status === 'draft') { <button type="button" (click)="submit(session)">Submit for review</button> }
            @else { <span>—</span> }
          </td></tr> }
        </tbody></table></div>
      </section>
      }
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class AttendanceWorkspaceComponent {
  private readonly http = inject(HttpClient);
  private readonly studentsApi = inject(StudentApiService);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly auth = inject(AuthService);
  private readonly api = `${environment.apiUrl}/attendance/sessions`;
  private readonly user = computed(() => this.auth.currentUser());
  readonly canRecord = computed(() => this.hasRole('teacher') || this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canSchoolReport = computed(() => this.hasRole('record_officer') || this.isDirector());
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly historyOnly = computed(() => this.isStudent() || this.isParent());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly students = signal<StudentView[]>([]);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly sessions = signal<AttendanceSessionView[]>([]);
  readonly children = signal<Array<{ id: number; registration_number: string; first_name: string; last_name: string }>>([]);
  readonly history = signal<AttendanceHistoryRecord[]>([]);
  readonly historyStudentId = signal<number | null>(null);
  private readonly ownStudentId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly reportLoading = signal(false);
  readonly schoolReport = signal<SchoolAttendanceReport | null>(null);
  readonly reportError = signal<string | null>(null);
  readonly teacherAttendanceRecords = signal<TeacherAttendanceRecordView[]>([]);
  readonly teacherAttendanceLoading = signal(false);
  readonly teacherAttendanceError = signal<string | null>(null);
  readonly teacherAttendanceNotice = signal<string | null>(null);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  schoolId: number | null = this.user()?.schools?.[0]?.id ?? null;
  reportSchoolId: number | null = this.user()?.schools?.[0]?.id ?? null;
  reportFromDate = this.dateOffset(-30);
  reportToDate = new Date().toISOString().slice(0, 10);
  sectionId: number | null = null;
  attendanceDate = new Date().toISOString().slice(0, 10);
  readonly today = new Date().toISOString().slice(0, 10);
  teacherAttendanceTeacherId: number | null = null;
  teacherAttendanceDate = new Date().toISOString().slice(0, 10);
  teacherAttendanceStatus: 'present' | 'absent' | 'late' | 'excused' = 'present';
  sessionType: 'daily' | 'periodic' | 'homeroom' = 'daily';
  periodNumber: number | null = null;
  marks: Record<number, 'present' | 'absent' | 'late' | 'excused'> = {};
  assignmentKey = '';

  constructor() {
    this.refresh();
    if (this.isTeacher()) {
      this.assessmentsApi.options().subscribe({
        next: (response) => {
          this.assignments.set(response.data.assignments);
          if (response.data.assignments[0]) {
            this.assignmentKey = this.key(response.data.assignments[0]);
            this.assignmentChanged();
          }
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (!this.historyOnly()) {
      this.loadOptions();
      if (this.isRecordOfficer()) {
        this.loadTeacherAttendance();
      }
    }
  }

  assignedSchoolName(): string { return this.schools()[0]?.name ?? 'Not assigned'; }

  refresh(): void {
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

    this.busy.set(true);
    this.http.get<{ data: AttendanceSessionView[] }>(this.api, { params: new HttpParams().set('per_page', 50) }).subscribe({
      next: (response) => { this.sessions.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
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
        this.reportError.set(error instanceof Error ? error.message : 'The school attendance report could not be loaded.');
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
        this.reportError.set(error instanceof Error ? error.message : 'The school attendance export could not be downloaded.');
      },
    });
  }

  loadRoster(): void {
    if (!this.schoolId || !this.sectionId) return;
    this.busy.set(true);
    const filters = this.isRecordOfficer()
      ? { section_id: this.sectionId, per_page: 100 }
      : { school_id: this.schoolId, section_id: this.sectionId, per_page: 100 };
    this.studentsApi.list(filters).subscribe({
      next: (response) => {
        this.students.set(response.data);
        this.marks = Object.fromEntries(response.data.flatMap((student) => student.enrollments.map((enrollment) => [enrollment.id, 'present' as const] as const)));
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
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
    this.schoolId = assignment?.school_id ?? null;
    this.sectionId = assignment?.section_id ?? null;
    this.loadRoster();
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
    const records = this.students().flatMap((student) => student.enrollments.map((enrollment) => ({
      student_enrollment_id: enrollment.id,
      status: this.marks[enrollment.id] ?? 'present',
    })));
    if (!this.sectionId || !records.length) return;
    this.busy.set(true);
    this.http.post(this.api, { section_id: this.sectionId, attendance_date: this.attendanceDate, session_type: this.sessionType, period_number: this.sessionType === 'periodic' ? this.periodNumber : null, records }).subscribe({
      next: () => { this.notice.set('Attendance saved as a draft.'); this.students.set([]); this.refresh(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadTeacherAttendance(): void {
    this.teacherAttendanceLoading.set(true);
    this.teacherAttendanceError.set(null);
    this.http.get<{ data: TeacherAttendanceRecordView[] }>(`${environment.apiUrl}/attendance/teachers`, {
      params: new HttpParams().set('per_page', 100),
    }).subscribe({
      next: (response) => {
        this.teacherAttendanceRecords.set(response.data);
        this.teacherAttendanceLoading.set(false);
      },
      error: (error: unknown) => {
        this.teacherAttendanceLoading.set(false);
        this.teacherAttendanceError.set(error instanceof Error ? error.message : 'Teacher attendance could not be loaded.');
      },
    });
  }

  recordTeacherAttendance(): void {
    if (!this.teacherAttendanceTeacherId || !this.teacherAttendanceDate) {
      this.teacherAttendanceError.set('Choose a teacher and attendance date.');
      return;
    }

    this.teacherAttendanceLoading.set(true);
    this.teacherAttendanceError.set(null);
    this.teacherAttendanceNotice.set(null);
    this.http.post(`${environment.apiUrl}/attendance/teachers`, {
      teacher_id: this.teacherAttendanceTeacherId,
      attendance_date: this.teacherAttendanceDate,
      status: this.teacherAttendanceStatus,
    }).subscribe({
      next: () => {
        this.teacherAttendanceLoading.set(false);
        this.teacherAttendanceNotice.set('Teacher attendance recorded.');
        this.loadTeacherAttendance();
      },
      error: (error: unknown) => {
        this.teacherAttendanceLoading.set(false);
        this.teacherAttendanceError.set(error instanceof Error ? error.message : 'Teacher attendance could not be recorded.');
      },
    });
  }

  review(session: AttendanceSessionView, decision: 'approved' | 'rejected'): void {
    const reviewNote = window.prompt(decision === 'rejected' ? 'Reason for rejection:' : 'Review note (optional):');
    if (reviewNote === null) return;
    this.http.post(`${this.api}/${session.id}/review`, { decision, review_note: reviewNote || null }).subscribe({
      next: () => { this.notice.set(`Attendance ${decision}.`); this.refresh(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  submit(session: AttendanceSessionView): void {
    if (!window.confirm('Submit this attendance session for director review?')) return;
    this.http.post(`${this.api}/${session.id}/submit`, {}).subscribe({
      next: () => { this.notice.set('Attendance submitted for review.'); this.refresh(); },
      error: (error: unknown) => this.fail(error),
    });
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }
  private dateOffset(days: number): string { const date = new Date(); date.setDate(date.getDate() + days); return date.toISOString().slice(0, 10); }
  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(error instanceof Error ? error.message : 'Attendance request failed. Check your access and try again.');
  }
}
