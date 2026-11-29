import { DatePipe, JsonPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { AccountAuditEvent, AccountDraft, AccountOptions, AccountScope, AccountManagementService, ManagedAccount, StaffRole } from './account-management.service';

@Component({
  standalone: true,
  imports: [FormsModule, DatePipe, JsonPipe, RouterLink],
  template: `
    <main class="page">
      <header><div><a routerLink="/workspace">← Workspace</a><p class="eyebrow">System administration</p><h1>Staff accounts and access</h1></div><button type="button" class="secondary" (click)="refresh()" [disabled]="loading()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (loading()) { <p role="status">Loading account access…</p> }

      @if (temporaryCredential()) { <section class="panel credential-panel"><h2>One-time temporary password</h2><p>Copy it now and give it to the staff member through a private channel. It is shown only once and must be changed at first sign-in.</p><p><strong>{{ temporaryCredential()?.email }}</strong></p><code>{{ temporaryCredential()?.password }}</code><button type="button" class="secondary" (click)="dismissCredential()">I have copied it</button></section> }

      @if (options(); as setup) {
        <section class="panel"><h2>Create staff account</h2><form class="form-grid" (ngSubmit)="createAccount()">
          <label>Name<input name="newName" [(ngModel)]="draft.name" maxlength="255" required></label>
          <label>Email<input name="newEmail" type="email" [(ngModel)]="draft.email" maxlength="255" required></label>
          <label>Role<select name="newRole" [(ngModel)]="draft.role" (ngModelChange)="roleChanged(draft)" required>@for (role of setup.roles; track role.name) { <option [value]="role.name">{{ role.label }}</option> }</select></label>
          @if (draft.role === 'teacher' || draft.role === 'education_officer') {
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
              @if (editDraft.role === 'teacher' || editDraft.role === 'education_officer') {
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

      <section class="panel"><h2>Staff accounts <small>{{ accounts().length }}</small></h2>
        @if (!accounts().length && !loading()) { <p class="empty">No staff accounts are available.</p> }
        <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Scope</th><th>Status</th><th>First sign-in</th><th>Action</th></tr></thead><tbody>
          @for (account of accounts(); track account.id) { <tr><td>{{ account.name }}</td><td>{{ account.email }}</td><td>{{ account.roles.join(', ') }}</td><td>{{ scopeLabel(account.scope, account.roles[0]) }}</td><td>{{ account.is_active ? 'Active' : 'Inactive' }}</td><td>{{ account.must_change_password ? 'Password setup required' : 'Ready' }}</td><td>@if (account.id !== currentUserId()) { <button type="button" class="secondary" (click)="edit(account)">Change access</button> <button type="button" class="secondary" (click)="toggleStatus(account)">{{ account.is_active ? 'Deactivate' : 'Activate' }}</button> } @else { <span>You</span> }</td></tr> }
        </tbody></table></div>
      </section>

      <section class="panel"><h2>Recent account audit</h2>
        @if (!auditEvents().length && !loading()) { <p class="empty">No account changes have been recorded yet.</p> }
        @for (event of auditEvents(); track event.id) { <article class="audit-event"><p><strong>{{ event.action }}</strong> · {{ event.subject_email }} · {{ event.created_at | date:'medium' }}</p><p>Actor: {{ event.actor?.name || event.actor_label }}</p>@if (event.old_values || event.new_values) { <details><summary>Change details</summary><pre>{{ { old: event.old_values, new: event.new_values } | json }}</pre></details> }</article> }
      </section>
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class AccountManagementComponent {
  private readonly api = inject(AccountManagementService);
  private readonly auth = inject(AuthService);
  readonly currentUserId = computed(() => this.auth.currentUser()?.id ?? null);
  readonly options = signal<AccountOptions | null>(null);
  readonly accounts = signal<ManagedAccount[]>([]);
  readonly auditEvents = signal<AccountAuditEvent[]>([]);
  readonly selected = signal<ManagedAccount | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly temporaryCredential = signal<{ email: string; password: string } | null>(null);
  draft = this.emptyDraft();
  editDraft = this.emptyDraft();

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
    return role === 'teacher' || role === 'record_officer' || role === 'director';
  }

  createAccount(): void {
    this.loading.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.create(this.draft).subscribe({
      next: (response) => {
        this.temporaryCredential.set({ email: response.data.email, password: response.temporary_password });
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

  dismissCredential(): void { this.temporaryCredential.set(null); }

  scopeLabel(scope: AccountScope, role: StaffRole | undefined): string {
    if (role === 'education_officer') {
      return scope.education_access_level === 'regional'
        ? `Region ${scope.region_id ?? 'not set'}`
        : scope.education_access_level === 'school' ? `School ${scope.school_id ?? 'not set'}` : 'Global';
    }
    return scope.school_ids.length ? `School ${scope.school_ids.join(', ')}` : 'No school scope';
  }

  private emptyDraft(): AccountDraft {
    return { name: '', email: '', role: 'teacher', first_name: '', last_name: '', employee_number: '', school_id: null, access_level: null, region_id: null };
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
