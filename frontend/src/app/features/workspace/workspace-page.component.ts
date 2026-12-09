import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { forkJoin, of } from 'rxjs';
import { catchError, switchMap } from 'rxjs/operators';
import { AuthService } from '../../core/auth/auth.service';
import { EmsUser } from '../../core/auth/auth.models';
import { environment } from '../../../environments/environment';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssignmentApiService } from '../assignments/assignment-api.service';
import { CommunicationApiService, EmsAnnouncement } from '../communication/communication-api.service';
import { RegionalAttendanceReport, RegionalPeriod, RegionalReport, RegionalReportingService } from '../reports/regional-reporting.service';
import { StudentApiService } from '../students/student-api.service';
import { TimetableApiService, TimetableView } from '../timetables/timetable-api.service';
import { subjectToneFor } from '../../shared/subject-tone';

interface DashboardMetric {
  label: string;
  value: number;
  displayValue?: string;
  suffix?: string;
  detail: string;
  icon: string;
  tone: 'brand' | 'gold' | 'blue' | 'green';
}

interface OfficerDashboardAnalytics {
  accessLevelLabel: string;
  period: RegionalPeriod | null;
  overallSubjectAvg: number | null;
  subjects: Array<{ name: string; code: string; averagePercent: number; studentCount: number; schoolCount: number }>;
  attendance: RegionalAttendanceReport | null;
  unmappedTermCount: number;
}

const DASHBOARD_ICONS = {
  shield: 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3zM9 12l2 2 4-4',
  refresh: 'M20 11a8 8 0 00-14-4L4 9M4 4v5h5M4 13a8 8 0 0014 4l2-2M20 20v-5h-5',
  message: 'M4 5h16v11H9l-5 4V5z',
  layers: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5',
  clipboard: 'M9 4h6v3H9zM7 5H6a1 1 0 00-1 1v14a1 1 0 001 1h12a1 1 0 001-1V6a1 1 0 00-1-1h-1M9 12h6M9 16h4',
  book: 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2V5zM4 19a2 2 0 012-2h13',
  users: 'M16 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7M21 20v-1a4 4 0 00-3-3.9M16 4.2a3.5 3.5 0 010 6.6',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  clock: 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
  award: 'M12 14a5 5 0 100-10 5 5 0 000 10zM8.5 13.5L7 21l5-3 5 3-1.5-7.5',
} as const;

interface AttendanceSummaryPage {
  meta: { total: number };
}

interface DashboardLink {
  label: string;
  detail: string;
  path: string;
  queryParams?: Record<string, string>;
  icon: string;
}

