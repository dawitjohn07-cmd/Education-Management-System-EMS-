import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, OnDestroy, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import {
  AccountAuditCategory,
  AccountAuditDetail,
  AccountAuditEvent,
  AccountAuditFilterParams,
  AccountManagementService,
} from './account-management.service';

@Component({
  standalone: true,
  imports: [FormsModule, DatePipe, RouterLink],
  template: `
    <main class="page">
      <header>
        <div>
          <a routerLink="/workspace">← Workspace</a>
          <p class="eyebrow">System administration</p>
          <h1>Audit Log</h1>
          <p class="page-description">Immutable, read-only history of account and access events across the platform. Historical records are preserved and cannot be edited or deleted.</p>
        </div>
        <button type="button" class="secondary" (click)="refresh()" [disabled]="loading()">Refresh</button>
      </header>

      <section class="panel" id="audit-filter-panel">
        <div class="panel-heading">
          <div>
            <h2>Filter audit events</h2>
            <p class="help">Staff and admin activity is shown by default; switch view scope to inspect historical Student, Teacher, or Parent records.</p>
          </div>
          <button type="button" class="secondary" (click)="clearFilters()" [disabled]="!hasCustomFilters() || loading()">Clear filters</button>
        </div>
        <div class="filters">
          <label>History scope
            <select id="audit-category-filter" name="auditCategory" [ngModel]="category()" (ngModelChange)="onCategoryChange($event)">
              <option value="staff">Staff &amp; admin activity</option>
              <option value="all">All account activity</option>
              <option value="school_records">Student, Teacher &amp; Parent history</option>
            </select>
          </label>
          <label>Action
            <select id="audit-action-filter" name="auditAction" [ngModel]="actionFilter()" (ngModelChange)="onActionChange($event)">
              <option value="">All actions</option>
              @for (item of actionOptions(); track item.value) {
                <option [value]="item.value">{{ item.label }}</option>
              }
            </select>
          </label>
          <label>Actor or affected account
            <input
              id="audit-search-input"
              type="search"
              name="auditSearch"
              [ngModel]="search()"
              (ngModelChange)="onSearchChange($event)"
              placeholder="Search actor, account name, or email"
              autocomplete="off">
          </label>
          <label>From date
            <input id="audit-date-from" type="date" name="auditDateFrom" [ngModel]="dateFrom()" (ngModelChange)="onDateFromChange($event)">
          </label>
          <label>To date
            <input id="audit-date-to" type="date" name="auditDateTo" [ngModel]="dateTo()" (ngModelChange)="onDateToChange($event)">
          </label>
        </div>
      </section>

      <section class="panel" id="audit-log-list">
        <div class="audit-heading">
          <div class="panel-heading">
            <div>
              <h2>Recorded events <small>{{ events().length }}</small></h2>
              <p class="help">Read-only ledger — no edit or delete actions are permitted.</p>
            </div>
            @if (loading()) { <span class="help" role="status">Loading audit events…</span> }
          </div>
        </div>

        @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }

        @if (!loading() && !error() && !events().length) {
          <div class="empty-state">
            <p class="empty">{{ hasCustomFilters() ? 'No audit events match your current filters.' : 'No staff or admin audit events have been recorded yet.' }}</p>
            @if (hasCustomFilters()) {
              <button type="button" class="secondary" (click)="clearFilters()">Reset filters</button>
            }
          </div>
        }

        @for (event of events(); track event.id) {
          <article class="audit-event">
            <div class="audit-event-heading">
              <div>
                <span class="audit-action">{{ eventLabel(event) }}</span>
                <span class="audit-separator">·</span>
                <strong class="audit-subject">{{ affectedAccountLabel(event) }}</strong>
                <small>{{ event.created_at | date:'medium' }}</small>
              </div>
              <span class="audit-badge">{{ event.category === 'school_records' ? 'School history' : 'Staff & admin' }}</span>
            </div>
            <p class="audit-actor">Performed by <strong>{{ actorLabel(event) }}</strong>@if (event.subject_email && event.subject_name && event.subject_name !== event.subject_email) { · Account: {{ event.subject_email }} }</p>
            <p class="audit-summary">{{ eventSummary(event) }}</p>
            @if (eventDetails(event).length) {
              <details class="audit-details">
                <summary>View recorded details</summary>
                <ul class="audit-detail-list">
                  @for (detail of eventDetails(event); track detail.label + ':' + (detail.before ?? '') + ':' + (detail.after ?? '')) {
                    <li>
                      <strong>{{ detail.label }}:</strong>
                      @if (detail.before !== null && detail.after !== null) {
                        <span> {{ detail.before }} → {{ detail.after }}</span>
                      } @else {
                        <span> {{ detail.after ?? detail.before ?? 'Recorded' }}</span>
                      }
                    </li>
                  }
                </ul>
              </details>
            }
          </article>
        }
      </section>
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss'],
  styles: [`
    .audit-summary { margin: 0.35rem 0 0; color: var(--ink); font-size: 0.85rem; line-height: 1.45; }
    .empty-state { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.5rem 0; }
    .empty-state .empty { margin: 0; }
  `],
})
export class AccountAuditLogComponent implements OnDestroy {
  private readonly api = inject(AccountManagementService);
  private searchTimer: ReturnType<typeof setTimeout> | null = null;

  readonly events = signal<AccountAuditEvent[]>([]);
  readonly actionOptions = signal<Array<{ value: string; label: string }>>([
    { value: 'account.created', label: 'Account created' },
    { value: 'account.role_changed', label: 'Role changed' },
    { value: 'account.scope_changed', label: 'Access scope changed' },
    { value: 'account.activated', label: 'Account activated' },
    { value: 'account.deactivated', label: 'Account deactivated' },
    { value: 'account.profile_updated', label: 'Profile updated' },
    { value: 'account.deleted', label: 'Account deleted' },
    { value: 'account.purged', label: 'Account permanently deleted' },
    { value: 'parent.student_linked', label: 'Student linked to parent' },
    { value: 'student.updated', label: 'Student updated' },
    { value: 'student.archived', label: 'Student archived' },
    { value: 'student.purged', label: 'Student permanently deleted' },
  ]);
  readonly category = signal<AccountAuditCategory>('staff');
  readonly actionFilter = signal('');
  readonly search = signal('');
  readonly dateFrom = signal('');
  readonly dateTo = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly hasCustomFilters = computed(() =>
    this.category() !== 'staff'
    || this.actionFilter() !== ''
    || this.search().trim() !== ''
    || this.dateFrom() !== ''
    || this.dateTo() !== '',
  );

  constructor() {
    this.refresh();
  }

  ngOnDestroy(): void {
    this.clearSearchTimer();
  }

  refresh(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.audit(this.currentFilters()).subscribe({
      next: (response) => {
        this.events.set(response.data);
        if (response.meta?.actions?.length) {
          this.actionOptions.set(response.meta.actions);
        }
        this.loading.set(false);
      },
      error: (error: unknown) => {
        this.loading.set(false);
        this.error.set(this.extractErrorMessage(error));
      },
    });
  }

  onCategoryChange(value: AccountAuditCategory): void {
    this.category.set(value ?? 'staff');
    this.refresh();
  }

  onActionChange(value: string): void {
    this.actionFilter.set(value ?? '');
    this.refresh();
  }

  onSearchChange(value: string): void {
    this.search.set(value ?? '');
    this.clearSearchTimer();
    this.searchTimer = setTimeout(() => {
      this.searchTimer = null;
      this.refresh();
    }, 220);
  }

  onDateFromChange(value: string): void {
    this.dateFrom.set(value ?? '');
    this.refresh();
  }

  onDateToChange(value: string): void {
    this.dateTo.set(value ?? '');
    this.refresh();
  }

  clearFilters(): void {
    this.clearSearchTimer();
    this.category.set('staff');
    this.actionFilter.set('');
    this.search.set('');
    this.dateFrom.set('');
    this.dateTo.set('');
    this.refresh();
  }

  eventLabel(event: AccountAuditEvent): string {
    if (event.action_label) return event.action_label;
    return this.actionOptions().find((item) => item.value === event.action)?.label
      ?? event.action.replace(/\./g, ' ');
  }

  actorLabel(event: AccountAuditEvent): string {
    const name = event.actor_name ?? event.actor?.name;
    if (name && event.actor_label && name !== event.actor_label) {
      return `${name} (${event.actor_label})`;
    }
    return name || event.actor_label || 'System';
  }

  affectedAccountLabel(event: AccountAuditEvent): string {
    return event.subject_name || event.subject?.name || event.subject_email || 'Unknown account';
  }

  eventSummary(event: AccountAuditEvent): string {
    if (event.summary) return event.summary;
    const details = this.eventDetails(event);
    if (!details.length) return this.eventLabel(event);
    return details.map((detail) =>
      detail.before !== null && detail.after !== null
        ? `${detail.label}: ${detail.before} → ${detail.after}`
        : `${detail.label}: ${detail.after ?? detail.before ?? 'Recorded'}`,
    ).join(' · ');
  }

  eventDetails(event: AccountAuditEvent): AccountAuditDetail[] {
    if (event.details && event.details.length > 0) {
      return event.details;
    }
    const oldValues = this.asRecord(event.old_values);
    const newValues = this.asRecord(event.new_values);
    const rows: AccountAuditDetail[] = [];
    for (const key of new Set([...Object.keys(oldValues), ...Object.keys(newValues)])) {
      const before = key in oldValues ? this.readableValue(oldValues[key]) : null;
      const after = key in newValues ? this.readableValue(newValues[key]) : null;
      if (before !== after) {
        rows.push({
          label: key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
          before,
          after,
        });
      }
    }
    return rows;
  }

  private currentFilters(): AccountAuditFilterParams {
    const params: AccountAuditFilterParams = { category: this.category() };
    if (this.actionFilter()) params.action = this.actionFilter();
    const search = this.search().trim();
    if (search) params.search = search;
    if (this.dateFrom()) params.date_from = this.dateFrom();
    if (this.dateTo()) params.date_to = this.dateTo();
    return params;
  }

  private readableValue(value: unknown): string {
    if (value === null || value === undefined || value === '') return 'None';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (Array.isArray(value)) return value.length ? value.map((item) => this.readableValue(item)).join(', ') : 'None';
    if (typeof value === 'object') {
      return Object.entries(value as Record<string, unknown>)
        .map(([k, v]) => `${k.replace(/_/g, ' ')}: ${this.readableValue(v)}`)
        .join(', ');
    }
    return String(value);
  }

  private asRecord(value: unknown): Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value)
      ? (value as Record<string, unknown>)
      : {};
  }

  private clearSearchTimer(): void {
    if (this.searchTimer !== null) {
      clearTimeout(this.searchTimer);
      this.searchTimer = null;
    }
  }

  private extractErrorMessage(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const errors = error.error?.errors as Record<string, string[]> | undefined;
      return errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'Audit events could not be loaded.';
    }
    return 'Audit events could not be loaded.';
  }
}
