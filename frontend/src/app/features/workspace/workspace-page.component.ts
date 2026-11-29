import { DatePipe } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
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
  imports: [DatePipe],
  template: `
    <main class="workspace">
      <header>
        <div>
          <p class="eyebrow">Education Management System</p>
          <h1>Your workspace</h1>
        </div>
        <button type="button" (click)="signOut()">Sign out</button>
      </header>

      @if (authService.currentUser(); as user) {
        <section class="welcome-card">
          <p class="eyebrow">Signed in as</p>
          <h2>{{ user.name }}</h2>
          <p>{{ user.email }}</p>
          <div class="role-list" aria-label="Assigned roles">
            @for (role of user.roles; track role) {
              <span>{{ role.replace('_', ' ') }}</span>
            }
          </div>
          @if (!user.roles.includes('system_admin')) { <section class="dashboard-summary" aria-labelledby="dashboard-heading">
            <div class="dashboard-heading"><div><p class="eyebrow">Role dashboard</p><h2 id="dashboard-heading">Your current overview</h2></div><button type="button" (click)="loadDashboard()" [disabled]="dashboardLoading()">Refresh overview</button></div>
            @if (dashboardLoading()) { <p role="status">Loading your authorized system data…</p> }
            @if (dashboardError()) { <p class="dashboard-error" role="alert">{{ dashboardError() }}</p> }
            @if (dashboardMetrics().length) {
              <div class="metric-grid">
                @for (metric of dashboardMetrics(); track metric.label) {
                  <article class="metric-card"><strong>{{ metric.value }}</strong><span>{{ metric.label }}</span><small>{{ metric.detail }}</small></article>
                }
              </div>
            }
            @if (announcementLoading()) { <p role="status">Loading announcements…</p> }
            @if (announcementError()) { <p class="dashboard-error" role="alert">{{ announcementError() }}</p> }
            @if (announcements().length) {
              <div class="announcement-list"><h3>Recent announcements in your permitted scope</h3>
                @for (announcement of announcements(); track announcement.id) {
                  <article><div><strong>{{ announcement.title }}</strong><small>{{ announcement.school.name }} · {{ announcement.published_at | date:'mediumDate' }}</small></div></article>
                }
              </div>
            } @else if (!announcementLoading() && !announcementError()) {
              <p class="dashboard-empty">There are no announcements for your roles and permitted schools yet.</p>
            }
          </section> }
          @if (user.roles.includes('system_admin')) { <button type="button" (click)="openAccountManagement()">Manage staff accounts and access</button> }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('education_officer') || user.roles.includes('director'))) { <button type="button" (click)="openRegionalReporting()">Regional reporting periods and mappings</button> }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('teacher') || user.roles.includes('record_officer') || user.roles.includes('director') || user.roles.includes('education_officer') || user.roles.includes('student') || user.roles.includes('parent'))) {
            <button type="button" (click)="openAssessments()">Open assessments and results</button>
            <button type="button" (click)="openAttendance()">Open attendance</button>
            <button type="button" (click)="openTimetable()">Open timetable</button>
            <button type="button" (click)="openCommunication()">Announcements and messages</button>
          }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('teacher') || user.roles.includes('record_officer') || user.roles.includes('director') || user.roles.includes('student') || user.roles.includes('parent'))) {
            <button type="button" (click)="openExamSchedules()">Exam schedules</button>
          }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('record_officer') || user.roles.includes('director'))) {
            <button type="button" (click)="openRankings()">Published-result rankings</button>
          }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('teacher') || user.roles.includes('student') || user.roles.includes('parent') || user.roles.includes('record_officer') || user.roles.includes('director'))) {
            <button type="button" (click)="openAssignments()">Open assignments</button>
          }
          <button type="button" (click)="openProfile()">Profile and password</button>
          @if (!user.roles.includes('system_admin') && (user.roles.includes('record_officer') || user.roles.includes('director') || user.roles.includes('teacher'))) {
            <button type="button" (click)="openStudents()">Open students and classes</button>
          }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('record_officer') || user.roles.includes('director'))) {
            <button type="button" (click)="openStudentMobility()">Open promotions and transfers</button>
          }
          @if (!user.roles.includes('system_admin') && (user.roles.includes('record_officer') || user.roles.includes('director') || user.roles.includes('student') || user.roles.includes('parent'))) {
            <button type="button" (click)="openStudentRecords()">Student documents and ID cards</button>
          }
        </section>
      }
    </main>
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
  private readonly router = inject(Router);
  private readonly user = computed(() => this.authService.currentUser());
  readonly dashboardMetrics = signal<DashboardMetric[]>([]);
  readonly dashboardLoading = signal(false);
  readonly dashboardError = signal<string | null>(null);
  readonly announcements = signal<EmsAnnouncement[]>([]);
  readonly announcementLoading = signal(false);
  readonly announcementError = signal<string | null>(null);

  constructor() {
    this.loadDashboard();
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
          { label: 'Student records', value: data.students.meta.total, detail: 'Records in your actively assigned schools.' },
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

  signOut(): void {
    this.authService.logout().subscribe({
      next: () => void this.router.navigateByUrl('/login'),
      error: () => void this.router.navigateByUrl('/login'),
    });
  }

  openAssessments(): void {
    void this.router.navigateByUrl('/assessments');
  }

  openStudents(): void {
    void this.router.navigateByUrl('/students');
  }

  openAttendance(): void {
    void this.router.navigateByUrl('/attendance');
  }

  openTimetable(): void {
    void this.router.navigateByUrl('/timetable');
  }

  openExamSchedules(): void {
    void this.router.navigateByUrl('/exam-schedules');
  }

  openRankings(): void {
    void this.router.navigateByUrl('/rankings');
  }

  openAssignments(): void {
    void this.router.navigateByUrl('/assignments');
  }

  openStudentMobility(): void {
    void this.router.navigateByUrl('/student-mobility');
  }

  openStudentRecords(): void {
    void this.router.navigateByUrl('/student-records');
  }

  openCommunication(): void {
    void this.router.navigateByUrl('/communication');
  }

  openProfile(): void {
    void this.router.navigateByUrl('/account/profile');
  }

  openAccountManagement(): void {
    void this.router.navigateByUrl('/admin/accounts');
  }

  openRegionalReporting(): void {
    void this.router.navigateByUrl('/regional-reporting');
  }
}