@Component({
  selector: 'app-workspace-page',
  standalone: true,
  imports: [DatePipe, DecimalPipe, RouterLink],
  template: `
    @if (authService.currentUser(); as user) {
      <main class="workspace-shell">
        <section class="workspace-main">
          <div class="dashboard-content">
            <section class="welcome-banner">
              <div class="welcome-top">
                <div class="welcome-copy">
                  <p class="eyebrow">{{ primaryRole(user.roles) }} workspace</p>
                  <h1>Good to see you, <span class="welcome-name">{{ firstName(user.name) }}.</span></h1>
                  <p>{{ welcomeDescription(user.roles) }}</p>
                  @if (user.roles.includes('record_officer')) { <p class="assigned-school">Assigned school: <strong>{{ user.schools?.[0]?.name ?? 'No school assigned' }}</strong></p> }
                  @if (user.roles.includes('education_officer')) { <p class="assigned-school">Access level: <strong>{{ officerScopeLabel(user) }}</strong></p> }
                  <div class="role-list" aria-label="Assigned roles">@for (role of user.roles; track role) { <span>{{ roleLabel(role) }}</span> }</div>
                </div>
                <div class="welcome-art" aria-hidden="true">
                  <img class="welcome-illustration" src="images/dashboard-book.svg" alt="" width="260" height="200" decoding="async" />
                </div>
              </div>
              @if (showTodaySchedule(user)) {
                <section class="today-schedule" aria-labelledby="today-schedule-title">
                  <div class="today-schedule-heading">
                    <div><p class="eyebrow">{{ todayLabel }}</p><h2 id="today-schedule-title">Today’s classes</h2></div>
                    <a routerLink="/timetable">Full timetable <span aria-hidden="true">→</span></a>
                  </div>
                  @if (todayLoading()) { <p class="today-schedule-state" role="status">Loading your approved timetable…</p> }
                  @else if (todayError()) { <p class="today-schedule-state" role="alert">{{ todayError() }}</p> }
                  @else if (todayEntries().length) {
                    <div class="today-period-grid">
                      @for (entry of todayEntries(); track entry.id) {
                        <article class="today-period" [attr.data-subject-tone]="subjectTone(entry.subject)">
                          <span class="today-period-number">Period {{ entry.period_number }}</span>
                          <strong>{{ entry.subject }}</strong>
                          <time>{{ formatTime(entry.starts_at) }}–{{ formatTime(entry.ends_at) }}</time>
                          <small>{{ entry.grade }} · {{ entry.school_class }} / {{ entry.section }}</small>
                          <small>{{ entry.teacher.name }}</small>
                        </article>
                      }
                    </div>
                  } @else {
                    <p class="today-schedule-state">No approved classes are scheduled for you today.</p>
                  }
                </section>
              }
            </section>

            @if (user.roles.includes('system_admin')) {
              <section class="admin-notice"><span class="admin-lock" aria-hidden="true"><svg viewBox="0 0 24 24"><path [attr.d]="icons.shield" /></svg></span><div><strong>Access administration</strong><p>Manage staff accounts, roles, and authorized scope. Academic records, attendance, results, and approvals are not part of this account.</p></div><a routerLink="/admin/accounts">Open account management <span>→</span></a></section>
            } @else {
              <section class="dashboard-section" aria-labelledby="overview-title">
                <div class="section-heading"><div><p class="eyebrow">At a glance</p><h2 id="overview-title">Your current overview</h2><p>Live totals from the records available to your role.</p></div><button type="button" class="refresh-button secondary" (click)="loadDashboard()" [disabled]="dashboardLoading()"><svg class="refresh-icon" viewBox="0 0 24 24" aria-hidden="true"><path [attr.d]="icons.refresh" /></svg> Refresh</button></div>
                @if (dashboardLoading()) { <p class="loading-state" role="status"><span class="loader"></span>Loading your authorized system data…</p> }
                @if (dashboardError()) { <p class="dashboard-error" role="alert">{{ dashboardError() }}</p> }
                @if (dashboardMetrics().length) { <div class="metric-grid">@for (metric of dashboardMetrics(); track metric.label) { <article class="metric-card" [attr.data-tone]="metric.tone"><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path [attr.d]="metric.icon" /></svg></span><div class="metric-body"><strong>@if (metric.displayValue !== undefined) { {{ metric.displayValue }} } @else { {{ metric.value | number }}{{ metric.suffix ?? '' }} }</strong><small>{{ metric.label }}</small><span>{{ metric.detail }}</span></div></article> }</div> }
              </section>

              @if (user.roles.includes('education_officer') && officerAnalytics(); as analytics) {
                <div class="dashboard-lower-grid" aria-label="Education Officer statistical analytics">
                  <section class="workspace-links-card" aria-labelledby="officer-academic-title">
                    <div class="updates-heading">
                      <div>
                        <p class="eyebrow">{{ analytics.period ? analytics.period.label : analytics.accessLevelLabel }}</p>
                        <h2 id="officer-academic-title">Academic analytics</h2>
                      </div>
                      <a routerLink="/regional-reporting" [queryParams]="{ section: 'academic' }">Open academic report <span>→</span></a>
                    </div>
                    @if (analytics.unmappedTermCount > 0) {
                      <p class="loading-state">{{ analytics.unmappedTermCount }} school term(s) excluded until mapped to a reporting period.</p>
                    }
                    @if (!analytics.subjects.length) {
                      <p class="loading-state">No published mapped subject marks are available for the latest period yet.</p>
                    } @else {
                      <div class="analytics-bars">
                        @for (subject of analytics.subjects; track subject.code) {
                          <div class="analytics-bar-row">
                            <div class="analytics-bar-meta">
                              <strong>{{ subject.name }}</strong>
                              <span>{{ subject.averagePercent | number:'1.0-2' }}% · {{ subject.studentCount }} students · {{ subject.schoolCount }} {{ subject.schoolCount === 1 ? 'school' : 'schools' }}</span>
                            </div>
                            <div class="analytics-track" role="progressbar" [attr.aria-valuenow]="subject.averagePercent" aria-valuemin="0" aria-valuemax="100">
                              <span class="analytics-fill" [style.width.%]="clampPercent(subject.averagePercent)"></span>
                            </div>
                          </div>
                        }
                      </div>
                    }
                  </section>

                  <section class="updates-card" aria-labelledby="officer-attendance-title">
                    <div class="updates-heading">
                      <div>
                        <p class="eyebrow">Approved sessions only</p>
                        <h2 id="officer-attendance-title">Attendance analytics</h2>
                      </div>
                      <a routerLink="/regional-reporting" [queryParams]="{ section: 'attendance' }">Filter &amp; export <span>→</span></a>
                    </div>
                    @if (analytics.attendance?.coverage; as cov) {
                      <p class="loading-state">Coverage: {{ cov.sections_with_approved_sessions }} / {{ cov.eligible_section_count }} sections with approved sessions@if (cov.non_approved_sessions.total > 0) { · {{ cov.non_approved_sessions.total }} unapproved excluded }.</p>
                    }
                    @if (!analytics.attendance || analytics.attendance.totals.attendance_record_count === 0) {
                      <p class="loading-state">No approved attendance records are recorded inside this reporting period yet.</p>
                    } @else {
                      <div class="analytics-bars">
                        @for (item of attendanceBreakdown(analytics.attendance); track item.label) {
                          <div class="analytics-bar-row">
                            <div class="analytics-bar-meta">
                              <strong>{{ item.label }}</strong>
                              <span>{{ item.count | number }} ({{ item.percent | number:'1.0-1' }}%)</span>
                            </div>
                            <div class="analytics-track">
                              <span class="analytics-fill" [attr.data-tone]="item.tone" [style.width.%]="clampPercent(item.percent)"></span>
                            </div>
                          </div>
                        }
                      </div>
                    }
                  </section>
                </div>
              }

              <div class="dashboard-lower-grid" [style.grid-template-columns]="user.roles.includes('education_officer') ? '1fr' : null">
                <section class="workspace-links-card" aria-labelledby="workspace-links-title">
                  <div class="updates-heading"><div><p class="eyebrow">Your role, your tools</p><h2 id="workspace-links-title">Continue your work</h2></div></div>
                  <nav class="workspace-shortcuts" aria-label="Role-authorized workspace pages">
                    @for (link of dashboardLinks(user.roles); track (link.path + '-' + link.label)) {
                      <a class="workspace-shortcut" [routerLink]="link.path" [queryParams]="link.queryParams"><span class="shortcut-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path [attr.d]="link.icon" /></svg></span><span><strong>{{ link.label }}</strong><small>{{ link.detail }}</small></span><span class="shortcut-arrow" aria-hidden="true">→</span></a>
                    }
                  </nav>
                </section>
                @if (!user.roles.includes('education_officer')) {
                  <section class="updates-card" aria-labelledby="announcements-title"><div class="updates-heading"><div><p class="eyebrow">From your community</p><h2 id="announcements-title">Recent announcements</h2></div><a routerLink="/announcements">Open announcements <span>→</span></a></div>
                  @if (announcementLoading()) { <p class="loading-state" role="status">Loading announcements…</p> }
                  @if (announcementError()) { <p class="dashboard-error" role="alert">{{ announcementError() }}</p> }
                  @if (announcements().length) { <div class="announcement-list">@for (announcement of announcements(); track announcement.id) { <article class="announcement-item"><span class="announcement-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path [attr.d]="icons.message" /></svg></span><div><strong>{{ announcement.title }}</strong><small>{{ announcement.school.name }} · {{ announcement.published_at | date:'mediumDate' }}</small></div><span class="announcement-chevron" aria-hidden="true">›</span></article> }</div> } @else if (!announcementLoading() && !announcementError()) { <div class="empty-announcements"><span aria-hidden="true">✦</span><p>There are no announcements for your roles and permitted schools yet.</p></div> }
                  </section>
                }
              </div>
            }
            <footer class="dashboard-footer"><span>Education Management System</span><span>Your access follows your assigned role and scope.</span></footer>
          </div>
        </section>
      </main>
    }
  `,
  styleUrl: './workspace-page.component.scss',
})
export class WorkspacePageComponent {
  readonly icons = DASHBOARD_ICONS;
  readonly authService = inject(AuthService);
  private readonly http = inject(HttpClient);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly assignmentsApi = inject(AssignmentApiService);
  private readonly communicationApi = inject(CommunicationApiService);
  private readonly regionalReportingApi = inject(RegionalReportingService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly timetableApi = inject(TimetableApiService);
  private readonly user = computed(() => this.authService.currentUser());
  readonly today = new Date();
  readonly dashboardMetrics = signal<DashboardMetric[]>([]);
  readonly officerAnalytics = signal<OfficerDashboardAnalytics | null>(null);
  readonly dashboardLoading = signal(false);
  readonly dashboardError = signal<string | null>(null);
  readonly announcements = signal<EmsAnnouncement[]>([]);
  readonly announcementLoading = signal(false);
  readonly announcementError = signal<string | null>(null);
  readonly todayEntries = signal<TimetableView[]>([]);
  readonly todayLoading = signal(false);
  readonly todayError = signal<string | null>(null);
  readonly todayLabel = new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date());

