import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import {
  AccountDraft,
  AccountManagementService,
  AccountOptions,
  applyAccountAccessLevelChange,
  applyAccountRoleChange,
  emptyAccountDraft,
  extractAccountErrorMessage,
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
          <a routerLink="/admin/accounts">← Accounts &amp; Access</a>
          <p class="eyebrow">System administration</p>
          <h1>Create Account</h1>
          <p class="page-description">Create an authorized staff account and assign its role and access scope. Initial sign-in credentials are sent directly by email.</p>
        </div>
        <a class="secondary button-link" routerLink="/admin/accounts">Back to list</a>
      </header>

      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) {
        <div class="notice success" role="status">
          <span>{{ notice() }}</span>
          <a class="inline-back-link" routerLink="/admin/accounts">View Accounts &amp; Access →</a>
        </div>
      }
      @if (loadingOptions()) { <p class="help" role="status">Loading role and school options…</p> }

      @if (options(); as setup) {
        <section class="panel" id="create-account-panel">
          <h2>Staff account details</h2>
          <form class="form-grid" id="create-staff-account-form" (ngSubmit)="createAccount()">
            <label>Name<input name="newName" [(ngModel)]="draft.name" maxlength="255" required></label>
            <label>Email<input name="newEmail" type="email" [(ngModel)]="draft.email" maxlength="255" required></label>
            <label>Role
              <select name="newRole" [(ngModel)]="draft.role" (ngModelChange)="roleChanged(draft)" required>
                @for (role of setup.create_roles; track role.name) {
                  <option [value]="role.name">{{ role.label }}</option>
                }
              </select>
            </label>
            @if (draft.role === 'education_officer') {
              <label>Employee number<input name="newEmployeeNumber" [(ngModel)]="draft.employee_number" maxlength="80" required></label>
            }
            @if (needsSchool(draft.role)) {
              <label>School
                <select name="newSchool" [(ngModel)]="draft.school_id" required>
                  <option [ngValue]="null">Choose school</option>
                  @for (school of setup.schools; track school.id) {
                    <option [ngValue]="school.id">{{ school.name }}</option>
                  }
                </select>
              </label>
            }
            @if (draft.role === 'education_officer') {
              <label>Access level
                <select name="newAccessLevel" [(ngModel)]="draft.access_level" (ngModelChange)="accessLevelChanged(draft)" required>
                  <option value="global">Global</option>
                  <option value="regional">Regional</option>
                  <option value="school">School</option>
                </select>
              </label>
              @if (draft.access_level === 'regional') {
                <label>Region
                  <select name="newRegion" [(ngModel)]="draft.region_id" required>
                    <option [ngValue]="null">Choose region</option>
                    @for (region of setup.regions; track region.id) {
                      <option [ngValue]="region.id">{{ region.name }}</option>
                    }
                  </select>
                </label>
              }
              @if (draft.access_level === 'school') {
                <label>School
                  <select name="newOfficerSchool" [(ngModel)]="draft.school_id" required>
                    <option [ngValue]="null">Choose school</option>
                    @for (school of setup.schools; track school.id) {
                      <option [ngValue]="school.id">{{ school.name }}</option>
                    }
                  </select>
                </label>
              }
            }
            <div class="wide form-actions">
              <button type="submit" [disabled]="submitting()">{{ submitting() ? 'Creating…' : 'Create account' }}</button>
              <a class="secondary button-link" routerLink="/admin/accounts">Cancel</a>
            </div>
          </form>
        </section>
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss'],
  styles: [`
    header a.button-link,
    .form-actions a.button-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 42px;
      padding: 0.55rem 1rem;
      border: 1px solid rgba(16, 48, 42, 0.1);
      border-radius: 13px;
      background: var(--surface);
      color: var(--ink);
      font-weight: 700;
      text-decoration: none;
    }
    .form-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; }
    .notice.success { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; }
    .inline-back-link { font-weight: 650; color: inherit; }
  `],
})
export class CreateAccountComponent {
  private readonly api = inject(AccountManagementService);
  readonly options = signal<AccountOptions | null>(null);
  readonly loadingOptions = signal(false);
  readonly submitting = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  draft: AccountDraft = emptyAccountDraft();

  constructor() {
    this.loadOptions();
  }

  loadOptions(): void {
    this.loadingOptions.set(true);
    this.error.set(null);
    this.api.options().subscribe({
      next: (result) => {
        this.options.set(result.data);
        const firstRole = result.data.create_roles?.[0]?.name;
        if (firstRole && !result.data.create_roles.some((r) => r.name === this.draft.role)) {
          this.draft.role = firstRole;
          this.roleChanged(this.draft);
        }
        this.loadingOptions.set(false);
      },
      error: (err: unknown) => {
        this.loadingOptions.set(false);
        this.error.set(extractAccountErrorMessage(err, 'Account options could not be loaded.'));
      },
    });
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

  createAccount(): void {
    this.submitting.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.create(this.draft).subscribe({
      next: (response) => {
        this.submitting.set(false);
        this.notice.set(response.message);
        const firstRole = this.options()?.create_roles?.[0]?.name ?? 'record_officer';
        this.draft = { ...emptyAccountDraft(), role: firstRole };
        this.roleChanged(this.draft);
      },
      error: (err: unknown) => {
        this.submitting.set(false);
        this.error.set(extractAccountErrorMessage(err));
      },
    });
  }
}
