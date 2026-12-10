import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, HostListener, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AcademicOptions, StudentApiService, StudentView } from './student-api.service';

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

@Component({
  selector: 'app-student-operations',
  standalone: true,
  imports: [FormsModule, RouterLink],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Student records</p><h1>Students</h1><p class="page-description">Register students, manage enrollment, and review the authorized student roster for your school.</p></div><button class="secondary" type="button" (click)="loadStudents()">Refresh</button></header>
      @if (canRegister()) {
        <nav class="student-quick-actions" aria-label="Student account actions">
          <button class="secondary" type="button" (click)="scrollToRegistration('student-registration')">Register student</button>
          <a class="secondary" routerLink="/parent-registration">Register parent</a>
        </nav>
      }
      @if (studentPendingDelete(); as student) {
        <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !busy() && cancelStudentDelete()">
          <section class="confirmation-dialog" role="alertdialog" aria-modal="true" aria-labelledby="student-delete-title" aria-describedby="student-delete-description">
            <p class="eyebrow">Confirm deletion</p>
            <h2 id="student-delete-title">Delete {{ student.first_name }} {{ student.last_name }}?</h2>
            <p id="student-delete-description">The student profile, login credentials, and linked student records will be permanently deleted. This cannot be undone.</p>
            <label>Choose the action to confirm
              <select name="student_delete_confirmation" [(ngModel)]="studentDeleteChoice" required>
                <option value="">Choose an action</option>
                <option value="delete">Permanently delete the student and all linked data</option>
              </select>
            </label>
            @if (rosterError()) { <div class="notice error" role="alert">{{ rosterError() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelStudentDelete()" [disabled]="busy()">Cancel</button><button class="danger" type="button" (click)="confirmStudentDelete()" [disabled]="busy() || studentDeleteChoice !== 'delete'">{{ busy() ? 'Deleting…' : 'Delete student account' }}</button></div>
          </section>
        </div>
      }
      @if (busy()) { <p role="status">Loading…</p> }

      @if (canRegister()) {
        <section class="panel" id="student-registration"><p class="eyebrow">Record officer</p><h2>Register student and enroll for year</h2>
          @if (registrationError()) { <div class="notice error" role="alert">{{ registrationError() }}</div> }
          @if (registrationNotice()) { <div class="notice success" role="status">{{ registrationNotice() }}</div> }
          @if (options(); as setup) {
          <form class="form-grid" (ngSubmit)="register()">
            <label>Registration number<input name="registration_number" [(ngModel)]="registration.registration_number" maxlength="80" required></label>
            <label>First name<input name="first_name" [(ngModel)]="registration.first_name" maxlength="120" required></label>
            <label>Middle name<input name="middle_name" [(ngModel)]="registration.middle_name" maxlength="120"></label>
            <label>Last name<input name="last_name" [(ngModel)]="registration.last_name" maxlength="120" required></label>
            <label>Date of birth<input name="date_of_birth" type="date" [(ngModel)]="registration.date_of_birth"></label>
            <label>Gender<select name="gender" [(ngModel)]="registration.gender"><option value="">Not specified</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
            <label>Grade Level<select name="class_id" [ngModel]="registration.school_class_id" (ngModelChange)="registrationClassChanged($event)" required><option [ngValue]="null">Select grade level</option>@for (item of registrationClasses(setup); track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }}</option> }</select></label>
            <label>Section<select name="section_id" [(ngModel)]="registration.section_id" [disabled]="!selectedClass()" required><option [ngValue]="null">Select section</option>@if (selectedClass(); as selectedGrade) { @if (!selectedGrade.sections.length) { <option disabled>No sections configured for this grade</option> } @for (section of selectedGrade.sections; track section.id) { <option [ngValue]="section.id">{{ section.name }}</option> } } @else { <option disabled>Select a grade level first</option> }</select></label>
            @if (selectedClass(); as selectedGrade) { @if (selectedSection(); as selectedSection) { <p class="school-scope-label">Class: <strong>Class {{ selectedGrade.grade_level.sequence }}/{{ selectedSection.name }}</strong></p> } }
            <label>Enrolled on<input name="enrolled_on" type="date" [(ngModel)]="registration.enrolled_on" required></label>
            <label>Student account email (optional)<input name="student_account_email" type="email" [(ngModel)]="registration.student_account_email" maxlength="255"></label>
            <div class="wide"><button type="submit" [disabled]="busy() || !selectedSchoolId">Register student and enroll</button></div>
          </form>
          } @else {
            @if (optionsLoading()) { <p role="status">Loading your assigned school's registration options…</p> }
            @else { <p class="notice error" role="alert">{{ optionsError() || 'Student registration options could not be loaded.' }}</p><button type="button" class="secondary" (click)="loadSchoolOptions()">Retry loading registration options</button> }
          }
        </section>
      }

      @if (editingStudent(); as student) {
        <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !busy() && cancelStudentEdit()">
          <section class="confirmation-dialog form-modal" id="student-edit-panel" role="dialog" aria-modal="true" aria-labelledby="student-edit-title" tabindex="-1">
            <div class="form-modal-header">
              <div><p class="eyebrow">Record officer</p><h2 id="student-edit-title">Edit {{ student.first_name }} {{ student.last_name }}</h2></div>
              <button type="button" class="secondary" (click)="cancelStudentEdit()" [disabled]="busy()" aria-label="Close edit student dialog">Close</button>
            </div>
            <div class="form-modal-body">
              @if (editError()) { <div class="notice error" role="alert">{{ editError() }}</div> }
              @if (editNotice()) { <div class="notice success" role="status">{{ editNotice() }}</div> }
              <form class="form-grid" (ngSubmit)="saveStudentEdit()">
                <label>First name<input name="edit_student_first_name" [(ngModel)]="studentEditDraft.first_name" maxlength="120" required></label>
                <label>Middle name<input name="edit_student_middle_name" [(ngModel)]="studentEditDraft.middle_name" maxlength="120"></label>
                <label>Last name<input name="edit_student_last_name" [(ngModel)]="studentEditDraft.last_name" maxlength="120" required></label>
                <label>Date of birth<input name="edit_student_date_of_birth" type="date" [(ngModel)]="studentEditDraft.date_of_birth"></label>
                <label>Gender<select name="edit_student_gender" [(ngModel)]="studentEditDraft.gender"><option value="">Not specified</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
                <label>Status<select name="edit_student_status" [(ngModel)]="studentEditDraft.status" required><option value="active">Active</option><option value="inactive">Inactive</option><option value="graduated">Graduated</option><option value="transferred">Transferred</option></select></label>
                <div class="wide form-modal-actions"><button type="button" class="secondary" (click)="cancelStudentEdit()" [disabled]="busy()">Cancel</button><button type="submit" [disabled]="busy()">{{ busy() ? 'Saving…' : 'Save student' }}</button></div>
              </form>
            </div>
          </section>
        </div>
      }

      @if (canRegister()) {
        @if (enrollmentStudent(); as student) {
          @if (options(); as setup) {
            <div class="dialog-backdrop" (click)="$event.target === $event.currentTarget && !busy() && cancelEnrollment()">
              <section class="confirmation-dialog form-modal" id="student-enroll-modal" role="dialog" aria-modal="true" aria-labelledby="student-enroll-title" tabindex="-1">
                <div class="form-modal-header">
                  <div><p class="eyebrow">Record officer</p><h2 id="student-enroll-title">Enroll {{ student.first_name }} {{ student.last_name }} for another academic year</h2></div>
                  <button type="button" class="secondary" (click)="cancelEnrollment()" [disabled]="busy()" aria-label="Close enrollment dialog">Close</button>
                </div>
                <div class="form-modal-body">
                  @if (enrollmentError()) { <div class="notice error" role="alert">{{ enrollmentError() }}</div> }
                  @if (enrollmentNotice()) { <div class="notice success" role="status">{{ enrollmentNotice() }}</div> }
                  <form class="form-grid" (ngSubmit)="enrollStudent()">
                    <label>Academic year<select name="enrollment_year" [(ngModel)]="enrollmentDraft.academic_year_id" (ngModelChange)="enrollmentYearChanged()" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
                    <label>Grade Level<select name="enrollment_class" [(ngModel)]="enrollmentDraft.school_class_id" (ngModelChange)="enrollmentClassChanged()" required><option [ngValue]="null">Choose grade level</option>@for (item of enrollmentClasses(); track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }}</option> }</select></label>
                    <label>Section<select name="enrollment_section" [(ngModel)]="enrollmentDraft.section_id" required><option [ngValue]="null">Choose section</option>@for (section of enrollmentClass()?.sections ?? []; track section.id) { <option [ngValue]="section.id">{{ section.name }}</option> }</select></label>
                    <label>Enrolled on<input name="enrollment_date" type="date" [(ngModel)]="enrollmentDraft.enrolled_on" required></label>
                    <div class="wide form-modal-actions"><button class="secondary" type="button" (click)="cancelEnrollment()" [disabled]="busy()">Cancel</button><button type="submit" [disabled]="busy() || !enrollmentDraft.academic_year_id || !enrollmentDraft.school_class_id || !enrollmentDraft.section_id">{{ busy() ? 'Enrolling…' : 'Enroll student' }}</button></div>
                  </form>
                  <p class="help">The selected year, class, and section must belong to this student's school. A student can have only one enrollment per academic year.</p>
                </div>
              </section>
            </div>
          }
        }
      }

      @if (isTeacher()) {
        <section class="panel"><h2>Assigned section</h2>
          @if (assignments().length === 0) { <p class="empty">No active assigned sections were found.</p> }
          @else { <label>Section and subject<select name="assignment" [(ngModel)]="assignmentKey" (ngModelChange)="loadAssignedRoster()">@for (item of assignments(); track item.section_id + ':' + item.subject_id) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label> }
        </section>
      } @else {
        <section class="panel filters" id="student-search-filters">
          @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> }
          @else { <label>School<select name="school" [(ngModel)]="selectedSchoolId" (ngModelChange)="loadSchoolOptions()"><option [ngValue]="null">All authorized schools</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          @if (options(); as setup) { <label>Academic year<select name="year" [(ngModel)]="filters.academic_year_id" (ngModelChange)="academicYearChanged()"><option [ngValue]="null">All academic years</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
            <label>Section<select name="section" [(ngModel)]="filters.section_id" (ngModelChange)="loadStudents(1)"><option [ngValue]="null">All sections</option>@for (schoolClass of filterClasses(setup); track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.grade_level.name }} section {{ section.name }}@if (filters.academic_year_id === null) { ({{ academicYearName(setup, schoolClass.academic_year_id) }}) }</option> } }</select></label> }
          <label>Status<select name="status" [(ngModel)]="filters.status" (ngModelChange)="loadStudents(1)"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option><option value="graduated">Graduated</option><option value="transferred">Transferred</option></select></label>
          <label>Search<input name="search" type="search" [(ngModel)]="filters.search" (ngModelChange)="searchChanged()" placeholder="Name or registration number"></label>
          @if (hasActiveFilters()) { <div class="filter-action"><button class="secondary" type="button" (click)="resetFilters()" [disabled]="busy()">Clear filters</button></div> }
        </section>
      }

      <section class="panel" id="student-roster-panel"><div class="panel-heading"><div><p class="eyebrow">Authorized roster</p><h2>Students <small>{{ studentCount() }}</small></h2></div><div class="card-actions"><button class="secondary" type="button" (click)="loadStudents(1)">Search</button>@if (canManageAcademics()) { <button type="button" (click)="downloadRoster()" [disabled]="busy() || !selectedSchoolId || !isSelectedYearCurrent()">Download current-year roster CSV</button> }</div></div>
        @if (rosterError()) { <div class="notice error" role="alert">{{ rosterError() }}</div> }
        @if (rosterNotice()) { <div class="notice success" role="status">{{ rosterNotice() }}</div> }
        @if (canManageAcademics() && filters.academic_year_id && !isSelectedYearCurrent()) { <p class="help">Choose the school's active current academic year to export its roster.</p> }
        @if (canManageAcademics() && !filters.academic_year_id) { <p class="help">Select the school's active current academic year to export its roster.</p> }
        @if (students().length === 0 && !busy()) { <p class="empty">No students matched these filters.</p> }
        <div class="table-wrap"><table><thead><tr><th>Registration</th><th>Student</th><th>Class</th><th>Status</th>@if (canRegister()) { <th>Actions</th> }</tr></thead><tbody>@for (student of students(); track student.id) { <tr><td>{{ student.registration_number }}</td><td>{{ student.first_name }} {{ student.middle_name || '' }} {{ student.last_name }}</td><td>{{ student.enrollments[0]?.class || 'Not enrolled' }}</td><td><span class="badge" [attr.data-tone]="student.status === 'active' ? 'ok' : student.status === 'inactive' ? 'bad' : 'info'">{{ student.status }}</span></td>@if (canRegister()) { <td><div class="table-actions"><button class="secondary" type="button" (click)="editStudent(student, $event.currentTarget)">Edit</button><button class="secondary" type="button" (click)="openEnrollment(student, $event.currentTarget)">Enroll for another year</button><button class="danger" type="button" (click)="deleteStudent(student, $event.currentTarget)" [disabled]="busy()">Delete</button></div></td> }</tr> }</tbody></table></div>
        @if (studentCount() > 0) {
          <nav class="pagination-bar" aria-label="Students pagination">
            <p class="pagination-summary">Showing {{ rangeFrom() ?? 0 }}–{{ rangeTo() ?? students().length }} of {{ studentCount() }} students</p>
            <div class="pagination-controls">
              <label class="pagination-size">Rows per page
                <select name="per_page" [ngModel]="perPage()" (ngModelChange)="perPageChanged($event)">
                  <option [ngValue]="25">25</option>
                  <option [ngValue]="50">50</option>
                  <option [ngValue]="100">100</option>
                </select>
              </label>
              <button class="secondary" type="button" (click)="goToPage(currentPage() - 1)" [disabled]="busy() || currentPage() <= 1">Previous</button>
              <span class="pagination-page">Page {{ currentPage() }} of {{ lastPage() }}</span>
              <button class="secondary" type="button" (click)="goToPage(currentPage() + 1)" [disabled]="busy() || currentPage() >= lastPage()">Next</button>
            </div>
          </nav>
        }
      </section>
    </main>
  `,
  styleUrl: './student-operations.component.scss',
})
export class StudentOperationsComponent {
  private readonly api = inject(StudentApiService);
  private readonly assessmentsApi = inject(AssessmentApiService);
  private readonly auth = inject(AuthService);
  private searchTimer: ReturnType<typeof setTimeout> | null = null;

  readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly canRegister = computed(() => this.hasRole('record_officer'));
  readonly canManageAcademics = computed(() => this.hasRole('record_officer') || this.hasRole('director'));
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly registrationError = signal<string | null>(null);
  readonly registrationNotice = signal<string | null>(null);
  readonly editError = signal<string | null>(null);
  readonly editNotice = signal<string | null>(null);
  readonly enrollmentError = signal<string | null>(null);
  readonly enrollmentNotice = signal<string | null>(null);
  readonly rosterError = signal<string | null>(null);
  readonly rosterNotice = signal<string | null>(null);
  readonly students = signal<StudentView[]>([]);
  readonly studentCount = signal(0);
  readonly currentPage = signal(1);
  readonly lastPage = signal(1);
  readonly perPage = signal(25);
  readonly rangeFrom = signal<number | null>(null);
  readonly rangeTo = signal<number | null>(null);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly enrollmentStudent = signal<StudentView | null>(null);
  readonly editingStudent = signal<StudentView | null>(null);
  private lastEnrollmentTrigger: HTMLElement | null = null;
  private lastEditTrigger: HTMLElement | null = null;
  private lastStudentDeleteTrigger: HTMLElement | null = null;
  readonly studentPendingDelete = signal<StudentView | null>(null);

  selectedSchoolId: number | null = null;
  assignmentKey = '';
  studentDeleteChoice = '';
  filters = {
    academic_year_id: null as number | null,
    section_id: null as number | null,
    status: '' as '' | 'active' | 'inactive' | 'graduated' | 'transferred',
    search: '',
  };
  registration = {
    registration_number: '', first_name: '', middle_name: '', last_name: '', date_of_birth: '',
    gender: '' as '' | 'female' | 'male' | 'other',
    school_class_id: null as number | null, section_id: null as number | null, enrolled_on: new Date().toISOString().slice(0, 10),
    student_account_email: '',
  };
  enrollmentDraft = {
    academic_year_id: null as number | null,
    school_class_id: null as number | null,
    section_id: null as number | null,
    enrolled_on: new Date().toISOString().slice(0, 10),
  };
  studentEditDraft = {
    first_name: '',
    middle_name: '',
    last_name: '',
    date_of_birth: '',
    gender: '' as '' | 'female' | 'male' | 'other',
    status: 'active' as 'active' | 'inactive' | 'graduated' | 'transferred',
  };

  constructor() {
    if (this.isTeacher()) {
      this.assessmentsApi.options().subscribe({
        next: (response) => {
          this.assignments.set(response.data.assignments);
          if (response.data.assignments[0]) {
            this.assignmentKey = this.key(response.data.assignments[0]);
            this.loadAssignedRoster();
          }
        },
        error: (error: unknown) => this.fail(error),
      });
    } else {
      this.selectedSchoolId = (this.isRecordOfficer() || this.schools().length === 1)
        ? (this.schools()[0]?.id ?? null)
        : null;
      this.loadSchoolOptions();
    }
  }

  isRecordOfficer(): boolean {
    return this.hasRole('record_officer');
  }

  assignedSchoolName(): string {
    return this.schools()[0]?.name ?? 'Not assigned';
  }

  selectedClass(): AcademicOptions['classes'][number] | undefined {
    return this.options()?.classes.find((schoolClass) => schoolClass.id === this.registration.school_class_id);
  }

  registrationClasses(setup: AcademicOptions): AcademicOptions['classes'] {
    const currentYear = setup.academic_years.find((year) => year.is_current && year.status === 'active');
    return setup.classes.filter((schoolClass) => schoolClass.academic_year_id === currentYear?.id);
  }

  registrationClassChanged(classId: number | null): void {
    this.registration.school_class_id = classId;
    this.registration.section_id = this.options()?.classes.find((schoolClass) => schoolClass.id === classId)?.sections[0]?.id ?? null;
  }

  scrollToRegistration(elementId: string): void {
    const target = document.getElementById(elementId);
    if (!target) return;

    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    target.querySelector<HTMLElement>('input:not([disabled]), select:not([disabled])')?.focus();
  }

  selectedSection(): AcademicOptions['classes'][number]['sections'][number] | undefined {
    return this.selectedClass()?.sections.find((section) => section.id === this.registration.section_id);
  }

  enrollmentClasses(): AcademicOptions['classes'] {
    return this.options()?.classes.filter((schoolClass) => schoolClass.academic_year_id === this.enrollmentDraft.academic_year_id) ?? [];
  }

  enrollmentClass(): AcademicOptions['classes'][number] | undefined {
    return this.enrollmentClasses().find((schoolClass) => schoolClass.id === this.enrollmentDraft.school_class_id);
  }

  openEnrollment(student: StudentView, trigger?: EventTarget | null): void {
    this.lastEnrollmentTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.enrollmentStudent.set(student);
    this.enrollmentDraft = {
      academic_year_id: null,
      school_class_id: null,
      section_id: null,
      enrolled_on: new Date().toISOString().slice(0, 10),
    };
    this.enrollmentError.set(null);
    this.enrollmentNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('#student-enroll-modal select[name="enrollment_year"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  enrollmentYearChanged(): void {
    this.enrollmentDraft.school_class_id = null;
    this.enrollmentDraft.section_id = null;
  }

  enrollmentClassChanged(): void {
    this.enrollmentDraft.section_id = this.enrollmentClass()?.sections[0]?.id ?? null;
  }

  cancelEnrollment(): void {
    const wasOpen = this.enrollmentStudent() !== null;
    this.enrollmentStudent.set(null);
    this.enrollmentError.set(null);
    this.enrollmentNotice.set(null);
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastEnrollmentTrigger;
      this.lastEnrollmentTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) trigger.focus({ preventScroll: true });
      }, 0);
    }
  }

  editStudent(student: StudentView, trigger?: EventTarget | null): void {
    this.lastEditTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.editingStudent.set(student);
    this.editError.set(null);
    this.editNotice.set(null);
    this.studentEditDraft = {
      first_name: student.first_name,
      middle_name: student.middle_name ?? '',
      last_name: student.last_name,
      date_of_birth: student.date_of_birth ?? '',
      gender: student.gender === 'female' || student.gender === 'male' || student.gender === 'other' ? student.gender : '',
      status: student.status === 'inactive' || student.status === 'graduated' || student.status === 'transferred' ? student.status : 'active',
    };
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('#student-edit-panel input[name="edit_student_first_name"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelStudentEdit(): void {
    const wasOpen = this.editingStudent() !== null;
    this.editingStudent.set(null);
    this.editError.set(null);
    this.editNotice.set(null);
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastEditTrigger;
      this.lastEditTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) trigger.focus({ preventScroll: true });
      }, 0);
    }
  }

  saveStudentEdit(): void {
    const student = this.editingStudent();
    if (!student) return;

    this.busy.set(true);
    this.editError.set(null);
    this.editNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.update(student.id, {
      first_name: this.studentEditDraft.first_name.trim(),
      middle_name: this.studentEditDraft.middle_name.trim() || null,
      last_name: this.studentEditDraft.last_name.trim(),
      date_of_birth: this.studentEditDraft.date_of_birth || null,
      gender: this.studentEditDraft.gender || null,
      status: this.studentEditDraft.status,
    }).subscribe({
      next: () => {
        this.busy.set(false);
        this.cancelStudentEdit();
        this.rosterNotice.set('Student details updated.');
        this.notice.set('Student details updated.');
        this.loadStudents();
      },
      error: (error: unknown) => {
        const msg = this.requestErrorMessage(error);
        this.busy.set(false);
        this.editError.set(msg);
        this.error.set(msg);
      },
    });
  }

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.busy()) return;
    if (this.studentPendingDelete()) {
      this.cancelStudentDelete();
    } else if (this.editingStudent()) {
      this.cancelStudentEdit();
    } else if (this.enrollmentStudent()) {
      this.cancelEnrollment();
    }
  }

  deleteStudent(student: StudentView, trigger?: EventTarget | null): void {
    this.lastStudentDeleteTrigger = trigger instanceof HTMLElement
      ? trigger
      : (typeof document !== 'undefined' && document.activeElement instanceof HTMLElement ? document.activeElement : null);
    this.studentPendingDelete.set(student);
    this.studentDeleteChoice = '';
    this.rosterError.set(null);
    this.rosterNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    if (typeof document !== 'undefined') {
      setTimeout(() => {
        document.querySelector<HTMLElement>('select[name="student_delete_confirmation"]')?.focus({ preventScroll: true });
      }, 0);
    }
  }

  cancelStudentDelete(): void {
    const wasOpen = this.studentPendingDelete() !== null;
    this.studentPendingDelete.set(null);
    this.studentDeleteChoice = '';
    if (wasOpen && typeof document !== 'undefined') {
      const trigger = this.lastStudentDeleteTrigger;
      this.lastStudentDeleteTrigger = null;
      setTimeout(() => {
        if (trigger?.isConnected) {
          trigger.focus({ preventScroll: true });
        }
      }, 0);
    }
  }

  confirmStudentDelete(): void {
    const student = this.studentPendingDelete();
    if (!student || this.studentDeleteChoice !== 'delete') return;

    this.busy.set(true);
    this.rosterError.set(null);
    this.rosterNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteStudent(student.id).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.cancelStudentDelete();
        this.editingStudent.set(null);
        this.rosterNotice.set(response.message);
        this.notice.set(response.message);
        this.loadStudents();
      },
      error: (error: unknown) => {
        const msg = this.requestErrorMessage(error);
        this.busy.set(false);
        this.rosterError.set(msg);
        this.error.set(msg);
      },
    });
  }

  enrollStudent(): void {
    const student = this.enrollmentStudent();
    if (!student || !this.enrollmentDraft.academic_year_id || !this.enrollmentDraft.school_class_id || !this.enrollmentDraft.section_id) return;
    this.busy.set(true);
    this.enrollmentError.set(null);
    this.enrollmentNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.enroll(student.id, this.enrollmentDraft).subscribe({
      next: () => {
        this.busy.set(false);
        this.cancelEnrollment();
        this.rosterNotice.set('Student enrolled for the selected academic year.');
        this.notice.set('Student enrolled for the selected academic year.');
        this.loadStudents();
      },
      error: (error: unknown) => {
        const msg = this.requestErrorMessage(error);
        this.busy.set(false);
        this.enrollmentError.set(msg);
        this.error.set(msg);
      },
    });
  }

  loadSchoolOptions(): void {
    this.filters.academic_year_id = null;
    this.filters.section_id = null;
    if (!this.selectedSchoolId) {
      this.options.set(null);
      this.optionsLoading.set(false);
      this.optionsError.set(null);
      this.loadStudents(1);
      return;
    }
    this.optionsLoading.set(true);
    this.optionsError.set(null);
    this.busy.set(true);
    this.api.academicOptions(this.selectedSchoolId).subscribe({
      next: ({ data }) => {
        this.options.set(data);
        this.optionsLoading.set(false);
        this.busy.set(false);
        this.loadStudents(1);
      },
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.requestErrorMessage(error));
        this.fail(error);
      },
    });
  }

  filterClasses(setup: AcademicOptions): AcademicOptions['classes'] {
    if (this.filters.academic_year_id === null) return setup.classes;
    return setup.classes.filter((schoolClass) => schoolClass.academic_year_id === this.filters.academic_year_id);
  }

  academicYearName(setup: AcademicOptions, academicYearId: number): string {
    return setup.academic_years.find((year) => year.id === academicYearId)?.name ?? 'Year';
  }

  academicYearChanged(): void {
    const setup = this.options();
    if (setup && this.filters.section_id !== null) {
      const validSection = this.filterClasses(setup).some((schoolClass) =>
        schoolClass.sections.some((section) => section.id === this.filters.section_id));
      if (!validSection) this.filters.section_id = null;
    }
    this.loadStudents(1);
  }

  hasActiveFilters(): boolean {
    return this.filters.academic_year_id !== null
      || this.filters.section_id !== null
      || this.filters.status !== ''
      || this.filters.search.trim() !== '';
  }

  resetFilters(): void {
    this.filters.academic_year_id = null;
    this.filters.section_id = null;
    this.filters.status = '';
    this.filters.search = '';
    this.loadStudents(1);
  }

  goToPage(page: number): void {
    if (page < 1 || page > this.lastPage() || page === this.currentPage()) return;
    this.loadStudents(page);
  }

  perPageChanged(nextPerPage: number): void {
    this.perPage.set(Number(nextPerPage) || 25);
    this.loadStudents(1);
  }

  loadStudents(page = this.currentPage()): void {
    this.error.set(null);
    this.busy.set(true);
    this.currentPage.set(page);
    const assignment = this.selectedAssignment();
    const search = this.filters.search.trim() || undefined;
    const status = this.filters.status || undefined;
    this.api.list(this.isTeacher() ? {
      school_id: assignment?.school_id,
      academic_year_id: assignment?.academic_year_id,
      section_id: assignment?.section_id,
      status,
      search,
      page,
      per_page: this.perPage(),
    } : this.isRecordOfficer() ? {
      academic_year_id: this.filters.academic_year_id ?? undefined,
      section_id: this.filters.section_id ?? undefined,
      status,
      search,
      page,
      per_page: this.perPage(),
    } : {
      school_id: this.selectedSchoolId ?? undefined,
      academic_year_id: this.filters.academic_year_id ?? undefined,
      section_id: this.filters.section_id ?? undefined,
      status,
      search,
      page,
      per_page: this.perPage(),
    }).subscribe({
      next: (response) => {
        const lastPage = Math.max(1, response.meta.last_page ?? 1);
        if (page > lastPage && response.meta.total > 0) {
          this.loadStudents(lastPage);
          return;
        }
        const activePage = response.meta.current_page ?? page;
        const pageSize = response.meta.per_page ?? this.perPage();
        this.students.set(response.data);
        this.studentCount.set(response.meta.total);
        this.currentPage.set(activePage);
        this.lastPage.set(lastPage);
        this.rangeFrom.set(response.meta.from ?? (response.data.length > 0 ? ((activePage - 1) * pageSize) + 1 : null));
        this.rangeTo.set(response.meta.to ?? (response.data.length > 0 ? ((activePage - 1) * pageSize) + response.data.length : null));
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadAssignedRoster(): void { this.loadStudents(1); }

  downloadRoster(): void {
    if (!this.selectedSchoolId || !this.filters.academic_year_id || !this.canManageAcademics() || !this.isSelectedYearCurrent()) return;
    this.busy.set(true);
    this.error.set(null);
    this.api.exportRoster(this.selectedSchoolId, this.filters.academic_year_id, this.filters.section_id).subscribe({
      next: (blob) => {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'ems-school-student-roster.csv';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        this.busy.set(false);
        this.rosterNotice.set('Active student roster CSV downloaded.');
        this.notice.set('Active student roster CSV downloaded.');
      },
      error: (error: unknown) => {
        const msg = this.requestErrorMessage(error);
        this.busy.set(false);
        this.rosterError.set(msg);
        this.error.set(msg);
      },
    });
  }

  isSelectedYearCurrent(): boolean {
    const year = this.options()?.academic_years.find((item) => item.id === this.filters.academic_year_id);
    return year?.is_current === true && year.status === 'active';
  }

  searchChanged(): void {
    if (this.searchTimer) clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.loadStudents(1), 250);
  }

  register(): void {
    const schoolClass = this.selectedClass();
    const sectionId = this.registration.section_id;
    if (!schoolClass || sectionId === null || (this.isRecordOfficer() && !this.selectedSchoolId)) {
      const msg = 'Choose a grade level and section before registering the student.';
      this.registrationError.set(msg);
      this.error.set(msg);
      return;
    }
    this.busy.set(true);
    this.registrationError.set(null);
    this.registrationNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.registerStudent({
      registration_number: this.registration.registration_number,
      first_name: this.registration.first_name,
      middle_name: this.registration.middle_name || null,
      last_name: this.registration.last_name,
      date_of_birth: this.registration.date_of_birth || null,
      gender: this.registration.gender || null,
      academic_year_id: schoolClass.academic_year_id,
      school_class_id: schoolClass.id,
      section_id: sectionId,
      enrolled_on: this.registration.enrolled_on,
      student_account_email: this.registration.student_account_email || null,
    }).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.registrationNotice.set(response.message);
        this.notice.set(response.message);
        this.registration.registration_number = '';
        this.registration.first_name = '';
        this.registration.middle_name = '';
        this.registration.last_name = '';
        this.registration.student_account_email = '';
        this.loadStudents();
      },
      error: (error: unknown) => {
        const msg = this.requestErrorMessage(error);
        this.busy.set(false);
        this.registrationError.set(msg);
        this.error.set(msg);
      },
    });
  }

  key(item: AssessmentAssignment): string { return `${item.section_id}:${item.subject_id}`; }

  private selectedAssignment(): AssessmentAssignment | undefined {
    return this.assignments().find((item) => this.key(item) === this.assignmentKey);
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private run<T>(request: import('rxjs').Observable<T>, message: string, after: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.notice.set(message);
        after();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  private fail(error: unknown): void {
    const message = this.requestErrorMessage(error);
    this.busy.set(false);
    this.rosterError.set(message);
    this.error.set(message);
  }


  private scrollToEditor(elementId: string): void {
    window.setTimeout(() => {
      const editor = document.getElementById(elementId);
      editor?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
      editor?.focus();
    }, 0);
  }

  private requestErrorMessage(error: unknown): string {
    let message = 'The request could not be completed.';
    if (error instanceof HttpErrorResponse && isRecord(error.error)) {
      const validationErrors = error.error['errors'];
      if (isRecord(validationErrors)) {
        const messages = Object.values(validationErrors).flatMap((value) => (
          Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : []
        ));
        if (messages.length > 0) {
          message = messages.join(' ');
        }
      }
      const responseMessage = error.error['message'];
      if (message === 'The request could not be completed.' && typeof responseMessage === 'string') {
        message = responseMessage;
      }
    }
    return message;
  }
}