  constructor() {
    this.loadDashboard();
  }

  roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  primaryRole(roles: string[]): string {
    return this.roleLabel(roles[0] ?? 'EMS member');
  }

  initials(name: string): string {
    return name.trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('').toUpperCase();
  }

  firstName(name: string): string {
    return name.trim().split(/\s+/)[0] ?? name;
  }

  subjectTone(subject: string): string {
    return subjectToneFor(subject);
  }

  formatTime(value: string): string {
    const [hours, minutes] = value.split(':').map(Number);
    const date = new Date();
    date.setHours(hours, minutes, 0, 0);
    return new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' }).format(date);
  }

  showTodaySchedule(user: EmsUser): boolean {
    const weekday = new Date().getDay();
    return weekday >= 1 && weekday <= 6 && user.roles.some((role) => ['teacher', 'student', 'parent'].includes(role));
  }

  welcomeDescription(roles: string[]): string {
    if (roles.includes('teacher')) return 'Your teaching day, learning work, and school updates in one place.';
    if (roles.includes('student')) return 'Your classes, assignments, published results, and school updates.';
    if (roles.includes('parent')) return 'Your children’s school schedule, learning updates, and results.';
    if (roles.includes('record_officer')) return 'Student records and school operations for your assigned school.';
    if (roles.includes('director')) return 'Review school activity, approvals, and academic progress.';
    if (roles.includes('education_officer')) return 'Regional oversight and school information within your authorized scope.';
    return 'Manage staff access and authorized account scope.';
  }

