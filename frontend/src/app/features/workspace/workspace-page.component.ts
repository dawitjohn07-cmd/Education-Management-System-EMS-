import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { AuthService } from '../../core/auth/auth.service';
import { environment } from '../../../environments/environment';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssignmentApiService } from '../assignments/assignment-api.service';
import { CommunicationApiService, EmsAnnouncement } from '../communication/communication-api.service';
import { StudentApiService } from '../students/student-api.service';
import { TimetableApiService } from '../timetables/timetable-api.service';

interface DashboardMetric {
  label: string;
  value: number;
  detail: string;
}

interface AttendanceSummaryPage {
  meta: { total: number };
}

@Component({
  selector: 'app-workspace-page',
  standalone: true,
  imports: [DatePipe, DecimalPipe, RouterLink],
  template: `
    @if (authService.currentUser(); as user) {
      <main class="workspace-shell">
        <section class="workspace-main">
          <header class="topbar"><div><span class="breadcrumb">Workspace</span><span class="breadcrumb-separator">/</span><strong>Overview</strong></div><div class="topbar-actions"><span class="today-label">{{ today | date:'EEEE, d MMMM' }}</span><a routerLink="/account/profile" class="profile-shortcut"><span class="user-avatar small-avatar">{{ initials(user.name) }}</span><span>My profile</span></a></div></header>
          <div class="dashboard-content">
            <section class="welcome-banner">
              <div class="welcome-copy"><p class="eyebrow">{{ primaryRole(user.roles) }} workspace</p><h1>Good to see you, {{ firstName(user.name) }}.</h1><p>Your school tools and updates, organized in one place.</p>@if (user.roles.includes('record_officer')) { <p class="assigned-school">Assigned school: <strong>{{ user.schools?.[0]?.name ?? 'No school assigned' }}</strong></p> }<div class="role-list" aria-label="Assigned roles">@for (role of user.roles; track role) { <span>{{ roleLabel(role) }}</span> }</div></div>
              <div class="welcome-art" aria-hidden="true"><span class="welcome-orbit orbit-outer"></span><span class="welcome-orbit orbit-inner"></span><span class="welcome-book">✦</span><span class="welcome-spark spark-one">✳</span><span class="welcome-spark spark-two">✦</span></div>
            </section>

            @if (user.roles.includes('system_admin')) {
              <section class="admin-notice"><span class="admin-lock" aria-hidden="true">◇</span><div><strong>Access administration</strong><p>Manage staff accounts, roles, and authorized scope. Academic records, attendance, results, and approvals are not part of this account.</p></div><a routerLink="/admin/accounts">Open account management <span>→</span></a></section>
            } @else {
              <section class="dashboard-section" aria-labelledby="overview-title">
                <div class="section-heading"><div><p class="eyebrow">At a glance</p><h2 id="overview-title">Your current overview</h2><p>Live totals from the records available to your role.</p></div><button type="button" class="refresh-button" (click)="loadDashboard()" [disabled]="dashboardLoading()"><span aria-hidden="true">↻</span> Refresh</button></div>
                @if (dashboardLoading()) { <p class="loading-state" role="status"><span class="loader"></span>Loading your authorized system data…</p> }
                @if (dashboardError()) { <p class="dashboard-error" role="alert">{{ dashboardError() }}</p> }
                @if (dashboardMetrics().length) { <div class="metric-grid">@for (metric of dashboardMetrics(); track metric.label) { <article class="metric-card"><span class="metric-decoration" aria-hidden="true"></span><small>{{ metric.label }}</small><strong>{{ metric.value | number }}</strong><span>{{ metric.detail }}</span></article> }</div> }
              </section>

              <section class="updates-card" aria-labelledby="announcements-title"><div class="updates-heading"><div><p class="eyebrow">From your community</p><h2 id="announcements-title">Recent announcements</h2></div><a routerLink="/communication">Open communication <span>→</span></a></div>
                @if (announcementLoading()) { <p class="loading-state" role="status">Loading announcements…</p> }
                @if (announcementError()) { <p class="dashboard-error" role="alert">{{ announcementError() }}</p> }
                @if (announcements().length) { <div class="announcement-list">@for (announcement of announcements(); track announcement.id) { <article class="announcement-item"><span class="announcement-icon" aria-hidden="true">N</span><div><strong>{{ announcement.title }}</strong><small>{{ announcement.school.name }} · {{ announcement.published_at | date:'mediumDate' }}</small></div><span class="announcement-chevron" aria-hidden="true">›</span></article> }</div> } @else if (!announcementLoading() && !announcementError()) { <div class="empty-announcements"><span aria-hidden="true">✦</span><p>There are no announcements for your roles and permitted schools yet.</p></div> }
              </section>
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
  readonly authService = inject(AuthService);
  private readonly http = inject(HttpClient);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly assignmentsApi = inject(AssignmentApiService);
  private readonly communicationApi = inject(CommunicationApiService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly timetableApi = inject(TimetableApiService);
  private readonly user = computed(() => this.authService.currentUser());
  readonly today = new Date();
  readonly dashboardMetrics = signal<DashboardMetric[]>([]);
  readonly dashboardLoading = signal(false);
  readonly dashboardError = signal<string | null>(null);
  readonly announcements = signal<EmsAnnouncement[]>([]);
  readonly announcementLoading = signal(false);
  readonly announcementError = signal<string | null>(null);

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

  loadDashboard(): void {
    const user = this.user();
    if (!user || user.roles.includes('system_admin')) {
      this.dashboardLoading.set(false);
      this.announcements.set([]);
      this.announcementLoading.set(false);
      return;
    }

    this.loadAnnouncements();
    this.dashboardLoading.set(true);
    this.dashboardError.set(null);
    this.dashboardMetrics.set([]);

    if (user.roles.includes('teacher')) {
      forkJoin({
        assignments: this.assessmentsApi.options(),
        assessments: this.assessmentsApi.assessments(undefined, 1),
        tasks: this.assignmentsApi.index({ per_page: 1 }),
      }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Assigned class subjects', value: data.assignments.data.assignments.length, detail: 'Teaching assignments in your authorized school scope.' },
          { label: 'Assessment records', value: data.assessments.meta.total, detail: 'Assessments visible to your teacher account.' },
          { label: 'Assignments', value: data.tasks.meta.total, detail: 'Assignment records in your assigned classes.' },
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
          { label: 'Student records', value: data.students.meta.total, detail: `Records at ${user.schools?.[0]?.name ?? 'your assigned school'}.` },
          { label: 'Result batches to review', value: data.results.meta.total, detail: 'Submitted assessments in your authorized review scope.' },
          { label: 'Attendance sessions to review', value: data.attendance.meta.total, detail: 'Submitted sessions in your authorized schools.' },
          { label: 'Timetable entries', value: data.schedules.meta.total, detail: 'Schedule entries in your authorized schools.' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('record_officer')) {
      forkJoin({ students: this.studentsApi.list({ per_page: 1 }), schedules: this.timetableApi.index({ per_page: 1 }) }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Student records', value: data.students.meta.total, detail: 'Records in your actively assigned schools.' },
          { label: 'Timetable entries', value: data.schedules.meta.total, detail: 'Entries in your permitted school scope.' },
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
          { label: 'Published subject results', value: data.results.data.subject_results.length, detail: 'Results currently published for your account.' },
          { label: 'Available assignments', value: data.assignments.meta.total, detail: 'Published assignments for your active enrollment.' },
          { label: 'Schedule entries', value: data.timetable.meta.total, detail: 'Approved entries for your enrolled sections.' },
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
          { label: 'Linked students', value: data.children.data.length, detail: 'Children linked to your parent account.' },
          { label: 'Available assignments', value: data.assignments.meta.total, detail: 'Published assignments for linked active enrollments.' },
          { label: 'Schedule entries', value: data.timetable.meta.total, detail: 'Approved schedule entries for linked active enrollments.' },
        ]),
        error: () => this.failDashboard(),
      });
      return;
    }

    if (user.roles.includes('education_officer')) {
      forkJoin({ timetable: this.timetableApi.index({ per_page: 1 }), announcements: this.communicationApi.announcements() }).subscribe({
        next: (data) => this.finishDashboard([
          { label: 'Approved timetable entries', value: data.timetable.meta.total, detail: 'Entries within your assigned school, regional, or global scope.' },
          { label: 'Announcements', value: data.announcements.meta.total, detail: 'Announcements visible within your authorized scope.' },
        ]),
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

  private finishDashboard(metrics: DashboardMetric[]): void {
    this.dashboardMetrics.set(metrics);
    this.dashboardLoading.set(false);
  }

  private failDashboard(): void {
    this.dashboardLoading.set(false);
    this.dashboardError.set('Some dashboard data could not be loaded. Refresh to try again.');
  }

}
