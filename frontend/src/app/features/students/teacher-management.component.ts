import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, HostListener, inject, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ManagedTeacherAccount, StudentApiService, TeacherAccountDraft } from './student-api.service';

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

@Component({
  selector: 'app-teacher-management',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header>
        <div><p class="eyebrow">School staff</p><h1>Teachers</h1><p class="page-description">Create and manage teacher accounts for your assigned school.</p></div>
        <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p>
      </header>

      <section class="panel">
        <h2>{{ editingTeacher() ? 'Edit teacher account' : 'Create teacher account' }}</h2>
        @if (formError()) { <div class="notice error" role="alert">{{ formError() }}</div> }
        @if (formNotice()) { <div class="notice success" role="status">{{ formNotice() }}</div> }
        <form class="form-grid" id="teacher-account-form" #teacherForm="ngForm" (ngSubmit)="saveTeacher()">
          <label>Full name<input name="teacher_name" [(ngModel)]="draft.name" maxlength="255" required></label>
          <label>Email<input name="teacher_email" type="email" [(ngModel)]="draft.email" maxlength="255" required></label>
          <label>First name<input name="teacher_first_name" [(ngModel)]="draft.first_name" maxlength="120" required></label>
          <label>Last name<input name="teacher_last_name" [(ngModel)]="draft.last_name" maxlength="120" required></label>
          <label>Employee number<input name="teacher_employee_number" [(ngModel)]="draft.employee_number" maxlength="80" required></label>
          <label>Phone (optional)<input name="teacher_phone" [(ngModel)]="draft.phone" maxlength="40"></label>
          <div class="wide form-actions"><button type="submit" [disabled]="saving() || !assignedSchool() || teacherForm.invalid">{{ saving() ? 'Saving…' : editingTeacher() ? 'Save teacher changes' : 'Create teacher account' }}</button>@if (editingTeacher()) { <button type="button" class="secondary" (click)="cancelEdit()" [disabled]="saving()">Cancel</button> }</div>
        </form>
        @if (!assignedSchool()) { <p class="notice error" role="alert">No active school is assigned to your account. Contact your administrator.</p> }
        @if (teacherForm.invalid) { <p class="help">Complete the required name, email, first name, last name, and employee number fields to enable the button.</p> }
        <p class="help">Your assigned school is set automatically. The teacher's initial password is emailed directly to them and is not shown to you.</p>
      </section>

      @if (pendingDelete(); as teacher) {
        <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !saving() && cancelDelete()">
          <section class="confirmation-dialog" role="alertdialog" aria-modal="true" aria-labelledby="teacher-delete-title" aria-describedby="teacher-delete-description">
            <p class="eyebrow">Confirm deletion</p>
            <h2 id="teacher-delete-title">Delete {{ teacher.name }}?</h2>
            <p id="teacher-delete-description">The teacher profile, login credentials, and linked teacher records will be permanently deleted. This cannot be undone.</p>
            <label>Choose the action to confirm
              <select name="teacher_delete_confirmation" [(ngModel)]="deleteChoice" required>
                <option value="">Choose an action</option>
                <option value="delete">Permanently delete the teacher and linked data</option>
              </select>
            </label>
            @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelDelete()" [disabled]="saving()">Cancel</button><button class="danger" type="button" (click)="confirmDelete()" [disabled]="saving() || deleteChoice !== 'delete'">{{ saving() ? 'Deleting…' : 'Delete teacher account' }}</button></div>
          </section>
        </div>
      }

      <section class="panel">
        <div class="panel-heading"><h2>Teacher accounts <small>{{ teachers().length }}</small></h2><button class="secondary" type="button" (click)="loadTeachers()" [disabled]="loading()">Refresh</button></div>
        @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
        @if (notice()) { <div class="notice success" role="status">{{ notice() }}</div> }
        @if (loading()) { <p class="help" role="status">Loading teacher accounts…</p> }
        @if (!loading() && teachers().length === 0) { <p class="empty">No teacher accounts are registered at this school.</p> }
        @if (teachers().length > 0) {
          <div class="table-wrap"><table><thead><tr><th>Teacher</th><th>Email</th><th>Employee number</th><th>Account status</th><th>Actions</th></tr></thead><tbody>
            @for (teacher of teachers(); track teacher.id) { <tr><td>{{ teacher.first_name }} {{ teacher.last_name }}</td><td>{{ teacher.email }}</td><td>{{ teacher.employee_number }}</td><td><span class="badge" [attr.data-tone]="teacher.is_active ? 'ok' : 'bad'">{{ teacher.is_active ? 'Active' : 'Inactive' }}</span></td><td><div class="table-actions"><button type="button" class="secondary" (click)="editTeacher(teacher)">Edit</button><button type="button" class="danger" (click)="deleteTeacher(teacher, $event.currentTarget)" [disabled]="saving()">Delete</button></div></td></tr> }
          </tbody></table></div>
        }
      </section>
    </main>
  `,
  styleUrl: './teacher-management.component.scss',
})
export class TeacherManagementComponent implements OnInit {
  private readonly api = inject(StudentApiService);
  private readonly auth = inject(AuthService);

  readonly assignedSchool = computed(() => this.auth.currentUser()?.schools?.[0] ?? null);
  readonly assignedSchoolName = computed(() => this.assignedSchool()?.name ?? 'Not assigned');
  readonly teachers = signal<ManagedTeacherAccount[]>([]);
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly formError = signal<string | null>(null);
  readonly formNotice = signal<string | null>(null);
  readonly editingTeacher = signal<ManagedTeacherAccount | null>(null);
  private lastDeleteTrigger: HTMLElement | null = null;
  readonly pendingDelete = signal<ManagedTeacherAccount | null>(null);

  draft: TeacherAccountDraft = this.emptyDraft();
  deleteChoice = '';

  ngOnInit(): void {
    this.loadTeachers();
  }

  loadTeachers(): void {
    if (!this.assignedSchool()) {
      this.teachers.set([]);
      return;
    }

    this.loading.set(true);
    this.error.set(null);
    this.api.schoolTeachers().subscribe({
      next: (response) => this.teachers.set(response.data),
      error: (error: unknown) => this.error.set(this.requestErrorMessage(error)),
      complete: () => this.loading.set(false),
    });
  }

  saveTeacher(): void {
    if (!this.assignedSchool()) return;
    const editing = this.editingTeacher();
    this.saving.set(true);
    this.formError.set(null);
    this.formNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    const payload = this.draft;
    const saved = (message: string): void => {
      this.saving.set(false);
      this.formNotice.set(message);
      this.notice.set(message);
      this.cancelEdit();
      this.loadTeachers();
    };
    const failed = (error: unknown): void => {
      const msg = this.requestErrorMessage(error);
      this.saving.set(false);
      this.formError.set(msg);
      this.error.set(msg);
    };
    if (editing) {
      this.api.updateTeacherAccount(editing.id, payload).subscribe({
        next: (response) => saved(response.message),
        error: failed,
      });
    } else {
      this.api.createTeacherAccount(payload).subscribe({
        next: (response) => saved(response.message),
        error: failed,
      });
    }
  }

  editTeacher(teacher: ManagedTeacherAccount): void {
    this.editingTeacher.set(teacher);
    this.draft = { name: teacher.name, email: teacher.email ?? '', first_name: teacher.first_name, last_name: teacher.last_name, employee_number: teacher.employee_number, phone: teacher.phone ?? '' };
    window.setTimeout(() => document.getElementById('teacher-account-form')?.scrollIntoView?.({ behavior: 'smooth', block: 'center' }), 0);
  }

  cancelEdit(): void {
    this.editingTeacher.set(null);
    this.draft = this.emptyDraft();
  }

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.pendingDelete() && !this.saving()) {
      this.cancelDelete();
    }
  }

  deleteTeacher(teacher: ManagedTeacherAccount, trigger?: EventTarget | null): void {
    this.lastDeleteTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.pendingDelete.set(teacher);
    this.deleteChoice = '';
    this.error.set(null);
    this.notice.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('select[name="teacher_delete_confirmation"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelDelete(): void {
    const wasOpen = this.pendingDelete() !== null;
    this.pendingDelete.set(null);
    this.deleteChoice = '';
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastDeleteTrigger;
      this.lastDeleteTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) {
          trigger.focus({ preventScroll: true });
        }
      }, 0);
    }
  }

  confirmDelete(): void {
    const teacher = this.pendingDelete();
    if (!teacher || this.deleteChoice !== 'delete') return;
    this.saving.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteTeacherAccount(teacher.id).subscribe({
      next: (response) => {
        this.saving.set(false);
        this.cancelDelete();
        this.notice.set(response.message);
        if (this.editingTeacher()?.id === teacher.id) this.cancelEdit();
        this.loadTeachers();
      },
      error: (error: unknown) => {
        this.saving.set(false);
        this.error.set(this.requestErrorMessage(error));
      },
    });
  }

  private emptyDraft(): TeacherAccountDraft {
    return { name: '', email: '', first_name: '', last_name: '', employee_number: '', phone: '' };
  }

  private requestErrorMessage(error: unknown): string {
    if (!(error instanceof HttpErrorResponse)) return 'The request could not be completed.';
    if (isRecord(error.error)) {
      const validationErrors = error.error['errors'];
      if (isRecord(validationErrors)) {
        const messages = Object.values(validationErrors).flatMap((value) => Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : []);
        if (messages.length > 0) return messages.join(' ');
      }
      if (typeof error.error['message'] === 'string') return error.error['message'];
    }
    return error.status === 0 ? 'Could not connect to EMS. Check the connection and try again.' : 'The request could not be completed.';
  }
}