  dashboardLinks(roles: string[]): DashboardLink[] {
    if (roles.includes('system_admin')) return [
      { label: 'Accounts & Access', detail: 'Manage staff roles and scope', path: '/admin/accounts', icon: DASHBOARD_ICONS.users },
      { label: 'Create Account', detail: 'Add an authorized staff account', path: '/admin/accounts/create', icon: DASHBOARD_ICONS.clipboard },
      { label: 'Audit Log', detail: 'Review immutable account activity', path: '/admin/audit-log', icon: DASHBOARD_ICONS.layers },
    ];
    if (roles.includes('record_officer')) return [
      { label: 'Students', detail: 'Registration and authorized roster', path: '/students', icon: DASHBOARD_ICONS.users },
      { label: 'Classes', detail: 'Sections and subject setup', path: '/classes', icon: DASHBOARD_ICONS.layers },
      { label: 'Timetable', detail: 'School schedule and approval status', path: '/timetable', icon: DASHBOARD_ICONS.clock },
    ];
    if (roles.includes('teacher')) return [
      { label: 'Assessments & results', detail: 'Enter and submit class results', path: '/assessments', icon: DASHBOARD_ICONS.clipboard },
      { label: 'Assignments', detail: 'Create class work and review submissions', path: '/assignments', icon: DASHBOARD_ICONS.book },
      { label: 'Attendance', detail: 'Record and submit assigned class attendance', path: '/attendance', icon: DASHBOARD_ICONS.check },
    ];
    if (roles.includes('director')) return [
      { label: 'Assessments & results', detail: 'Review and publish submitted results', path: '/assessments', icon: DASHBOARD_ICONS.clipboard },
      { label: 'Attendance', detail: 'Review submitted attendance', path: '/attendance', icon: DASHBOARD_ICONS.check },
      { label: 'Timetable', detail: 'Review school schedules', path: '/timetable', icon: DASHBOARD_ICONS.clock },
    ];
    if (roles.includes('education_officer')) return [
      { label: 'Regional reporting', detail: 'Overview, filters, and period management', path: '/regional-reporting', icon: DASHBOARD_ICONS.layers },
      { label: 'Enrollment analytics', detail: 'Counts by school, grade, and period trends', path: '/regional-reporting', queryParams: { section: 'enrollment' }, icon: DASHBOARD_ICONS.users },
      { label: 'Academic performance', detail: 'Published mapped subject & school comparisons', path: '/regional-reporting', queryParams: { section: 'academic' }, icon: DASHBOARD_ICONS.award },
      { label: 'Attendance analytics', detail: 'Approved sessions, coverage, and trends', path: '/regional-reporting', queryParams: { section: 'attendance' }, icon: DASHBOARD_ICONS.check },
      { label: 'Reports & exports', detail: 'Preview and export aggregate CSV reports', path: '/regional-reporting', queryParams: { section: 'reports' }, icon: DASHBOARD_ICONS.clipboard },
      { label: 'Messages', detail: 'Message authorized school Directors', path: '/communication', icon: DASHBOARD_ICONS.message },
      { label: 'Notifications', detail: 'View alerts and reporting updates', path: '/notifications', icon: DASHBOARD_ICONS.shield },
    ];
    return [
      { label: 'Assessments & results', detail: 'View published results', path: '/assessments', icon: DASHBOARD_ICONS.award },
      { label: 'Assignments', detail: 'View work for your active enrollment', path: '/assignments', icon: DASHBOARD_ICONS.book },
      { label: 'Timetable', detail: 'View approved class schedules', path: '/timetable', icon: DASHBOARD_ICONS.clock },
    ];
  }

