import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import {
  ManagedParentAccount,
  ParentAccountRegistrationDraft,
  ParentAccountUpdateDraft,
  ParentRegistrationStudentOption,
  StudentApiService,
} from './student-api.service';

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

@Component({
  selector: 'app-student-parent-registration',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header>
        <div><p class="eyebrow">Record Officer</p><h1>Register parent account</h1></div>
        <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p>
      </header>

      <section class="panel">
        <h2>Parent details</h2>
        <p class="help">Choose one or more unlinked students already registered at your assigned school. Each student can be linked to only one parent account.</p>

        @if (studentsLoading()) { <p class="loading" role="status">Loading eligible students…</p> }
        @if (studentLoadError()) {
          <div class="notice error" role="alert">{{ studentLoadError() }}</div>
          <button type="button" class="secondary" (click)="loadEligibleStudents()">Try again</button>
        }
        @if (!studentsLoading() && !studentLoadError() && students().length === 0) {
          <p class="empty" role="status">No active students are registered at your assigned school yet. Register a student first, then return here to add their parent.</p>
        }

        @if (students().length > 0) {
          @if (duplicateParent()) { <div class="notice error" role="alert">{{ registrationError() }}</div> }
          @else if (registrationError()) { <div class="notice error" role="alert">{{ registrationError() }}</div> }
          @if (registrationNotice()) { <div class="notice success" role="status">{{ registrationNotice() }}</div> }

          <form class="form-grid" (ngSubmit)="registerParent()">
            <label class="wide">Eligible students
              <select name="student_ids" [(ngModel)]="studentIds" multiple size="6" required>
                @for (student of students(); track student.id) {
                  <option [ngValue]="student.id">{{ studentLabel(student) }}</option>
                }
              </select>
            </label>
            <label>Parent first name<input name="first_name" [(ngModel)]="parent.first_name" maxlength="120" required></label>
            <label>Parent last name<input name="last_name" [(ngModel)]="parent.last_name" maxlength="120" required></label>
            <label>Parent email<input name="email" type="email" [(ngModel)]="parent.email" maxlength="255" (ngModelChange)="clearRegistrationFeedback()" required></label>
            <label>Phone (optional)<input name="phone" [(ngModel)]="parent.phone" maxlength="40"></label>
            <label class="wide">Relationship to student<input name="relationship" [(ngModel)]="parent.relationship" maxlength="50" placeholder="Mother, father, guardian"></label>
            <div class="wide">
              <button type="submit" [disabled]="saving() || studentsLoading() || studentIds.length === 0">
                {{ saving() ? 'Registering parent…' : 'Register parent account' }}
              </button>
            </div>
          </form>
          <p class="help">The parent receives their initial password by email and must change it at first sign-in. The password is not shown here.</p>
        }
      </section>

      <section class="panel">
        <h2>Parent accounts <small>{{ parentAccounts().length }}</small></h2>
        @if (parentManagementError()) { <div class="notice error" role="alert">{{ parentManagementError() }}</div> }
        @if (parentManagementError()) { <button type="button" class="secondary" (click)="loadParentAccounts()">Try again</button> }
        @if (parentManagementNotice()) { <div class="notice success" role="status">{{ parentManagementNotice() }}</div> }
        @if (parentAccountsLoading()) { <p class="loading" role="status">Loading parent accounts…</p> }
        @if (!parentAccountsLoading() && !parentManagementError() && parentAccounts().length === 0) {
          <p class="empty" role="status">No parent accounts are linked to students at this school.</p>
        }
        @if (parentAccounts().length > 0) {
          <div class="table-wrap"><table><thead><tr><th>Parent</th><th>Email</th><th>Linked students</th><th>Status</th><th>Actions</th></tr></thead><tbody>
            @for (account of parentAccounts(); track account.id) {
              <tr>
                <td>{{ account.first_name }} {{ account.last_name }}</td>
                <td>{{ account.email }}</td>
                <td>{{ parentStudentSummary(account) }}</td>
                <td>{{ account.is_active ? 'Active' : 'Inactive' }}</td>
                <td><button type="button" class="secondary" (click)="editParent(account)">Edit</button> <button type="button" class="secondary" (click)="deleteParent(account)" [disabled]="parentSaving()">Delete</button></td>
              </tr>
            }
          </tbody></table></div>
        }
        @if (editingParent(); as account) {
          <h3>Edit {{ account.first_name }} {{ account.last_name }}</h3>
          <form class="form-grid" (ngSubmit)="saveParent()">
            <label>First name<input name="edit_parent_first_name" [(ngModel)]="parentEditDraft.first_name" maxlength="120" required></label>
            <label>Last name<input name="edit_parent_last_name" [(ngModel)]="parentEditDraft.last_name" maxlength="120" required></label>
            <label>Email<input name="edit_parent_email" type="email" [(ngModel)]="parentEditDraft.email" maxlength="255" required></label>
            <label>Phone (optional)<input name="edit_parent_phone" [(ngModel)]="parentEditDraft.phone" maxlength="40"></label>
            <div class="wide"><button type="submit" [disabled]="parentSaving()">Save parent changes</button> <button type="button" class="secondary" (click)="cancelParentEdit()" [disabled]="parentSaving()">Cancel</button></div>
          </form>
        }
      </section>
    </main>
  `,
  styleUrl: './student-parent-registration.component.scss',
})
export class StudentParentRegistrationComponent {
  private readonly api = inject(StudentApiService);
  private readonly auth = inject(AuthService);

  readonly assignedSchoolName = computed(() => this.auth.currentUser()?.schools?.[0]?.name ?? 'Not assigned');
  readonly students = signal<ParentRegistrationStudentOption[]>([]);
  readonly studentsLoading = signal(true);
  readonly studentLoadError = signal<string | null>(null);
  readonly saving = signal(false);
  readonly registrationError = signal<string | null>(null);
  readonly registrationNotice = signal<string | null>(null);
  readonly duplicateParent = signal(false);
  readonly parentAccounts = signal<ManagedParentAccount[]>([]);
  readonly parentAccountsLoading = signal(true);
  readonly parentSaving = signal(false);
  readonly parentManagementError = signal<string | null>(null);
  readonly parentManagementNotice = signal<string | null>(null);
  readonly editingParent = signal<ManagedParentAccount | null>(null);

  studentIds: number[] = [];
  parent = { first_name: '', last_name: '', email: '', phone: '', relationship: '' };
  parentEditDraft: ParentAccountUpdateDraft = { first_name: '', last_name: '', email: '', phone: '' };

  constructor() {
    this.loadEligibleStudents();
    this.loadParentAccounts();
  }

  studentLabel(student: ParentRegistrationStudentOption): string {
    const name = [student.first_name, student.middle_name, student.last_name].filter(Boolean).join(' ');
    return `${name} · ${student.registration_number}`;
  }

  parentStudentSummary(account: ManagedParentAccount): string {
    return account.students.map((student) => `${student.first_name} ${student.last_name} · ${student.registration_number}`).join(', ');
  }

  loadEligibleStudents(): void {
    this.studentsLoading.set(true);
    this.studentLoadError.set(null);
    this.api.parentRegistrationStudents().subscribe({
      next: (response) => this.students.set(response.data),
      error: (error: unknown) => {
        this.studentsLoading.set(false);
        this.studentLoadError.set(this.requestErrorMessage(error));
      },
      complete: () => this.studentsLoading.set(false),
    });
  }

  registerParent(): void {
    const studentIds = [...new Set(this.studentIds)];
    const eligibleIds = new Set(this.students().map((student) => student.id));
    if (studentIds.length === 0 || studentIds.some((studentId) => !eligibleIds.has(studentId))) {
      this.duplicateParent.set(false);
      this.registrationError.set('Select one or more eligible registered students before creating the parent account.');
      return;
    }

    const payload: ParentAccountRegistrationDraft = {
      student_ids: studentIds,
      first_name: this.parent.first_name.trim(),
      last_name: this.parent.last_name.trim(),
      email: this.parent.email.trim(),
      phone: this.parent.phone.trim() || null,
      relationship: this.parent.relationship.trim() || null,
    };
    this.saving.set(true);
    this.clearRegistrationFeedback();

    this.api.registerParentAccount(payload).subscribe({
      next: (response) => {
        this.saving.set(false);
        this.registrationNotice.set(response.message);
        this.parent = { first_name: '', last_name: '', email: '', phone: '', relationship: '' };
        this.studentIds = [];
        this.loadEligibleStudents();
        this.loadParentAccounts();
      },
      error: (error: unknown) => {
        this.saving.set(false);
        const duplicate = this.isDuplicateParentError(error);
        this.duplicateParent.set(duplicate);
        this.registrationError.set(duplicate
          ? 'An account with this email already exists. No duplicate parent account was created; verify the email or use a different address.'
          : this.requestErrorMessage(error));
      },
    });
  }

  clearRegistrationFeedback(): void {
    this.duplicateParent.set(false);
    this.registrationError.set(null);
    this.registrationNotice.set(null);
  }

  loadParentAccounts(): void {
    this.parentAccountsLoading.set(true);
    this.parentManagementError.set(null);
    this.api.schoolParents().subscribe({
      next: (response) => this.parentAccounts.set(response.data),
      error: (error: unknown) => {
        this.parentAccountsLoading.set(false);
        this.parentManagementError.set(this.requestErrorMessage(error));
      },
      complete: () => this.parentAccountsLoading.set(false),
    });
  }

  editParent(account: ManagedParentAccount): void {
    this.editingParent.set(account);
    this.parentEditDraft = {
      first_name: account.first_name,
      last_name: account.last_name,
      email: account.email ?? '',
      phone: account.phone ?? '',
    };
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
  }

  cancelParentEdit(): void {
    this.editingParent.set(null);
    this.parentEditDraft = { first_name: '', last_name: '', email: '', phone: '' };
  }

  saveParent(): void {
    const account = this.editingParent();
    if (!account) return;

    const payload: ParentAccountUpdateDraft = {
      first_name: this.parentEditDraft.first_name.trim(),
      last_name: this.parentEditDraft.last_name.trim(),
      email: this.parentEditDraft.email.trim(),
      phone: (this.parentEditDraft.phone ?? '').trim() || null,
    };
    this.parentSaving.set(true);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.api.updateSchoolParent(account.id, payload).subscribe({
      next: (response) => {
        this.parentSaving.set(false);
        this.parentManagementNotice.set(response.message);
        this.cancelParentEdit();
        this.loadParentAccounts();
      },
      error: (error: unknown) => {
        this.parentSaving.set(false);
        this.parentManagementError.set(this.requestErrorMessage(error));
      },
    });
  }

  deleteParent(account: ManagedParentAccount): void {
    const linkedStudents = account.students.map((student) => this.studentLabel({
      id: student.id,
      registration_number: student.registration_number,
      first_name: student.first_name,
      middle_name: null,
      last_name: student.last_name,
    })).join(', ');
    if (!window.confirm(`Permanently delete parent ${account.first_name} ${account.last_name} (${account.email}) and unlink ${linkedStudents}? Student records and history will be retained. Accounts referenced by communication history cannot be deleted.`)) {
      return;
    }

    this.parentSaving.set(true);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.api.deleteSchoolParent(account.id).subscribe({
      next: (response) => {
        this.parentSaving.set(false);
        this.parentManagementNotice.set(response.message);
        if (this.editingParent()?.id === account.id) this.cancelParentEdit();
        this.loadParentAccounts();
      },
      error: (error: unknown) => {
        this.parentSaving.set(false);
        this.parentManagementError.set(this.requestErrorMessage(error));
      },
    });
  }

  private isDuplicateParentError(error: unknown): boolean {
    if (!(error instanceof HttpErrorResponse) || error.status !== 422 || !isRecord(error.error)) {
      return false;
    }

    const errors = error.error['errors'];
    if (!isRecord(errors)) {
      return false;
    }

    const emailErrors = errors['email'];
    return Array.isArray(emailErrors)
      && emailErrors.some((message) => typeof message === 'string' && /already been taken|unique/i.test(message));
  }

  private requestErrorMessage(error: unknown): string {
    if (!(error instanceof HttpErrorResponse)) {
      return 'The request could not be completed.';
    }

    if (isRecord(error.error)) {
      const errors = error.error['errors'];
      if (isRecord(errors)) {
        const messages = Object.values(errors).flatMap((value) => (
          Array.isArray(value) ? value.filter((message): message is string => typeof message === 'string') : []
        ));
        if (messages.length > 0) {
          return messages.join(' ');
        }
      }

      const message = error.error['message'];
      if (typeof message === 'string') {
        return message;
      }
    }

    return error.status === 0
      ? 'Could not connect to EMS. Check the connection and try again.'
      : 'The request could not be completed.';
  }
}
