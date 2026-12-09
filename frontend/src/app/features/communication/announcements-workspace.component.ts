import { HttpErrorResponse } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { CommunicationApiService, EmsAnnouncement } from './communication-api.service';

@Component({
  selector: 'app-announcements-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <main class="page">
      <header>
        <div>
          <p class="eyebrow">School community</p>
          <h1>Announcements</h1>
          <p class="page-description">
            @if (canPublish()) {
              Publish and review official announcements for your authorized schools and audiences.
            } @else {
              Read official announcements published for your role and authorized schools.
            }
          </p>
        </div>
        <button type="button" class="secondary" [disabled]="loading()" (click)="loadAnnouncements()">Refresh</button>
      </header>

      @if (isDeniedEducationOfficer()) {
        <section class="panel"><p class="notice error" role="alert">Announcements are not available for the Education Officer role.</p></section>
      } @else {
      @if (canPublish()) {
        <section class="panel">
          <h2>Publish school announcement</h2>
          @if (publishError()) { <p class="notice error" role="alert">{{ publishError() }}</p> }
          @if (publishNotice()) { <p class="notice success" role="status">{{ publishNotice() }}</p> }
          <form class="form-grid" (ngSubmit)="publish()">
            @if (isRecordOfficer() || schools().length === 1) {
              <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p>
            } @else {
              <label>
                School
                <select name="school" [(ngModel)]="announcement.school_id" required>
                  <option [ngValue]="null">Choose school</option>
                  @for (school of schools(); track school.id) {
                    <option [ngValue]="school.id">{{ school.name }}</option>
                  }
                </select>
              </label>
            }
            <label>
              Title
              <input name="title" maxlength="180" [(ngModel)]="announcement.title" placeholder="Clear headline for staff, students, or families" required>
            </label>
            <label class="wide">
              Message
              <textarea name="announcement_body" rows="4" maxlength="10000" [(ngModel)]="announcement.body" placeholder="Write the full announcement details…" required></textarea>
            </label>
            <fieldset class="wide">
              <legend>Audience</legend>
              @for (role of audienceOptions; track role) {
                <label class="check">
                  <input type="checkbox" [checked]="announcement.audience_roles.includes(role)" (change)="toggleAudience(role, $event)">
                  {{ roleLabel(role) }}
                </label>
              }
            </fieldset>
            <button type="submit" [disabled]="publishing() || !canSubmitAnnouncement()">
              {{ publishing() ? 'Publishing…' : 'Publish announcement' }}
            </button>
          </form>
        </section>
      }

      <section class="panel announcements-panel" aria-labelledby="announcements-list-heading">
        <div class="section-bar">
          <h2 id="announcements-list-heading">Published announcements <small>{{ announcements().length }}</small></h2>
        </div>

        @if (loading()) {
          <div class="announcements-state" role="status">
            <span class="loader" aria-hidden="true"></span>
            <span>Loading announcements…</span>
          </div>
        } @else if (error(); as err) {
          <div class="notice error announcements-error" role="alert">
            <p>{{ err }}</p>
            <button type="button" class="secondary" (click)="loadAnnouncements()">Try again</button>
          </div>
        } @else if (!announcements().length) {
          <div class="announcements-empty">
            <p class="eyebrow">All caught up</p>
            <h3>No announcements yet</h3>
            <p>There are no announcements published for your role and authorized school scope.</p>
          </div>
        } @else {
          <div class="announcements-grid" role="list" aria-label="Announcements">
            @for (item of announcements(); track item.id; let idx = $index) {
              <article
                role="listitem"
                class="announcement-card"
                [class.featured]="idx === 0"
                [attr.aria-labelledby]="'announcement-title-' + item.id"
              >
                <div class="announcement-top">
                  <div class="announcement-badges">
                    <span class="announcement-pill importance">
                      <span aria-hidden="true">{{ idx === 0 ? '★' : '◆' }}</span>
                      {{ idx === 0 ? 'Latest notice' : 'Official notice' }}
                    </span>
                    <span class="announcement-pill school">School: {{ item.school.name }}</span>
                    <span class="announcement-pill audience">Audience: {{ formatAudience(item.audience_roles) }}</span>
                  </div>
                  <time class="announcement-time" [attr.datetime]="item.published_at">{{ item.published_at | date:'medium' }}</time>
                </div>

                <h3 class="announcement-title" [id]="'announcement-title-' + item.id">{{ item.title }}</h3>
                <p class="announcement-body">{{ item.body }}</p>

                <footer class="announcement-footer">
                  <span class="announcement-author">Published by <strong>{{ item.author.name }}</strong></span>
                  <span>Target roles: {{ formatAudience(item.audience_roles) }}</span>
                </footer>
              </article>
            }
          </div>
        }
      </section>
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './announcements-workspace.component.scss'],
})
export class AnnouncementsWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly api = inject(CommunicationApiService);
  private readonly user = computed(() => this.auth.currentUser());

  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDeniedEducationOfficer = computed(
    () => this.hasRole('education_officer')
      && !['teacher', 'record_officer', 'director', 'student', 'parent'].some((role) => this.hasRole(role)),
  );
  readonly canPublish = computed(() => this.hasRole('director') || this.hasRole('record_officer'));
  readonly audienceOptions = ['teacher', 'student', 'parent'];

  readonly announcements = signal<EmsAnnouncement[]>([]);
  readonly loading = signal(false);
  readonly publishing = signal(false);
  readonly error = signal<string | null>(null);
  readonly publishError = signal<string | null>(null);
  readonly publishNotice = signal<string | null>(null);

  announcement = {
    school_id: null as number | null,
    title: '',
    body: '',
    audience_roles: ['student', 'parent'],
  };

  constructor() {
    this.announcement.school_id = this.schools()[0]?.id ?? null;
    this.loadAnnouncements();
  }

  loadAnnouncements(): void {
    if (this.isDeniedEducationOfficer()) {
      this.announcements.set([]);
      this.loading.set(false);
      this.error.set('Announcements are not available for the Education Officer role.');
      return;
    }
    this.loading.set(true);
    this.error.set(null);
    this.api.announcements().subscribe({
      next: (response) => {
        this.announcements.set(response.data);
        this.loading.set(false);
      },
      error: (error: unknown) => {
        this.announcements.set([]);
        this.loading.set(false);
        this.error.set(this.extractError(error));
      },
    });
  }

  canSubmitAnnouncement(): boolean {
    return this.announcement.school_id !== null
      && this.announcement.title.trim().length > 0
      && this.announcement.body.trim().length > 0
      && this.announcement.audience_roles.length > 0;
  }

  publish(): void {
    if (!this.canPublish()) return;
    if (this.announcement.school_id === null || this.announcement.audience_roles.length === 0) {
      this.publishError.set('Select a school and at least one target audience role.');
      return;
    }
    const payload = {
      school_id: this.announcement.school_id,
      title: this.announcement.title.trim(),
      body: this.announcement.body.trim(),
      audience_roles: this.announcement.audience_roles,
    };
    this.publishing.set(true);
    this.publishError.set(null);
    this.publishNotice.set(null);
    this.api.publishAnnouncement(payload).subscribe({
      next: () => {
        this.publishing.set(false);
        this.publishNotice.set('Announcement published.');
        this.announcement.title = '';
        this.announcement.body = '';
        this.loadAnnouncements();
      },
      error: (error: unknown) => {
        this.publishing.set(false);
        this.publishError.set(this.extractError(error));
      },
    });
  }

  toggleAudience(role: string, event: Event): void {
    const checked = (event.target as HTMLInputElement).checked;
    this.announcement.audience_roles = checked
      ? [...new Set([...this.announcement.audience_roles, role])]
      : this.announcement.audience_roles.filter((item) => item !== role);
  }

  formatAudience(roles: string[]): string {
    return roles.map((role) => this.roleLabel(role)).join(' · ');
  }

  roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  private hasRole(role: string): boolean {
    return this.user()?.roles.includes(role) ?? false;
  }

  private extractError(error: unknown): string {
    const response = error as HttpErrorResponse;
    const errors = response.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'Announcements could not be loaded right now.';
  }
}