  loadDashboard(): void {
    const user = this.user();
    if (!user || user.roles.includes('system_admin')) {
      this.dashboardLoading.set(false);
      this.announcements.set([]);
      this.announcementLoading.set(false);
      this.todayEntries.set([]);
      this.todayLoading.set(false);
      return;
    }

    if (!user.roles.includes('education_officer')) {
      this.loadAnnouncements();
    } else {
      this.announcements.set([]);
      this.announcementLoading.set(false);
    }
    this.loadTodaySchedule(user);
    this.dashboardLoading.set(true);
    this.dashboardError.set(null);
    this.dashboardMetrics.set([]);
    this.officerAnalytics.set(null);

    if (user.roles.includes('teacher')) {
      forkJoin({
        assignments: this.assessmentsApi.options(),
        assessments: this.assessmentsApi.assessments(undefined, 1),
        tasks: this.assignmentsApi.index({ per_page: 1 }),
      }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Assigned class subjects', value: data.assignments.data.assignments.length, detail: 'Teaching assignments in your authorized school scope.', icon: DASHBOARD_ICONS.layers, tone: 'brand' },
          { label: 'Assessment records', value: data.assessments.meta.total, detail: 'Assessments visible to your teacher account.', icon: DASHBOARD_ICONS.clipboard, tone: 'gold' },
          { label: 'Assignments', value: data.tasks.meta.total, detail: 'Assignment records in your assigned classes.', icon: DASHBOARD_ICONS.book, tone: 'blue' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('director')) {
      forkJoin({
        students: this.studentsApi.list({ per_page: 1 }),
        schedules: this.timetableApi.index({ per_page: 1 }),
        results: this.assessmentsApi.reviewQueue('submitted', 1),
        attendance: this.http.get<AttendanceSummaryPage>(`${environment.apiUrl}/attendance/sessions`, { params: { status: 'submitted', per_page: 1 } }),
      }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Student records', value: data.students.meta.total, detail: `Records at ${user.schools?.[0]?.name ?? 'your assigned school'}.`, icon: DASHBOARD_ICONS.users, tone: 'brand' },
          { label: 'Result batches to review', value: data.results.meta.total, detail: 'Submitted assessments in your authorized review scope.', icon: DASHBOARD_ICONS.clipboard, tone: 'gold' },
          { label: 'Attendance sessions to review', value: data.attendance.meta.total, detail: 'Submitted sessions in your authorized schools.', icon: DASHBOARD_ICONS.check, tone: 'blue' },
          { label: 'Timetable entries', value: data.schedules.meta.total, detail: 'Schedule entries in your authorized schools.', icon: DASHBOARD_ICONS.clock, tone: 'green' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('record_officer')) {
      forkJoin({ students: this.studentsApi.list({ per_page: 1 }), schedules: this.timetableApi.index({ per_page: 1 }) }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Student records', value: data.students.meta.total, detail: 'Records in your actively assigned schools.', icon: DASHBOARD_ICONS.users, tone: 'brand' },
          { label: 'Timetable entries', value: data.schedules.meta.total, detail: 'Entries in your permitted school scope.', icon: DASHBOARD_ICONS.clock, tone: 'gold' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('student')) {
      forkJoin({
        results: this.assessmentsApi.myResults(),
        assignments: this.assignmentsApi.index({ per_page: 1 }),
        timetable: this.timetableApi.index({ per_page: 1 }),
      }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Published subject results', value: data.results.data.subject_results.length, detail: 'Results currently published for your account.', icon: DASHBOARD_ICONS.award, tone: 'brand' },
          { label: 'Available assignments', value: data.assignments.meta.total, detail: 'Published assignments for your active enrollment.', icon: DASHBOARD_ICONS.book, tone: 'gold' },
          { label: 'Schedule entries', value: data.timetable.meta.total, detail: 'Approved entries for your enrolled sections.', icon: DASHBOARD_ICONS.clock, tone: 'blue' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('parent')) {
      forkJoin({
        children: this.assessmentsApi.children(),
        assignments: this.assignmentsApi.index({ per_page: 1 }),
        timetable: this.timetableApi.index({ per_page: 1 }),
      }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Linked students', value: data.children.data.length, detail: 'Children linked to your parent account.', icon: DASHBOARD_ICONS.users, tone: 'brand' },
          { label: 'Available assignments', value: data.assignments.meta.total, detail: 'Published assignments for linked active enrollments.', icon: DASHBOARD_ICONS.book, tone: 'gold' },
          { label: 'Schedule entries', value: data.timetable.meta.total, detail: 'Approved schedule entries for linked active enrollments.', icon: DASHBOARD_ICONS.clock, tone: 'blue' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('education_officer')) {
      this.regionalReportingApi.periods().pipe(
        switchMap((periodsResp) => {
          const periodList = periodsResp.data.periods ?? [];
          const activePeriod = this.pickPreferredPeriod(periodList);
          if (!activePeriod) {
            return of({ periodsResp, activePeriod: null as RegionalPeriod | null, summary: null as RegionalReport | null, attendance: null as RegionalAttendanceReport | null });
          }
          return forkJoin({
            summary: this.regionalReportingApi.summary(activePeriod.id),
            attendance: this.regionalReportingApi.attendanceSummary(activePeriod.id).pipe(catchError(() => of(null))),
          }).pipe(
            switchMap((reports) => of({
              periodsResp,
              activePeriod,
              summary: reports.summary.data,
              attendance: reports.attendance?.data ?? null,
            })),
          );
        }),
      ).subscribe({
        next: ({ periodsResp, activePeriod, summary, attendance }) => {
          const scopeLabel = this.officerScopeLabel(user, periodsResp.data.access_level);
          const schoolsCount = periodsResp.data.schools?.length ?? summary?.enrollment.schools.length ?? 0;
          const enrolledTotal = summary?.enrollment.total ?? 0;
          const subjects = summary?.regional_subjects ?? [];
          const totalWeightedStudents = subjects.reduce((sum, item) => sum + item.student_count, 0);
          const overallAvg = totalWeightedStudents > 0
            ? Number((subjects.reduce((sum, item) => sum + item.average_percent * item.student_count, 0) / totalWeightedStudents).toFixed(2))
            : null;
          const attendanceSessions = attendance?.totals.approved_session_count ?? 0;
          const attendanceRecords = attendance?.totals.attendance_record_count ?? 0;
          const coveredSections = attendance?.coverage?.sections_with_approved_sessions;
          const eligibleSections = attendance?.coverage?.eligible_section_count;

          this.officerAnalytics.set({
            accessLevelLabel: scopeLabel,
            period: activePeriod,
            overallSubjectAvg: overallAvg,
            subjects: [...subjects]
              .sort((a, b) => b.average_percent - a.average_percent)
              .slice(0, 5)
              .map((item) => ({
                name: item.subject_name,
                code: item.subject_code,
                averagePercent: item.average_percent,
                studentCount: item.student_count,
                schoolCount: item.represented_school_count,
              })),
            attendance,
            unmappedTermCount: summary?.unmapped_terms.length ?? 0,
          });

          const attendanceDetail = coveredSections !== undefined && eligibleSections !== undefined
            ? `${attendanceRecords} records · ${coveredSections}/${eligibleSections} sections covered`
            : `${attendanceRecords} approved attendance records.`;

          this.finishDashboard([
            { label: 'Enrolled students', value: enrolledTotal, displayValue: activePeriod ? undefined : '—', detail: activePeriod ? `Snapshot in ${activePeriod.label} (${scopeLabel}).` : `No reporting period in ${scopeLabel} yet.`, icon: DASHBOARD_ICONS.users, tone: 'brand' },
            { label: 'Authorized schools', value: schoolsCount, detail: `${periodsResp.data.regions.length ?? 0} authorized region(s) · ${scopeLabel}.`, icon: DASHBOARD_ICONS.layers, tone: 'gold' },
            { label: 'Subject average', value: overallAvg ?? 0, displayValue: overallAvg === null ? '—' : undefined, suffix: overallAvg === null ? '' : '%', detail: totalWeightedStudents > 0 ? `Weighted across ${subjects.length} shared subjects.` : 'No published mapped marks in current period.', icon: DASHBOARD_ICONS.award, tone: 'green' },
            { label: 'Approved attendance', value: attendanceSessions, displayValue: activePeriod ? undefined : '—', detail: attendanceDetail, icon: DASHBOARD_ICONS.check, tone: 'blue' },
          ]);
        },
        error: () => this.failDashboard(),
      });
      return;
    }

    this.dashboardLoading.set(false);
  }

  private loadAnnouncements(): void {
    this.announcementLoading.set(true);
    this.announcementError.set(null);
    this.communicationApi.announcements().subscribe({
      next: (response) => {
        this.announcements.set(response.data.slice(0, 3));
        this.announcementLoading.set(false);
      },
      error: () => {
        this.announcements.set([]);
        this.announcementLoading.set(false);
        this.announcementError.set('Announcements could not be loaded for your account.');
      },
    });
  }

  private loadTodaySchedule(user: EmsUser): void {
    const weekday = new Date().getDay();
    this.todayEntries.set([]);
    this.todayError.set(null);
    if (weekday < 1 || weekday > 6 || !user.roles.some((role) => ['teacher', 'student', 'parent'].includes(role))) {
      this.todayLoading.set(false);
      return;
    }

    this.todayLoading.set(true);
    if (user.roles.includes('parent')) {
      this.assessmentsApi.children().subscribe({
        next: (response) => {
          if (!response.data.length) {
            this.finishTodaySchedule([]);
            return;
          }
          forkJoin(response.data.map((child) => this.timetableApi.index({ student_id: child.id, weekday, per_page: 100 }))).subscribe({
            next: (pages) => this.finishTodaySchedule(pages.flatMap((page) => page.data)),
            error: () => this.failTodaySchedule(),
          });
        },
        error: () => this.failTodaySchedule(),
      });
      return;
    }

    this.timetableApi.index({ weekday, per_page: 100 }).subscribe({
      next: (page) => this.finishTodaySchedule(page.data),
      error: () => this.failTodaySchedule(),
    });
  }

  private finishTodaySchedule(entries: TimetableView[]): void {
    const uniqueEntries = [...new Map(entries.map((entry) => [entry.id, entry])).values()];
    this.todayEntries.set(uniqueEntries.sort((left, right) => left.starts_at.localeCompare(right.starts_at) || left.period_number - right.period_number));
    this.todayLoading.set(false);
  }

  private failTodaySchedule(): void {
    this.todayLoading.set(false);
    this.todayError.set('Today’s timetable could not be loaded. Open the timetable page to try again.');
  }

  private finishDashboard(metrics: DashboardMetric[]): void {
    this.dashboardMetrics.set(metrics);
    this.dashboardLoading.set(false);
  }

  officerScopeLabel(user: EmsUser, fallbackAccessLevel?: string): string {
    const scope = user.education_officer_scope;
    const level = scope?.access_level ?? fallbackAccessLevel ?? 'regional';
    if (level === 'global') return 'Global (all regions)';
    if (level === 'school') {
      const schoolName = scope?.school_name ?? user.schools?.[0]?.name;
      return schoolName ? `School · ${schoolName}` : 'School scope';
    }
    return scope?.region_name ? `Regional · ${scope.region_name}` : 'Regional scope';
  }

  clampPercent(value: number): number {
    if (!Number.isFinite(value)) return 0;
    return Math.max(0, Math.min(100, value));
  }

  attendanceBreakdown(report: RegionalAttendanceReport): Array<{ label: string; count: number; percent: number; tone: string }> {
    const total = report.totals.attendance_record_count;
    const counts = report.totals.records_by_status;
    const rows = [
      { label: 'Present', count: counts.present, tone: 'green' },
      { label: 'Late', count: counts.late, tone: 'gold' },
      { label: 'Excused', count: counts.excused, tone: 'blue' },
      { label: 'Absent', count: counts.absent, tone: 'red' },
    ];
    return rows.map((row) => ({
      ...row,
      percent: total > 0 ? (row.count / total) * 100 : 0,
    }));
  }

  private pickPreferredPeriod(periods: RegionalPeriod[]): RegionalPeriod | null {
    if (!periods.length) return null;
    const today = new Date().toISOString().slice(0, 10);
    const active = periods.filter((p) => p.status === 'active');
    return active.find((p) => p.starts_on <= today && p.ends_on >= today)
      ?? active.find((p) => p.starts_on <= today)
      ?? active[0]
      ?? periods[0];
  }

  private failDashboard(): void {
    this.dashboardMetrics.set([]);
    this.officerAnalytics.set(null);
    this.dashboardLoading.set(false);
    this.dashboardError.set('Some dashboard data could not be loaded. Refresh to try again.');
  }

}
