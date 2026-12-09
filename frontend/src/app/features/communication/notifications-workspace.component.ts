import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { CommunicationApiService, EmsNotification, NotificationSource } from './communication-api.service';

@Component({
  selector: 'app-notifications-workspace',
  standalone: true,
  imports: [DatePipe, FormsModule],
  template: `
    <main class="page">
      <header>
        <div>
          <p class="eyebrow">School updates</p>
          <h1>Notifications</h1>
          <p class="page-description">Alerts for assignments, assessments, attendance, announcements, and direct messages sent to your account.</p>
        </div>
        <div class="card-actions">
          @if (hasUnreadInList()) {
            <button type="button" class="secondary" (click)="markAllRead()" [disabled]="busy() || markingAll()">
              {{ markingAll() ? 'Updating…' : 'Mark all as read' }}
            </button>
          }
          <button type="button" class="secondary" (click)="refresh()" [disabled]="busy() || markingAll()">Refresh</button>
        </div>
      </header>

      <section class="panel filters" id="notifications-filter-panel">
        @if (!isEducationOfficer()) {
          <label>
            Source
            <select name="notificationSource" [(ngModel)]="sourceFilter" (ngModelChange)="refresh()">
              <option value="">All sources</option>
              <option value="assignment">Assignment</option>
              <option value="assessment">Assessment</option>
              <option value="attendance">Attendance</option>
              <option value="announcement">Announcement</option>
              <option value="message">Message</option>
            </select>
          </label>
        }
        <label>
          Status
          <select name="notificationStatus" [(ngModel)]="statusFilter" (ngModelChange)="refresh()">
            <option value="all">All notifications</option>
            <option value="unread">Unread only</option>
          </select>
        </label>
        @if ((!isEducationOfficer() && sourceFilter !== '') || statusFilter !== 'all') {
          <div class="filter-action">
            <button type="button" class="secondary" (click)="resetFilters()" [disabled]="busy()">Clear filters</button>
          </div>
        }
      </section>

      <section class="panel" id="notifications-list-panel">
        @if (busy()) { <p role="status">Loading notifications…</p> }
        @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
        @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }

        @if (!notifications().length && !busy() && !error()) {
          <p class="empty">
            {{ ((!isEducationOfficer() && sourceFilter !== '') || statusFilter !== 'all')
              ? 'No notifications matched the selected filters.'
              : 'You have no notifications yet.' }}
          </p>
        }

        @if (notifications().length) {
          <div class="notification-list">
            @for (item of notifications(); track item.id) {
              <article class="notification-card" [class.unread]="!item.read_at">
                <div class="notification-meta">
                  <div class="notification-badges">
                    <span class="source-pill" [attr.data-source]="sourceKey(item)">{{ sourceLabel(item) }}</span>
                    <span class="read-state" [attr.data-unread]="!item.read_at">{{ item.read_at ? 'Read' : 'Unread' }}</span>
                    @if (senderLabel(item); as sender) {
                      <span class="sender-label">From {{ sender }}</span>
                    }
                  </div>
                  <time class="notification-time" [attr.datetime]="item.created_at">{{ item.created_at | date:'medium' }}</time>
                </div>

                <h3>{{ notificationTitle(item) }}</h3>
                @if (notificationMessage(item); as message) {
                  <p class="notification-body">{{ message }}</p>
                }

                <div class="notification-actions">
                  @if (!item.read_at) {
                    <button
                      type="button"
                      class="secondary"
                      (click)="markRead(item)"
                      [disabled]="busy() || markingId() === item.id">
                      {{ markingId() === item.id ? 'Marking…' : 'Mark as read' }}
                    </button>
                  } @else {
                    <span class="help">Read {{ item.read_at | date:'short' }}</span>
                  }
                </div>
              </article>
            }
          </div>
        }
      </section>
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './notifications-workspace.component.scss'],
})
export class NotificationsWorkspaceComponent {
  private readonly api = inject(CommunicationApiService);
  private readonly auth = inject(AuthService, { optional: true });
  readonly isEducationOfficer = computed(() => this.auth?.currentUser()?.roles.includes('education_officer') ?? false);

  readonly notifications = signal<EmsNotification[]>([]);
  readonly busy = signal(false);
  readonly markingAll = signal(false);
  readonly markingId = signal<string | null>(null);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly hasUnreadInList = computed(() => this.notifications().some((item) => !item.read_at));

  sourceFilter = '';
  statusFilter: 'all' | 'unread' = 'all';

  constructor() {
    this.refresh();
  }

  refresh(): void {
    this.busy.set(true);
    this.error.set(null);
    this.api.notifications({
      source: this.isEducationOfficer() ? undefined : (this.sourceFilter || undefined),
      unread_only: this.statusFilter === 'unread' ? true : undefined,
    }).subscribe({
      next: (items) => {
        this.notifications.set(items);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.error.set(this.extractError(error));
      },
    });
  }

  resetFilters(): void {
    this.sourceFilter = '';
    this.statusFilter = 'all';
    this.notice.set(null);
    this.refresh();
  }

  markRead(item: EmsNotification): void {
    if (item.read_at) return;
    this.markingId.set(item.id);
    this.error.set(null);
    this.notice.set(null);
    this.api.markNotificationRead(item.id).subscribe({
      next: () => {
        const nowIso = new Date().toISOString();
        this.notifications.update((items) => this.statusFilter === 'unread'
          ? items.filter((entry) => entry.id !== item.id)
          : items.map((entry) => entry.id === item.id ? { ...entry, read_at: nowIso } : entry));
        this.markingId.set(null);
        this.notice.set('Notification marked as read.');
      },
      error: (error: unknown) => {
        this.markingId.set(null);
        this.error.set(this.extractError(error));
      },
    });
  }

  markAllRead(): void {
    this.markingAll.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.markAllNotificationsRead().subscribe({
      next: () => {
        const nowIso = new Date().toISOString();
        this.notifications.update((items) => this.statusFilter === 'unread'
          ? []
          : items.map((entry) => entry.read_at ? entry : { ...entry, read_at: nowIso }));
        this.markingAll.set(false);
        this.notice.set('All notifications marked as read.');
      },
      error: (error: unknown) => {
        this.markingAll.set(false);
        this.error.set(this.extractError(error));
      },
    });
  }

  sourceKey(item: EmsNotification): NotificationSource {
    if (item.source) return item.source;
    const event = String(item.data['event'] ?? '');
    if (event.startsWith('assignment_')) return 'assignment';
    if (event.startsWith('attendance_')) return 'attendance';
    if (event === 'announcement_published') return 'announcement';
    if (event === 'new_message') return 'message';
    if (item.data['assessment_id'] !== undefined || event.startsWith('results_') || event.startsWith('mark_correction_')) {
      return 'assessment';
    }
    return 'system';
  }

  sourceLabel(item: EmsNotification): string {
    if (item.source_label) return item.source_label;
    switch (this.sourceKey(item)) {
      case 'assignment': return 'Assignment';
      case 'assessment': return 'Assessment';
      case 'attendance': return 'Attendance';
      case 'announcement': return 'Announcement';
      case 'message': return 'Message';
      default: return 'System';
    }
  }

  senderLabel(item: EmsNotification): string | null {
    const raw = item.sender_name ?? item.data['sender_name'];
    return typeof raw === 'string' && raw.trim() !== '' ? raw.trim() : null;
  }

  notificationTitle(item: EmsNotification): string {
    const title = item.data['title'] ?? item.data['assessment_title'];
    if (typeof title === 'string' && title.trim() !== '') {
      return title.trim();
    }
    const event = String(item.data['event'] ?? '').replaceAll('_', ' ').trim();
    if (event !== '') {
      return event.charAt(0).toUpperCase() + event.slice(1);
    }
    return 'School notification';
  }

  notificationMessage(item: EmsNotification): string {
    const body = item.data['message'] ?? item.data['body'];
    return typeof body === 'string' ? body.trim() : '';
  }

  private extractError(error: unknown): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? 'Notifications could not be loaded.';
  }
}
