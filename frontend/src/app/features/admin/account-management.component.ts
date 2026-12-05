import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { AccountAuditEvent, AccountDraft, AccountOptions, AccountScope, AccountManagementService, ManagedAccount, StaffRole } from './account-management.service';

@Component({
  standalone: true,
  imports: [FormsModule, DatePipe, RouterLink],
  template: `
    <main class="page">
      <header><div><a routerLink="/workspace">← Workspace</a><p class="eyebrow">System administration</p><h1>Staff accounts and access</h1></div><button type="button" class="secondary" (click)="refresh()" [disabled]="loading()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (loading()) { <p role="status">Loading account access…</p> }
      @if (pendingDelete(); as account) {
        <div class="dialog-backdrop">
          <section class="confirmation-dialog" role="alertdialog" aria-modal="true" aria-labelledby="account-delete-title" aria-describedby="account-delete-description">
            <p class="eyebrow">Permanent account deletion</p>
            <h2 id="account-delete-title">Delete {{ account.name }}?</h2>
            <p id="account-delete-description">The account, sign-in credentials, and database records linked to this user will be permanently deleted. This cannot be undone.</p>
            <label>Choose the action to confirm
              <select name="account_delete_confirmation" [(ngModel)]="deleteChoice" required>
                <option value="">Choose an action</option>
                <option value="delete">Permanently delete this account and linked data</option>
              </select>
            </label>
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelDelete()" [disabled]="loading()">Cancel</button><button class="danger" type="button" (click)="confirmDelete()" [disabled]="loading() || deleteChoice !== 'delete'">{{ loading() ? 'Deleting…' : 'Permanently delete' }}</button></div>
          </section>
        </div>
      }

      @if (options(); as setup) {
        <section class="panel"><h2>Create staff account</h2><form class="form-grid" (ngSubmit)="createAccount()">
          <label>Name<input name="newName" [(ngModel)]="draft.name" maxlength="255" required></label>
          <label>Email<input name="newEmail" type="email" [(ngModel)]="draft.email" maxlength="255" required></label>
          <label>Role<select name="newRole" [(ngModel)]="draft.role" (ngModelChange)="roleChanged(draft)" required>@for (role of setup.create_roles; track role.name) { <option [value]="role.name">{{ role.label }}</option> }</select></label>
          @if (draft.role === 'education_officer') {
            <label>First name<input name="newFirstName" [(ngModel)]="draft.first_name" maxlength="120" required></label>
            <label>Last name<input name="newLastName" [(ngModel)]="draft.last_name" maxlength="120" required></label>
            <label>Employee number<input name="newEmployeeNumber" [(ngModel)]="draft.employee_number" maxlength="80" required></label>
          }
          @if (needsSchool(draft.role)) { <label>School<select name="newSchool" [(ngModel)]="draft.school_id" required><option [ngValue]="null">Choose school</option>@for (school of setup.schools; track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          @if (draft.role === 'education_officer') {
            <label>Access level<select name="newAccessLevel" [(ngModel)]="draft.access_level" (ngModelChange)="accessLevelChanged(draft)" required><option value="global">Global</option><option value="regional">Regional</option><option value="school">School</option></select></label>
            @if (draft.access_level === 'regional') { <label>Region<select name="newRegion" [(ngModel)]="draft.region_id" required><option [ngValue]="null">Choose region</option>@for (region of setup.regions; track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label> }
          }
          <div class="wide"><button type="submit" [disabled]="loading()">Create account</button></div>
        </form></section>
      }

      @if (selected(); as account) {
        @if (options(); as setup) {
          <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Access update</p><h2>{{ account.name }}</h2><p>{{ account.email }}</p></div><button type="button" class="secondary" (click)="selected.set(null)">Close</button></div>
            <form class="form-grid" (ngSubmit)="saveAccess()">
              <label>Role<select name="editRole" [(ngModel)]="editDraft.role" (ngModelChange)="roleChanged(editDraft)" required>@for (role of setup.roles; track role.name) { <option [value]="role.name">{{ role.label }}</option> }</select></label>
              @if (editDraft.role === 'education_officer') {
                <label>First name<input name="editFirstName" [(ngModel)]="editDraft.first_name" maxlength="120" required></label>
                <label>Last name<input name="editLastName" [(ngModel)]="editDraft.last_name" maxlength="120" required></label>
                <label>Employee number<input name="editEmployeeNumber" [(ngModel)]="editDraft.employee_number" maxlength="80" required></label>
              }
              @if (needsSchool(editDraft.role)) { <label>School<select name="editSchool" [(ngModel)]="editDraft.school_id" required><option [ngValue]="null">Choose school</option>@for (school of setup.schools; track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
              @if (editDraft.role === 'education_officer') {
                <label>Access level<select name="editAccessLevel" [(ngModel)]="editDraft.access_level" (ngModelChange)="accessLevelChanged(editDraft)" required><option value="global">Global</option><option value="regional">Regional</option><option value="school">School</option></select></label>
                @if (editDraft.access_level === 'regional') { <label>Region<select name="editRegion" [(ngModel)]="editDraft.region_id" required><option [ngValue]="null">Choose region</option>@for (region of setup.regions; track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label> }
              }
              <div class="wide"><button type="submit" [disabled]="loading()">Save access changes</button></div>
            </form>
          </section>
        }
      }

      <section class="panel staff-accounts-panel"><h2>Staff accounts <small>{{ accounts().length }}</small></h2><p class="help">Initial passwords are sent directly to each account holder by email. They are never shown or made available here.</p>
        @if (!accounts().length && !loading()) { <p class="empty">No staff accounts are available.</p> }
        <div class="table-wrap staff-accounts-table-wrap"><table class="staff-accounts-table"><colgroup><col class="col-name"><col class="col-email"><col class="col-role"><col class="col-scope"><col class="col-status"><col class="col-signin"><col class="col-actions"></colgroup><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Scope</th><th>Status</th><th>First sign-in</th><th>Action</th></tr></thead><tbody>
          @for (account of accounts(); track account.id) { <tr><td data-label="Name">{{ account.name }}</td><td data-label="Email">{{ account.email }}</td><td data-label="Role">{{ account.roles.join(', ') }}</td><td data-label="Scope">{{ scopeLabel(account.scope, account.roles[0]) }}</td><td data-label="Status"><span class="badge" [attr.data-tone]="account.is_active ? 'ok' : 'bad'">{{ account.is_active ? 'Active' : 'Inactive' }}</span></td><td data-label="First sign-in"><span class="badge" [attr.data-tone]="account.must_change_password ? 'warn' : 'ok'">{{ account.must_change_password ? 'Password setup required' : 'Ready' }}</span></td><td data-label="Action">@if (account.id !== currentUserId()) { <div class="table-actions"><button type="button" class="secondary" (click)="edit(account)">Change access</button><button type="button" class="secondary" (click)="toggleStatus(account)">{{ account.is_active ? 'Deactivate' : 'Activate' }}</button><button type="button" class="danger" (click)="deleteAccount(account)" [disabled]="loading()">Delete</button></div> } @else { <span>You</span> }</td></tr> }
        </tbody></table></div>
      </section>

      <section class="panel"><div class="audit-heading"><div><h2>Recent account activity</h2><p class="help">Read-only history of account and access changes. Audit records cannot be edited.</p></div></div>
        @if (!auditEvents().length && !loading()) { <p class="empty">No account changes have been recorded yet.</p> }
        @for (event of auditEvents(); track event.id) {
          <article class="audit-event">
            <div class="audit-event-heading"><div><span class="audit-action">{{ auditActionLabel(event.action) }}</span><span class="audit-separator">·</span><strong class="audit-subject">{{ event.subject?.name || event.subject_email }}</strong><small>{{ event.created_at | date:'medium' }}</small></div><span class="audit-badge">Recorded</span></div>
            <p class="audit-actor">Performed by <strong>{{ event.actor?.name || event.actor_label }}</strong></p>
            @if (auditChangeLines(event).length) {
              <details class="audit-details"><summary>View recorded changes</summary><ul>@for (line of auditChangeLines(event); track line) { <li>{{ line }}</li> }</ul></details>
            }
          </article>
        }
      </section>
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './account-management.component.scss'],
})
export class AccountManagementComponent {
  private readonly api = inject(AccountManagementService);
  private readonly auth = inject(AuthService);
  readonly currentUserId = computed(() => this.auth.currentUser()?.id ?? null);
  readonly options = signal<AccountOptions | null>(null);
  readonly accounts = signal<ManagedAccount[]>([]);
  readonly auditEvents = signal<AccountAuditEvent[]>([]);
  readonly selected = signal<ManagedAccount | null>(null);
  readonly pendingDelete = signal<ManagedAccount | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  draft = this.emptyDraft();
  editDraft = this.emptyDraft();
  deleteChoice = '';

  constructor() { this.refresh(); }

  refresh(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.options().subscribe({ next: (result) => this.options.set(result.data), error: (error: unknown) => this.fail(error) });
    this.api.accounts().subscribe({ next: (result) => { this.accounts.set(result.data); this.loading.set(false); }, error: (error: unknown) => this.fail(error) });
    this.api.audit().subscribe({ next: (result) => this.auditEvents.set(result.data), error: (error: unknown) => this.fail(error) });
  }

  roleChanged(draft: AccountDraft): void {
    draft.school_id = null;
    draft.region_id = null;
    if (draft.role === 'education_officer') draft.access_level = 'global';
    else draft.access_level = null;
  }

  accessLevelChanged(draft: AccountDraft): void {
    if (draft.access_level !== 'regional') draft.region_id = null;
    if (draft.access_level !== 'school') draft.school_id = null;
  }

  needsSchool(role: StaffRole): boolean {
    return role === 'record_officer' || role === 'director';
  }

  createAccount(): void {
    this.loading.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.create(this.draft).subscribe({
      next: (response) => {
        this.notice.set(response.message);
        this.draft = this.emptyDraft();
        this.refresh();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  edit(account: ManagedAccount): void {
    this.selected.set(account);
    const scope = account.scope;
    this.editDraft = {
      name: account.name,
      email: account.email,
      role: account.roles[0] ?? 'record_officer',
      first_name: account.profile.first_name ?? '',
      last_name: account.profile.last_name ?? '',
      employee_number: account.profile.employee_number ?? '',
      school_id: scope.school_id ?? account.schools[0]?.id ?? null,
      access_level: scope.education_access_level,
      region_id: scope.region_id,
    };
  }

  saveAccess(): void {
    const account = this.selected();
    if (!account) return;
    this.loading.set(true);
    this.error.set(null);
    this.api.updateAccess(account.id, this.editDraft).subscribe({
      next: () => {
        this.notice.set('Account access updated and recorded.');
        this.selected.set(null);
        this.refresh();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  toggleStatus(account: ManagedAccount): void {
    this.loading.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.updateStatus(account.id, !account.is_active).subscribe({
      next: (response) => {
        this.notice.set(response.message);
        this.refresh();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  deleteAccount(account: ManagedAccount): void {
    this.pendingDelete.set(account);
    this.deleteChoice = '';
  }

  cancelDelete(): void {
    this.pendingDelete.set(null);
    this.deleteChoice = '';
  }

  confirmDelete(): void {
    const account = this.pendingDelete();
    if (!account || this.deleteChoice !== 'delete') return;
    this.loading.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteAccount(account.id).subscribe({
      next: (response) => {
        this.notice.set(response.message);
        this.pendingDelete.set(null);
        this.deleteChoice = '';
        this.refresh();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  scopeLabel(scope: AccountScope, role: StaffRole | undefined): string {
    if (role === 'education_officer') {
      return scope.education_access_level === 'regional'
        ? `Region ${scope.region_id ?? 'not set'}`
        : scope.education_access_level === 'school' ? `School ${scope.school_id ?? 'not set'}` : 'Global';
    }
    return scope.school_ids.length ? `School ${scope.school_ids.join(', ')}` : 'No school scope';
  }

  auditActionLabel(action: string): string {
    const labels: Record<string, string> = {
      'account.created': 'Account created',
      'account.role_changed': 'Role changed',
      'account.scope_changed': 'Access scope changed',
      'account.activated': 'Account activated',
      'account.deactivated': 'Account deactivated',
      'account.deleted': 'Account deleted',
      'account.purged': 'Account and linked data permanently deleted',
      'account.profile_updated': 'Profile updated',
      'student.updated': 'Student updated',
      'student.archived': 'Student removed from active rosters',
      'student.purged': 'Student and linked data permanently deleted',
    };

    return labels[action] ?? 'Account activity';
  }

  auditChangeLines(event: AccountAuditEvent): string[] {
    const oldValues = this.asRecord(event.old_values);
    const newValues = this.asRecord(event.new_values);

    if (event.action === 'account.created') {
      const role = newValues['role'];
      const scope = this.asRecord(newValues['scope']);
      const lines: string[] = [];
      if (typeof role === 'string') lines.push(`Role: ${this.roleLabel(role)}`);
      if (Object.keys(scope).length) lines.push(`Access: ${this.scopeSummary(scope)}`);
      return lines;
    }

    if (event.action === 'account.role_changed') {
      const oldRoles = this.roleNames(oldValues['roles']);
      const newRoles = this.roleNames(newValues['roles']);
      if (oldRoles.length || newRoles.length) return [`Role: ${oldRoles.join(', ') || 'None'} → ${newRoles.join(', ') || 'None'}`];
    }

    if (event.action === 'account.profile_updated') {
      const lines: string[] = [];
      for (const [key, label] of [
        ['name', 'Name'],
        ['email', 'Email'],
        ['first_name', 'First name'],
        ['last_name', 'Last name'],
        ['employee_number', 'Employee number'],
        ['phone', 'Phone'],
      ]) {
        this.addAuditDifference(lines, oldValues, newValues, key, label);
      }
      return lines;
    }

    if (event.action === 'student.updated') {
      const lines: string[] = [];
      for (const [key, label] of [
        ['first_name', 'First name'],
        ['middle_name', 'Middle name'],
        ['last_name', 'Last name'],
        ['date_of_birth', 'Date of birth'],
        ['gender', 'Gender'],
        ['status', 'Student status'],
      ]) {
        this.addAuditDifference(lines, oldValues, newValues, key, label);
      }
      return lines;
    }

    if (event.action === 'account.scope_changed') {
      const lines: string[] = [];
      this.addAuditDifference(lines, oldValues, newValues, 'school_ids', 'School access');
      if (!('school_ids' in oldValues) && !('school_ids' in newValues)) {
        this.addAuditDifference(lines, oldValues, newValues, 'school_id', 'Assigned school');
      }
      this.addAuditDifference(lines, oldValues, newValues, 'region_id', 'Region');
      this.addAuditDifference(lines, oldValues, newValues, 'education_access_level', 'Access level');
      return lines;
    }

    if (event.action === 'account.activated' || event.action === 'account.deactivated') {
      const oldStatus = oldValues['is_active'];
      const newStatus = newValues['is_active'];
      if (typeof oldStatus === 'boolean' && typeof newStatus === 'boolean') {
        return [`Status: ${oldStatus ? 'Active' : 'Inactive'} → ${newStatus ? 'Active' : 'Inactive'}`];
      }
    }

    return [];
  }

  private addAuditDifference(lines: string[], oldValues: Record<string, unknown>, newValues: Record<string, unknown>, key: string, label: string): void {
    const oldValue = oldValues[key];
    const newValue = newValues[key];
    if (JSON.stringify(oldValue) === JSON.stringify(newValue)) return;
    lines.push(`${label}: ${this.auditValueLabel(key, oldValue)} → ${this.auditValueLabel(key, newValue)}`);
  }

  private auditValueLabel(key: string, value: unknown): string {
    if (value === null || value === undefined) return 'None';
    if (key === 'school_ids' && Array.isArray(value)) {
      return value.length ? value.map((id) => this.schoolName(id)).join(', ') : 'None';
    }
    if (key === 'school_id') return this.schoolName(value);
    if (key === 'region_id') return this.regionName(value);
    if (key === 'education_access_level' && typeof value === 'string') {
      const accessLabels: Record<string, string> = { global: 'Global', regional: 'Regional', school: 'School' };
      return accessLabels[value] ?? this.roleLabel(value);
    }
    if (key === 'roles') return this.roleNames(value).join(', ') || 'None';
    return typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean' ? String(value) : 'Recorded';
  }

  private scopeSummary(scope: Record<string, unknown>): string {
    const accessLevel = scope['education_access_level'];
    if (accessLevel === 'global') return 'Global education access';
    if (accessLevel === 'regional') return `Regional access — ${this.regionName(scope['region_id'])}`;
    if (accessLevel === 'school') return `School access — ${this.schoolName(scope['school_id'])}`;

    const schools = scope['school_ids'];
    if (Array.isArray(schools) && schools.length) return schools.map((id) => this.schoolName(id)).join(', ');
    const schoolId = scope['school_id'];
    if (schoolId !== null && schoolId !== undefined) return this.schoolName(schoolId);
    return 'No school or regional data access';
  }

  private schoolName(id: unknown): string {
    if (id === null || id === undefined) return 'None';
    const numericId = Number(id);
    return this.options()?.schools.find((school) => school.id === numericId)?.name ?? `School ${String(id)}`;
  }

  private regionName(id: unknown): string {
    if (id === null || id === undefined) return 'None';
    const numericId = Number(id);
    return this.options()?.regions.find((region) => region.id === numericId)?.name ?? `Region ${String(id)}`;
  }

  private roleNames(value: unknown): string[] {
    if (!Array.isArray(value)) return [];
    return value.filter((role): role is string => typeof role === 'string').map((role) => this.roleLabel(role));
  }

  private roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  private asRecord(value: unknown): Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value)
      ? value as Record<string, unknown>
      : {};
  }

  private emptyDraft(): AccountDraft {
    return { name: '', email: '', role: 'record_officer', first_name: '', last_name: '', employee_number: '', school_id: null, access_level: null, region_id: null };
  }

  private fail(error: unknown): void {
    this.loading.set(false);
    if (error instanceof HttpErrorResponse) {
      const errors = error.error?.errors as Record<string, string[]> | undefined;
      this.error.set(errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'The account request could not be completed.');
    } else {
      this.error.set('The account request could not be completed.');
    }
  }
}
