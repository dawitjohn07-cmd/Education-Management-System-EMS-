import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, HostListener, inject, OnInit, signal } from '@angular/core';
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
    <main class="page" id="parent-registration">
      <header>
        <div><p class="eyebrow">Record Officer</p><h1>Register parent account</h1></div>
        <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p>
      </header>

      @if (pendingParentDelete(); as account) {
        <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !parentSaving() && cancelParentDelete()">
          <section class="confirmation-dialog" role="alertdialog" aria-modal="true" aria-labelledby="parent-delete-title" aria-describedby="parent-delete-description">
            <p class="eyebrow">Confirm deletion</p>
            <h2 id="parent-delete-title">Delete {{ account.first_name }} {{ account.last_name }}?</h2>
            <p id="parent-delete-description">The parent account and its student links will be permanently deleted. Student profiles and accounts will remain, and eligible students can be linked to another parent.</p>
            <p class="linked-student-summary"><strong>Linked students:</strong> {{ parentStudentSummary(account) }}</p>
            <label>Choose the action to confirm
              <select name="parent_delete_confirmation" [(ngModel)]="parentDeleteChoice" required>
                <option value="">Choose an action</option>
                <option value="delete">Permanently delete the parent and linked parent data</option>
              </select>
            </label>
            @if (parentManagementError()) { <div class="notice error" role="alert">{{ parentManagementError() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelParentDelete()" [disabled]="parentSaving()">Cancel</button><button class="danger" type="button" (click)="confirmParentDelete()" [disabled]="parentSaving() || parentDeleteChoice !== 'delete'">{{ parentSaving() ? 'Deleting…' : 'Delete parent account' }}</button></div>
          </section>
        </div>
      }

      <section class="panel">
        <h2>Parent details</h2>
        <p class="help">Choose one or more unlinked students already registered at your assigned school. Each student can be linked to only one parent account.</p>

        @if (studentsLoading()) { <p class="loading" role="status">Loading eligible students…</p> }
        @if (studentLoadError()) {
          <div class="notice error" role="alert">{{ studentLoadError() }}</div>
          <button type="button" class="secondary" (click)="loadEligibleStudents()">Try again</button>
        }

        @if (duplicateParent()) { <div class="notice error" role="alert">{{ registrationError() }}</div> }
        @else if (registrationError()) { <div class="notice error" role="alert">{{ registrationError() }}</div> }
        @if (registrationNotice()) { <div class="notice success" role="status">{{ registrationNotice() }}</div> }

        <form class="form-grid" (ngSubmit)="registerParent()">
          <label class="wide">Eligible students
            <div class="student-selector">
              @if (selectedStudents().length > 0) {
                <div class="selected-students" aria-label="Selected students">
                  @for (student of selectedStudents(); track student.id) {
                    <span class="selected-student">
                      {{ studentLabel(student) }}
                      <button type="button" class="remove-student" [attr.aria-label]="'Remove ' + studentLabel(student)" (click)="toggleStudentSelection(student.id)">×</button>
                    </span>
                  }
                </div>
              }
              <input
                name="student_search"
                type="search"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="eligible-student-options"
                [attr.aria-expanded]="studentComboOpen()"
                [attr.aria-label]="'Search and select students'"
                [(ngModel)]="studentSearch"
                (focus)="studentComboOpen.set(true)"
                (ngModelChange)="studentComboOpen.set(true)"
                placeholder="Search by student name or registration number"
                autocomplete="off">
              @if (!studentsLoading() && !studentLoadError() && students().length === 0) {
                <p class="empty student-options-empty" role="status">No unlinked students currently available. Register a student first.</p>
              }
              @if (studentComboOpen()) {
                <div class="student-options" id="eligible-student-options" role="group" aria-label="Matching eligible students">
                  @for (student of filteredEligibleStudents(); track student.id) {
                    <label class="student-option">
                      <input type="checkbox" [checked]="isStudentSelected(student.id)" (change)="toggleStudentSelection(student.id)">
                      <span>{{ studentLabel(student) }}</span>
                    </label>
                  }
                  @if (students().length > 0 && filteredEligibleStudents().length === 0) {
                    <p class="empty student-options-empty" role="status">No unlinked students match that search.</p>
                  }
                  <button type="button" class="secondary close-student-options" (click)="studentComboOpen.set(false)">Done</button>
                </div>
              }
            </div>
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
                <td><span class="badge" [attr.data-tone]="account.is_active ? 'ok' : 'bad'">{{ account.is_active ? 'Active' : 'Inactive' }}</span></td>
                <td><div class="table-actions"><button type="button" class="secondary" (click)="editParent(account, $event.currentTarget)">Edit</button><button type="button" class="secondary" (click)="startLinkingStudent(account)" [disabled]="parentSaving() || !account.is_active">Link student</button><button type="button" class="danger" (click)="deleteParent(account, $event.currentTarget)" [disabled]="parentSaving()">Delete</button></div></td>
              </tr>
              @if (linkingStudentToParent()?.id === account.id) {
                <tr class="parent-link-row">
                  <td colspan="5">
                    <div class="parent-link-controls">
                      <label>Choose an unlinked student
                        <select [name]="'link_student_' + account.id" [(ngModel)]="parentLinkStudentId" required>
                          <option [ngValue]="null">Choose a student</option>
                          @for (student of students(); track student.id) {
                            <option [ngValue]="student.id">{{ studentLabel(student) }}</option>
                          }
                        </select>
                      </label>
                      <div class="parent-link-actions">
                        <button type="button" (click)="linkSelectedStudent(account)" [disabled]="parentSaving() || studentsLoading() || parentLinkStudentId === null">{{ parentSaving() ? 'Linking…' : 'Link student to parent' }}</button>
                        <button type="button" class="secondary" (click)="cancelLinkingStudent()" [disabled]="parentSaving()">Cancel</button>
                      </div>
                    </div>
                  </td>
                </tr>
              }
            }
          </tbody></table></div>
        }
        @if (editingParent(); as account) {
          <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !parentSaving() && cancelParentEdit()">
            <section class="confirmation-dialog form-modal" id="parent-edit-panel" role="dialog" aria-modal="true" aria-labelledby="parent-edit-title" tabindex="-1">
              <div class="form-modal-header">
                <div><p class="eyebrow">Parent account</p><h2 id="parent-edit-title">Edit {{ account.first_name }} {{ account.last_name }}</h2></div>
                <button type="button" class="secondary" (click)="cancelParentEdit()" [disabled]="parentSaving()" aria-label="Close edit parent dialog">Close</button>
              </div>
              <div class="form-modal-body">
                @if (parentEditError()) { <div class="notice error" role="alert">{{ parentEditError() }}</div> }
                <form class="form-grid" (ngSubmit)="saveParent()">
                  <label>First name<input name="edit_parent_first_name" [(ngModel)]="parentEditDraft.first_name" maxlength="120" required></label>
                  <label>Last name<input name="edit_parent_last_name" [(ngModel)]="parentEditDraft.last_name" maxlength="120" required></label>
                  <label>Email<input name="edit_parent_email" type="email" [(ngModel)]="parentEditDraft.email" maxlength="255" required></label>
                  <label>Phone (optional)<input name="edit_parent_phone" [(ngModel)]="parentEditDraft.phone" maxlength="40"></label>
                  <div class="wide form-modal-actions"><button type="button" class="secondary" (click)="cancelParentEdit()" [disabled]="parentSaving()">Cancel</button><button type="submit" [disabled]="parentSaving()">{{ parentSaving() ? 'Saving…' : 'Save parent changes' }}</button></div>
                </form>
              </div>
            </section>
          </div>
        }
      </section>
    </main>
  `,
  styleUrl: './student-parent-registration.component.scss',
})
export class StudentParentRegistrationComponent implements OnInit {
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
  readonly parentEditError = signal<string | null>(null);
  readonly editingParent = signal<ManagedParentAccount | null>(null);
  private lastParentEditTrigger: HTMLElement | null = null;
  readonly linkingStudentToParent = signal<ManagedParentAccount | null>(null);
  readonly pendingParentDelete = signal<ManagedParentAccount | null>(null);
  readonly studentComboOpen = signal(false);

  studentIds: number[] = [];
  studentSearch = '';
  parentDeleteChoice = '';
  parentLinkStudentId: number | null = null;
  parent = { first_name: '', last_name: '', email: '', phone: '', relationship: '' };
  parentEditDraft: ParentAccountUpdateDraft = { first_name: '', last_name: '', email: '', phone: '' };

  ngOnInit(): void {
    this.loadEligibleStudents();
    this.loadParentAccounts();
  }

  studentLabel(student: ParentRegistrationStudentOption): string {
    const name = [student.first_name, student.middle_name, student.last_name].filter(Boolean).join(' ');
    return `${name} · ${student.registration_number}`;
  }

  filteredEligibleStudents(): ParentRegistrationStudentOption[] {
    const search = this.studentSearch.trim().toLocaleLowerCase();
    if (search === '') {
      return this.students();
    }

    return this.students().filter((student) => this.studentLabel(student).toLocaleLowerCase().includes(search));
  }

  selectedStudents(): ParentRegistrationStudentOption[] {
    const selectedIds = new Set(this.studentIds);
    return this.students().filter((student) => selectedIds.has(student.id));
  }

  isStudentSelected(studentId: number): boolean {
    return this.studentIds.includes(studentId);
  }

  toggleStudentSelection(studentId: number): void {
    if (!this.students().some((student) => student.id === studentId)) {
      return;
    }

    this.studentIds = this.isStudentSelected(studentId)
      ? this.studentIds.filter((selectedId) => selectedId !== studentId)
      : [...this.studentIds, studentId];
    this.clearRegistrationFeedback();
  }

  parentStudentSummary(account: ManagedParentAccount): string {
    return account.students.length === 0
      ? 'No linked students'
      : account.students.map((student) => `${student.first_name} ${student.last_name} · ${student.registration_number}`).join(', ');
  }

  loadEligibleStudents(): void {
    this.studentsLoading.set(true);
    this.studentLoadError.set(null);
    this.api.parentRegistrationStudents().subscribe({
      next: (response) => {
        this.students.set(response.data);
        const eligibleIds = new Set(response.data.map((student) => student.id));
        this.studentIds = this.studentIds.filter((studentId) => eligibleIds.has(studentId));
      },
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

  editParent(account: ManagedParentAccount, trigger?: EventTarget | null): void {
    this.lastParentEditTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.editingParent.set(account);
    this.parentEditDraft = {
      first_name: account.first_name,
      last_name: account.last_name,
      email: account.email ?? '',
      phone: account.phone ?? '',
    };
    this.parentEditError.set(null);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('#parent-edit-panel input[name="edit_parent_first_name"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelParentEdit(): void {
    const wasOpen = this.editingParent() !== null;
    this.editingParent.set(null);
    this.parentEditError.set(null);
    this.parentEditDraft = { first_name: '', last_name: '', email: '', phone: '' };
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastParentEditTrigger;
      this.lastParentEditTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) trigger.focus({ preventScroll: true });
      }, 0);
    }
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
    this.parentEditError.set(null);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.api.updateSchoolParent(account.id, payload).subscribe({
      next: (response) => {
        this.parentSaving.set(false);
        this.cancelParentEdit();
        this.parentManagementNotice.set(response.message);
        this.loadParentAccounts();
      },
      error: (error: unknown) => {
        this.parentSaving.set(false);
        this.parentEditError.set(this.requestErrorMessage(error));
      },
    });
  }

  startLinkingStudent(account: ManagedParentAccount): void {
    this.linkingStudentToParent.set(account);
    this.parentLinkStudentId = null;
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.loadEligibleStudents();
  }

  cancelLinkingStudent(): void {
    this.linkingStudentToParent.set(null);
    this.parentLinkStudentId = null;
  }

  linkSelectedStudent(account: ManagedParentAccount): void {
    const studentId = this.parentLinkStudentId;
    if (studentId === null || !this.students().some((student) => student.id === studentId)) {
      this.parentManagementError.set('Choose an eligible student from your assigned school.');
      return;
    }

    this.parentSaving.set(true);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.api.linkStudentToParent(account.id, studentId).subscribe({
      next: (response) => {
        this.parentSaving.set(false);
        this.cancelLinkingStudent();
        this.parentManagementNotice.set(response.message);
        this.loadEligibleStudents();
        this.loadParentAccounts();
      },
      error: (error: unknown) => {
        this.parentSaving.set(false);
        this.parentManagementError.set(this.requestErrorMessage(error));
        this.loadEligibleStudents();
      },
    });
  }

  private lastParentDeleteTrigger: HTMLElement | null = null;

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.parentSaving()) return;
    if (this.pendingParentDelete()) {
      this.cancelParentDelete();
    } else if (this.editingParent()) {
      this.cancelParentEdit();
    }
  }

  deleteParent(account: ManagedParentAccount, trigger?: EventTarget | null): void {
    this.lastParentDeleteTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.pendingParentDelete.set(account);
    this.parentDeleteChoice = '';
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('select[name="parent_delete_confirmation"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelParentDelete(): void {
    const wasOpen = this.pendingParentDelete() !== null;
    this.pendingParentDelete.set(null);
    this.parentDeleteChoice = '';
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastParentDeleteTrigger;
      this.lastParentDeleteTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) {
          trigger.focus({ preventScroll: true });
        }
      }, 0);
    }
  }

  confirmParentDelete(): void {
    const account = this.pendingParentDelete();
    if (!account || this.parentDeleteChoice !== 'delete') return;

    this.parentSaving.set(true);
    this.parentManagementError.set(null);
    this.parentManagementNotice.set(null);
    this.api.deleteSchoolParent(account.id).subscribe({
      next: (response) => {
        this.parentSaving.set(false);
        this.cancelParentDelete();
        this.parentManagementNotice.set(response.message);
        if (this.editingParent()?.id === account.id) this.cancelParentEdit();
        this.loadEligibleStudents();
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
