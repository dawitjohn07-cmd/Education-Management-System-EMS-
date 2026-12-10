import { Component, computed, HostListener, inject, OnDestroy, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import {
  AccountDraft,
  AccountFilterParams,
  AccountManagementService,
  AccountOptions,
  AccountScope,
  applyAccountAccessLevelChange,
  applyAccountRoleChange,
  emptyAccountDraft,
  extractAccountErrorMessage,
  ManagedAccount,
  roleNeedsSchool,
  StaffRole,
} from './account-management.service';

@Component({
  standalone: true,
  imports: [FormsModule, RouterLink],
  template: `
    <main class="page">
      <header>
        <div>
          <a routerLink="/workspace">← Workspace</a>
          <p class="eyebrow">System administration</p>
          <h1>Accounts &amp; Access</h1>
        </div>
        <div class="header-actions">
          <a id="open-create-account-link" class="create-account-link" routerLink="/admin/accounts/create">Create Account</a>
          <button type="button" class="secondary" (click)="refresh()" [disabled]="isBusy()">Refresh</button>
        </div>
      </header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (pendingDelete(); as account) {
        <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !isBusy() && cancelDelete()">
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
            @if (deleteError()) { <div class="notice error" role="alert">{{ deleteError() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelDelete()" [disabled]="isBusy()">Cancel</button><button class="danger" type="button" (click)="confirmDelete()" [disabled]="isBusy() || deleteChoice !== 'delete'">{{ loading() ? 'Deleting…' : 'Permanently delete' }}</button></div>
          </section>
        </div>
      }

      <section class="panel accounts-filter-panel" id="accounts-filter-panel">
        <div class="panel-heading">
          <div>
            <h2>Filter staff accounts</h2>
            <p class="help">Search and narrow authorized staff accounts by school, role, or name.</p>
          </div>
          <button type="button" class="secondary" (click)="clearFilters()" [disabled]="!hasActiveFilters() || accountsLoading()">Clear filters</button>
        </div>
        <div class="filters">
          <label>School
            <select id="accounts-school-filter" name="filterSchool" [ngModel]="schoolFilter()" (ngModelChange)="onSchoolFilterChange($event)">
              <option [ngValue]="null">All schools</option>
              @for (school of options()?.schools ?? []; track school.id) {
                <option [ngValue]="school.id">{{ school.name }}</option>
              }
            </select>
          </label>
          <label>Role
            <select id="accounts-role-filter" name="filterRole" [ngModel]="roleFilter()" (ngModelChange)="onRoleFilterChange($event)">
              <option value="">All roles</option>
              @for (role of options()?.roles ?? []; track role.name) {
                <option [value]="role.name">{{ role.label }}</option>
              }
            </select>
          </label>
          <label>Name
            <input
              id="accounts-name-search"
              type="search"
              name="filterSearch"
              [ngModel]="searchFilter()"
              (ngModelChange)="onSearchFilterChange($event)"
              placeholder="Search staff by name"
              autocomplete="off">
          </label>
        </div>
      </section>

      <section class="panel staff-accounts-panel" id="staff-accounts-panel" tabindex="-1">
        <div class="panel-heading">
          <div>
            <h2>Staff accounts <small>{{ accounts().length }}</small></h2>
            <p class="help">Initial passwords are sent directly to each account holder by email. They are never shown or made available here.</p>
          </div>
          @if (accountsLoading()) { <span class="help" role="status">Loading staff accounts…</span> }
        </div>
        @if (accountsError()) { <p class="notice error" role="alert">{{ accountsError() }}</p> }
        @if (!accountsLoading() && !accountsError() && !accounts().length) {
          <div class="empty-state">
            <p class="empty">{{ hasActiveFilters() ? 'No staff accounts match your current school, role, or name filters.' : 'No staff accounts are available.' }}</p>
            @if (hasActiveFilters()) {
              <button type="button" class="secondary" (click)="clearFilters()">Reset filters</button>
            }
          </div>
        }
        @if (accounts().length > 0) {
          <div class="table-wrap staff-accounts-table-wrap"><table class="staff-accounts-table"><colgroup><col class="col-name"><col class="col-email"><col class="col-role"><col class="col-scope"><col class="col-status"><col class="col-signin"><col class="col-actions"></colgroup><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Scope</th><th>Status</th><th>First sign-in</th><th>Action</th></tr></thead><tbody>
            @for (account of accounts(); track account.id) { <tr><td data-label="Name">{{ account.name }}</td><td data-label="Email">{{ account.email }}</td><td data-label="Role">{{ formatRoles(account.roles) }}</td><td data-label="Scope">{{ scopeLabel(account.scope, account.roles[0]) }}</td><td data-label="Status"><span class="badge" [attr.data-tone]="account.is_active ? 'ok' : 'bad'">{{ account.is_active ? 'Active' : 'Inactive' }}</span></td><td data-label="First sign-in"><span class="badge" [attr.data-tone]="account.must_change_password ? 'warn' : 'ok'">{{ account.must_change_password ? 'Password setup required' : 'Ready' }}</span></td><td data-label="Action">@if (account.id !== currentUserId()) { <div class="table-actions"><button type="button" class="secondary" (click)="edit(account, $event.currentTarget)">Change access</button><button type="button" class="secondary" (click)="toggleStatus(account)">{{ account.is_active ? 'Deactivate' : 'Activate' }}</button><button type="button" class="danger" (click)="deleteAccount(account, $event.currentTarget)" [disabled]="isBusy()">Delete</button></div> } @else { <span>You</span> }</td></tr> }
          </tbody></table></div>
        }
      </section>

      @if (selected(); as account) {
        @if (options(); as setup) {
          <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !isBusy() && cancelEdit()">
            <section class="confirmation-dialog form-modal" id="account-edit-modal" role="dialog" aria-modal="true" aria-labelledby="account-edit-title" tabindex="-1">
              <div class="form-modal-header">
                <div><p class="eyebrow">Access update</p><h2 id="account-edit-title">{{ account.name }}</h2><p class="form-modal-subtitle">{{ account.email }}</p></div>
                <button type="button" class="secondary" (click)="cancelEdit()" [disabled]="isBusy()" aria-label="Close access update dialog">Close</button>
              </div>
              <div class="form-modal-body">
                @if (editError()) { <div class="notice error" role="alert">{{ editError() }}</div> }
                <form class="form-grid" (ngSubmit)="saveAccess()">
                  <label>Role<select name="editRole" [(ngModel)]="editDraft.role" (ngModelChange)="roleChanged(editDraft)" required>@for (role of editableRoles(); track role.name) { <option [value]="role.name">{{ role.label }}</option> }</select></label>
                  @if (editDraft.role === 'education_officer') {
                    <label>Employee number<input name="editEmployeeNumber" [(ngModel)]="editDraft.employee_number" maxlength="80" required></label>
                  }
                  @if (needsSchool(editDraft.role)) { <label>School<select name="editSchool" [(ngModel)]="editDraft.school_id" required><option [ngValue]="null">Choose school</option>@for (school of setup.schools; track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
                  @if (editDraft.role === 'education_officer') {
                    <label>Access level<select name="editAccessLevel" [(ngModel)]="editDraft.access_level" (ngModelChange)="accessLevelChanged(editDraft)" required><option value="global">Global</option><option value="regional">Regional</option><option value="school">School</option></select></label>
                    @if (editDraft.access_level === 'regional') { <label>Region<select name="editRegion" [(ngModel)]="editDraft.region_id" required><option [ngValue]="null">Choose region</option>@for (region of setup.regions; track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label> }
                    @if (editDraft.access_level === 'school') { <label>School<select name="editOfficerSchool" [(ngModel)]="editDraft.school_id" required><option [ngValue]="null">Choose school</option>@for (school of setup.schools; track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
                  }
                  <div class="wide form-modal-actions"><button type="button" class="secondary" (click)="cancelEdit()" [disabled]="isBusy()">Cancel</button><button type="submit" [disabled]="isBusy()">{{ loading() ? 'Saving…' : 'Save access changes' }}</button></div>
                </form>
              </div>
            </section>
          </div>
        }
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './account-management.component.scss'],
})
export class AccountManagementComponent implements OnDestroy {
  private readonly api = inject(AccountManagementService);
  private readonly auth = inject(AuthService);
  private searchTimer: ReturnType<typeof setTimeout> | null = null;
  readonly currentUserId = computed(() => this.auth.currentUser()?.id ?? null);
  readonly options = signal<AccountOptions | null>(null);
  readonly accounts = signal<ManagedAccount[]>([]);
  readonly selected = signal<ManagedAccount | null>(null);
  private lastEditTrigger: HTMLElement | null = null;
  readonly editError = signal<string | null>(null);
  private lastDeleteTrigger: HTMLElement | null = null;
  readonly pendingDelete = signal<ManagedAccount | null>(null);
  readonly deleteError = signal<string | null>(null);
  readonly schoolFilter = signal<number | null>(null);
  readonly roleFilter = signal<StaffRole | ''>('');
  readonly searchFilter = signal('');
  readonly accountsLoading = signal(false);
  readonly accountsError = signal<string | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly isBusy = computed(() => this.loading() || this.accountsLoading());
  readonly hasActiveFilters = computed(() =>
    this.schoolFilter() !== null || this.roleFilter() !== '' || this.searchFilter().trim() !== '',
  );
  readonly editableRoles = computed(() => {
    const setup = this.options();
    if (!setup) return [];
    const target = this.selected();
    if (target?.roles.includes('system_admin') || setup.allow_peer_system_admin_creation) {
      return setup.roles;
    }
    return setup.create_roles;
  });
  editDraft = emptyAccountDraft();
  deleteChoice = '';

  constructor() { this.refresh(); }

  ngOnDestroy(): void {
    this.clearSearchTimer();
  }

  refresh(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.options().subscribe({
      next: (result) => {
        this.options.set(result.data);
        this.loading.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
    this.loadAccounts();
  }

  loadAccounts(): void {
    this.accountsLoading.set(true);
    this.accountsError.set(null);
    this.api.accounts(this.currentFilterParams()).subscribe({
      next: (result) => {
        this.accounts.set(result.data);
        this.accountsLoading.set(false);
      },
      error: (error: unknown) => {
        this.accountsLoading.set(false);
        this.accountsError.set(extractAccountErrorMessage(error));
      },
    });
  }

  onSchoolFilterChange(value: number | null): void {
    this.schoolFilter.set(value === null || value === undefined ? null : Number(value));
    this.loadAccounts();
  }

  onRoleFilterChange(value: StaffRole | ''): void {
    this.roleFilter.set(value ?? '');
    this.loadAccounts();
  }

  onSearchFilterChange(value: string): void {
    this.searchFilter.set(value ?? '');
    this.clearSearchTimer();
    this.searchTimer = setTimeout(() => {
      this.searchTimer = null;
      this.loadAccounts();
    }, 220);
  }

  clearFilters(): void {
    this.clearSearchTimer();
    this.schoolFilter.set(null);
    this.roleFilter.set('');
    this.searchFilter.set('');
    this.loadAccounts();
  }

  roleChanged(draft: AccountDraft): void {
    applyAccountRoleChange(draft);
  }

  accessLevelChanged(draft: AccountDraft): void {
    applyAccountAccessLevelChange(draft);
  }

  needsSchool(role: StaffRole): boolean {
    return roleNeedsSchool(role);
  }

  edit(account: ManagedAccount, trigger?: EventTarget | null): void {
    this.lastEditTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.selected.set(account);
    this.editError.set(null);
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
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('#account-edit-modal select[name="editRole"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelEdit(): void {
    const wasOpen = this.selected() !== null;
    this.selected.set(null);
    this.editError.set(null);
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastEditTrigger;
      this.lastEditTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) trigger.focus({ preventScroll: true });
      }, 0);
    }
  }

  saveAccess(): void {
    const account = this.selected();
    if (!account) return;
    this.loading.set(true);
    this.editError.set(null);
    this.error.set(null);
    this.api.updateAccess(account.id, this.editDraft).subscribe({
      next: () => {
        this.loading.set(false);
        this.cancelEdit();
        this.notice.set('Account access updated and recorded.');
        this.refresh();
      },
      error: (error: unknown) => {
        this.loading.set(false);
        this.editError.set(extractAccountErrorMessage(error));
      },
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

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.isBusy()) return;
    if (this.pendingDelete()) {
      this.cancelDelete();
    } else if (this.selected()) {
      this.cancelEdit();
    }
  }

  deleteAccount(account: ManagedAccount, trigger?: EventTarget | null): void {
    this.lastDeleteTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.pendingDelete.set(account);
    this.deleteChoice = '';
    this.deleteError.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('select[name="account_delete_confirmation"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelDelete(): void {
    const wasOpen = this.pendingDelete() !== null;
    this.pendingDelete.set(null);
    this.deleteChoice = '';
    this.deleteError.set(null);
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastDeleteTrigger;
      this.lastDeleteTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) {
          trigger.focus({ preventScroll: true });
        } else {
          document.getElementById('staff-accounts-panel')?.focus({ preventScroll: true });
        }
      }, 0);
    }
  }

  confirmDelete(): void {
    const account = this.pendingDelete();
    if (!account || this.deleteChoice !== 'delete') return;
    this.loading.set(true);
    this.deleteError.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteAccount(account.id).subscribe({
      next: (response) => {
        this.notice.set(response.message);
        this.cancelDelete();
        this.refresh();
      },
      error: (error: unknown) => {
        this.loading.set(false);
        this.deleteError.set(extractAccountErrorMessage(error));
      },
    });
  }

  formatRoles(roles: StaffRole[]): string {
    return roles.map((role) => this.roleLabel(role)).join(', ');
  }

  scopeLabel(scope: AccountScope, role: StaffRole | undefined): string {
    if (role === 'education_officer') {
      return scope.education_access_level === 'regional'
        ? this.regionName(scope.region_id)
        : scope.education_access_level === 'school' ? this.schoolName(scope.school_id) : 'Global';
    }
    return scope.school_ids.length ? scope.school_ids.map((id) => this.schoolName(id)).join(', ') : 'No school scope';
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

  private roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  private currentFilterParams(): AccountFilterParams | undefined {
    const schoolId = this.schoolFilter();
    const role = this.roleFilter();
    const search = this.searchFilter().trim();
    if (schoolId === null && !role && !search) {
      return undefined;
    }
    const params: AccountFilterParams = {};
    if (schoolId !== null) params.school_id = schoolId;
    if (role) params.role = role;
    if (search) params.search = search;
    return params;
  }

  private clearSearchTimer(): void {
    if (this.searchTimer !== null) {
      clearTimeout(this.searchTimer);
      this.searchTimer = null;
    }
  }

  private fail(error: unknown): void {
    this.loading.set(false);
    this.error.set(extractAccountErrorMessage(error));
  }
}
