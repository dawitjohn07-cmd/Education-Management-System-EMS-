import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AcademicOptions, ManagedTeacherAccount, StudentApiService, StudentView, TeacherAccountDraft } from './student-api.service';

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

@Component({
  selector: 'app-student-operations',
  standalone: true,
  imports: [FormsModule, RouterLink],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School records and accounts</p><h1>Students, classes &amp; accounts</h1><p class="page-description">Manage student enrollment, class setup, and school accounts for your assigned school.</p></div><button class="secondary" type="button" (click)="loadStudents()">Refresh</button></header>
      @if (canRegister()) {
        <nav class="student-quick-actions" aria-label="Student account actions">
          <button class="secondary" type="button" (click)="scrollToRegistration('student-registration')">Register student</button>
          <button class="secondary" type="button" (click)="scrollToRegistration('teacher-account-form')">Create teacher</button>
          <a class="secondary" routerLink="/parent-registration">Register parent</a>
        </nav>
      }
      @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
      @if (notice()) { <div class="notice success" role="status">{{ notice() }}</div> }
      @if (studentPendingDelete(); as student) {
        <div class="dialog-backdrop">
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
            @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelStudentDelete()" [disabled]="busy()">Cancel</button><button class="danger" type="button" (click)="confirmStudentDelete()" [disabled]="busy() || studentDeleteChoice !== 'delete'">{{ busy() ? 'Deleting…' : 'Delete student account' }}</button></div>
          </section>
        </div>
      }
      @if (teacherPendingDelete(); as teacher) {
        <div class="dialog-backdrop">
          <section class="confirmation-dialog" role="alertdialog" aria-modal="true" aria-labelledby="teacher-delete-title" aria-describedby="teacher-delete-description">
            <p class="eyebrow">Confirm deletion</p>
            <h2 id="teacher-delete-title">Delete {{ teacher.name }}?</h2>
            <p id="teacher-delete-description">The teacher profile, login credentials, and linked teacher records will be permanently deleted. This cannot be undone.</p>
            <label>Choose the action to confirm
              <select name="teacher_delete_confirmation" [(ngModel)]="teacherDeleteChoice" required>
                <option value="">Choose an action</option>
                <option value="delete">Permanently delete the teacher and all linked data</option>
              </select>
            </label>
            @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
            <div class="dialog-actions"><button class="secondary" type="button" (click)="cancelTeacherDelete()" [disabled]="busy()">Cancel</button><button class="danger" type="button" (click)="confirmTeacherDelete()" [disabled]="busy() || teacherDeleteChoice !== 'delete'">{{ busy() ? 'Deleting…' : 'Delete teacher account' }}</button></div>
          </section>
        </div>
      }
      @if (busy()) { <p role="status">Loading…</p> }

      @if (isTeacher()) {
        <section class="panel"><h2>Assigned section</h2>
          @if (assignments().length === 0) { <p class="empty">No active assigned sections were found.</p> }
          @else { <label>Section and subject<select name="assignment" [(ngModel)]="assignmentKey" (ngModelChange)="loadAssignedRoster()">@for (item of assignments(); track item.section_id + ':' + item.subject_id) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label> }
        </section>
      } @else {
        <section class="panel filters">
          @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> }
          @else { <label>School<select name="school" [(ngModel)]="selectedSchoolId" (ngModelChange)="loadSchoolOptions()"><option [ngValue]="null">Choose a school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          @if (options(); as setup) { <label>Academic year<select name="year" [(ngModel)]="filters.academic_year_id" (ngModelChange)="loadStudents()"><option [ngValue]="null">All active years</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
            <label>Section<select name="section" [(ngModel)]="filters.section_id" (ngModelChange)="loadStudents()"><option [ngValue]="null">All sections</option>@for (schoolClass of setup.classes; track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.grade_level.name }} section {{ section.name }}</option> } }</select></label> }
          <label>Search<input name="search" type="search" [(ngModel)]="filters.search" (ngModelChange)="searchChanged()" placeholder="Name or registration number"></label>
        </section>
      }

      @if (canRegister()) {
        <section class="panel" id="teacher-accounts"><p class="eyebrow">School staff</p><h2>Create teacher account</h2>
          <form class="form-grid" id="teacher-account-form" tabindex="-1" #teacherForm="ngForm" (ngSubmit)="saveTeacher()">
            <label>Full name<input name="teacher_name" [(ngModel)]="teacherDraft.name" maxlength="255" required></label>
            <label>Email<input name="teacher_email" type="email" [(ngModel)]="teacherDraft.email" maxlength="255" required></label>
            <label>First name<input name="teacher_first_name" [(ngModel)]="teacherDraft.first_name" maxlength="120" required></label>
            <label>Last name<input name="teacher_last_name" [(ngModel)]="teacherDraft.last_name" maxlength="120" required></label>
            <label>Employee number<input name="teacher_employee_number" [(ngModel)]="teacherDraft.employee_number" maxlength="80" required></label>
            <label>Phone (optional)<input name="teacher_phone" [(ngModel)]="teacherDraft.phone" maxlength="40"></label>
            <div class="wide"><button type="submit" [disabled]="busy() || !selectedSchoolId || teacherForm.invalid">{{ editingTeacherId() === null ? 'Create teacher account' : 'Save teacher changes' }}</button> @if (editingTeacherId() !== null) { <button type="button" class="secondary" (click)="cancelTeacherEdit()" [disabled]="busy()">Cancel</button> }</div>
          </form>
          @if (teacherForm.invalid) { <p class="help">Complete the required name, email, first name, last name, and employee number fields to enable the button.</p> }
          <p class="help">Your assigned school is set automatically. The teacher's initial password is emailed directly to them and is not shown to you.</p>
          <h3>Teacher accounts <small>{{ teachers().length }}</small></h3>
          @if (!teachers().length && !busy()) { <p class="empty">No teacher accounts are registered at this school.</p> }
          <div class="table-wrap"><table><thead><tr><th>Teacher</th><th>Email</th><th>Employee number</th><th>Account status</th><th>Actions</th></tr></thead><tbody>
            @for (teacher of teachers(); track teacher.id) { <tr><td>{{ teacher.first_name }} {{ teacher.last_name }}</td><td>{{ teacher.email }}</td><td>{{ teacher.employee_number }}</td><td>{{ teacher.is_active ? 'Active' : 'Inactive' }}</td><td><button type="button" class="secondary" (click)="editTeacher(teacher)">Edit</button> <button type="button" class="secondary" (click)="deleteTeacher(teacher)" [disabled]="busy()">Delete</button></td></tr> }
          </tbody></table></div>
        </section>
        <section class="panel" id="student-registration"><p class="eyebrow">Record officer</p><h2>Register student and enroll for year</h2>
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
        <section class="panel" id="student-edit-panel" tabindex="-1">
          <div class="panel-heading"><div><p class="eyebrow">Record officer</p><h2>Edit {{ student.first_name }} {{ student.last_name }}</h2></div></div>
          <form class="form-grid" (ngSubmit)="saveStudentEdit()">
            <label>First name<input name="edit_student_first_name" [(ngModel)]="studentEditDraft.first_name" maxlength="120" required></label>
            <label>Middle name<input name="edit_student_middle_name" [(ngModel)]="studentEditDraft.middle_name" maxlength="120"></label>
            <label>Last name<input name="edit_student_last_name" [(ngModel)]="studentEditDraft.last_name" maxlength="120" required></label>
            <label>Date of birth<input name="edit_student_date_of_birth" type="date" [(ngModel)]="studentEditDraft.date_of_birth"></label>
            <label>Gender<select name="edit_student_gender" [(ngModel)]="studentEditDraft.gender"><option value="">Not specified</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
            <label>Status<select name="edit_student_status" [(ngModel)]="studentEditDraft.status" required><option value="active">Active</option><option value="inactive">Inactive</option><option value="graduated">Graduated</option><option value="transferred">Transferred</option></select></label>
            <div class="wide"><button type="submit" [disabled]="busy()">Save student</button> <button type="button" class="secondary" (click)="cancelStudentEdit()" [disabled]="busy()">Cancel</button></div>
          </form>
        </section>
      }

      @if (canRegister()) {
        @if (enrollmentStudent(); as student) {
          @if (options(); as setup) {
            <section class="panel">
              <p class="eyebrow">Record officer</p>
              <h2>Enroll {{ student.first_name }} {{ student.last_name }} for another academic year</h2>
              <form class="form-grid" (ngSubmit)="enrollStudent()">
                <label>Academic year<select name="enrollment_year" [(ngModel)]="enrollmentDraft.academic_year_id" (ngModelChange)="enrollmentYearChanged()" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
                <label>Grade Level<select name="enrollment_class" [(ngModel)]="enrollmentDraft.school_class_id" (ngModelChange)="enrollmentClassChanged()" required><option [ngValue]="null">Choose grade level</option>@for (item of enrollmentClasses(); track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }}</option> }</select></label>
                <label>Section<select name="enrollment_section" [(ngModel)]="enrollmentDraft.section_id" required><option [ngValue]="null">Choose section</option>@for (section of enrollmentClass()?.sections ?? []; track section.id) { <option [ngValue]="section.id">{{ section.name }}</option> }</select></label>
                <label>Enrolled on<input name="enrollment_date" type="date" [(ngModel)]="enrollmentDraft.enrolled_on" required></label>
                <div class="wide"><button type="submit" [disabled]="busy() || !enrollmentDraft.academic_year_id || !enrollmentDraft.school_class_id || !enrollmentDraft.section_id">Enroll student</button><button class="secondary" type="button" (click)="cancelEnrollment()" [disabled]="busy()">Cancel</button></div>
              </form>
              <p class="help">The selected year, class, and section must belong to this student's school. A student can have only one enrollment per academic year.</p>
            </section>
          }
        }
      }

      @if (canManageAcademics()) { @if (options(); as setup) { <section class="panel"><p class="eyebrow">Academic setup</p><h2>Class and section management</h2>
        <form class="form-grid" (ngSubmit)="createClass()"><label>Grade level<select name="grade_level_id" [(ngModel)]="classDraft.grade_level_id" required><option [ngValue]="null">Choose grade</option>@for (grade of setup.grade_levels; track grade.id) { <option [ngValue]="grade.id">{{ grade.name }}</option> }</select></label><label>Academic year<select name="class_year" [(ngModel)]="classDraft.academic_year_id" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label><label>Class name<input name="class_name" [(ngModel)]="classDraft.name" required maxlength="100"></label><div><button type="submit" [disabled]="busy()">Create class</button></div></form>
        <form class="form-grid subform" (ngSubmit)="createSection()"><label>Class<select name="section_class_id" [(ngModel)]="sectionDraft.school_class_id" required><option [ngValue]="null">Choose class</option>@for (item of setup.classes; track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }} · {{ item.name }} ({{ item.academic_year.name }})</option> }</select></label><label>Section name<input name="section_name" [(ngModel)]="sectionDraft.name" required maxlength="80"></label><label>Capacity<input name="capacity" type="number" min="1" max="500" [(ngModel)]="sectionDraft.capacity"></label><div><button type="submit" class="secondary" [disabled]="busy()">Add section</button></div></form>
        <form class="form-grid subform" (ngSubmit)="assignSubject()"><label>Section<select name="subject_section_id" [(ngModel)]="subjectDraft.section_id" required><option [ngValue]="null">Choose section</option>@for (schoolClass of setup.classes; track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.name }} / {{ section.name }}</option> } }</select></label><label>Subject<select name="subject_id" [(ngModel)]="subjectDraft.subject_id" required><option [ngValue]="null">Choose subject</option>@for (subject of setup.subjects; track subject.id) { <option [ngValue]="subject.id">{{ subject.name }} ({{ subject.code }})</option> }</select></label><label>Teacher (optional)<select name="teacher_id" [(ngModel)]="subjectDraft.teacher_id"><option [ngValue]="null">Unassigned</option>@for (teacher of setup.teachers; track teacher.id) { <option [ngValue]="teacher.id">{{ teacher.first_name }} {{ teacher.last_name }} · {{ teacher.employee_number }}</option> }</select></label><div><button type="submit" class="secondary" [disabled]="busy()">Assign subject</button></div></form>
      </section> } }

      <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Authorized roster</p><h2>Students <small>{{ studentCount() }}</small></h2></div><div><button class="secondary" type="button" (click)="loadStudents()">Search</button>@if (canManageAcademics()) { <button type="button" (click)="downloadRoster()" [disabled]="busy() || !selectedSchoolId || !isSelectedYearCurrent()">Download current-year roster CSV</button> }</div></div>
        @if (canManageAcademics() && filters.academic_year_id && !isSelectedYearCurrent()) { <p class="help">Choose the school's active current academic year to export its roster.</p> }
        @if (canManageAcademics() && !filters.academic_year_id) { <p class="help">Select the school's active current academic year to export its roster.</p> }
        @if (students().length === 0 && !busy()) { <p class="empty">No students matched these filters.</p> }
        <div class="table-wrap"><table><thead><tr><th>Registration</th><th>Student</th><th>Class</th><th>Status</th>@if (canRegister()) { <th>Actions</th> }</tr></thead><tbody>@for (student of students(); track student.id) { <tr><td>{{ student.registration_number }}</td><td>{{ student.first_name }} {{ student.middle_name || '' }} {{ student.last_name }}</td><td>{{ student.enrollments[0]?.class || 'Not enrolled' }}</td><td>{{ student.status }}</td>@if (canRegister()) { <td><button class="secondary" type="button" (click)="editStudent(student)">Edit</button> <button class="secondary" type="button" (click)="deleteStudent(student)" [disabled]="busy()">Delete</button> <button class="secondary" type="button" (click)="openEnrollment(student)">Enroll for another year</button></td> }</tr> }</tbody></table></div>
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
  readonly students = signal<StudentView[]>([]);
  readonly studentCount = signal(0);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly enrollmentStudent = signal<StudentView | null>(null);
  readonly editingStudent = signal<StudentView | null>(null);
  readonly teachers = signal<ManagedTeacherAccount[]>([]);
  readonly studentPendingDelete = signal<StudentView | null>(null);
  readonly teacherPendingDelete = signal<ManagedTeacherAccount | null>(null);
  readonly editingTeacherId = signal<number | null>(null);

  selectedSchoolId: number | null = null;
  assignmentKey = '';
  studentDeleteChoice = '';
  teacherDeleteChoice = '';
  filters = { academic_year_id: null as number | null, section_id: null as number | null, search: '' };
  registration = {
    registration_number: '', first_name: '', middle_name: '', last_name: '', date_of_birth: '',
    gender: '' as '' | 'female' | 'male' | 'other',
    school_class_id: null as number | null, section_id: null as number | null, enrolled_on: new Date().toISOString().slice(0, 10),
    student_account_email: '',
  };
  classDraft = { grade_level_id: null as number | null, academic_year_id: null as number | null, name: '' };
  sectionDraft = { school_class_id: null as number | null, name: '', capacity: null as number | null };
  subjectDraft = { section_id: null as number | null, subject_id: null as number | null, teacher_id: null as number | null };
  teacherDraft: TeacherAccountDraft = { name: '', email: '', first_name: '', last_name: '', employee_number: '', phone: '' };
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
      this.selectedSchoolId = this.schools()[0]?.id ?? null;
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

  openEnrollment(student: StudentView): void {
    this.enrollmentStudent.set(student);
    this.enrollmentDraft = {
      academic_year_id: null,
      school_class_id: null,
      section_id: null,
      enrolled_on: new Date().toISOString().slice(0, 10),
    };
    this.error.set(null);
    this.notice.set(null);
  }

  enrollmentYearChanged(): void {
    this.enrollmentDraft.school_class_id = null;
    this.enrollmentDraft.section_id = null;
  }

  enrollmentClassChanged(): void {
    this.enrollmentDraft.section_id = this.enrollmentClass()?.sections[0]?.id ?? null;
  }

  cancelEnrollment(): void {
    this.enrollmentStudent.set(null);
  }

  editStudent(student: StudentView): void {
    this.editingStudent.set(student);
    this.studentEditDraft = {
      first_name: student.first_name,
      middle_name: student.middle_name ?? '',
      last_name: student.last_name,
      date_of_birth: student.date_of_birth ?? '',
      gender: student.gender === 'female' || student.gender === 'male' || student.gender === 'other' ? student.gender : '',
      status: student.status === 'inactive' || student.status === 'graduated' || student.status === 'transferred' ? student.status : 'active',
    };
    this.scrollToEditor('student-edit-panel');
  }

  cancelStudentEdit(): void {
    this.editingStudent.set(null);
  }

  saveStudentEdit(): void {
    const student = this.editingStudent();
    if (!student) return;

    this.busy.set(true);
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
        this.editingStudent.set(null);
        this.notice.set('Student details updated.');
        this.loadStudents();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  deleteStudent(student: StudentView): void {
    this.studentPendingDelete.set(student);
    this.studentDeleteChoice = '';
    this.error.set(null);
    this.notice.set(null);
  }

  cancelStudentDelete(): void {
    this.studentPendingDelete.set(null);
    this.studentDeleteChoice = '';
  }

  confirmStudentDelete(): void {
    const student = this.studentPendingDelete();
    if (!student || this.studentDeleteChoice !== 'delete') return;

    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteStudent(student.id).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.cancelStudentDelete();
        this.editingStudent.set(null);
        this.notice.set(response.message);
        this.loadStudents();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.fail(error);
      },
    });
  }

  enrollStudent(): void {
    const student = this.enrollmentStudent();
    if (!student || !this.enrollmentDraft.academic_year_id || !this.enrollmentDraft.school_class_id || !this.enrollmentDraft.section_id) return;
    this.run(this.api.enroll(student.id, this.enrollmentDraft), 'Student enrolled for the selected academic year.', () => {
      this.enrollmentStudent.set(null);
      this.loadStudents();
    });
  }

  loadSchoolOptions(): void {
    if (!this.selectedSchoolId) return;
    this.optionsLoading.set(true);
    this.optionsError.set(null);
    this.busy.set(true);
    this.api.academicOptions(this.selectedSchoolId).subscribe({
      next: ({ data }) => {
        this.options.set(data);
        this.optionsLoading.set(false);
        this.busy.set(false);
        this.filters.academic_year_id = data.academic_years.find((year) => year.is_current)?.id ?? null;
        this.classDraft.academic_year_id = this.filters.academic_year_id;
        this.loadStudents();
        if (this.isRecordOfficer()) this.loadTeachers();
      },
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.requestErrorMessage(error));
        this.fail(error);
      },
    });
  }

  loadStudents(): void {
    this.error.set(null);
    this.busy.set(true);
    const assignment = this.selectedAssignment();
    this.api.list(this.isTeacher() ? {
      school_id: assignment?.school_id,
      academic_year_id: assignment?.academic_year_id,
      section_id: assignment?.section_id,
      search: this.filters.search || undefined,
    } : this.isRecordOfficer() ? {
      academic_year_id: this.filters.academic_year_id ?? undefined,
      section_id: this.filters.section_id ?? undefined,
      search: this.filters.search || undefined,
    } : {
      school_id: this.selectedSchoolId ?? undefined,
      academic_year_id: this.filters.academic_year_id ?? undefined,
      section_id: this.filters.section_id ?? undefined,
      search: this.filters.search || undefined,
    }).subscribe({
      next: (response) => { this.students.set(response.data); this.studentCount.set(response.meta.total); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadAssignedRoster(): void { this.loadStudents(); }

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
        this.notice.set('Active student roster CSV downloaded.');
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  isSelectedYearCurrent(): boolean {
    const year = this.options()?.academic_years.find((item) => item.id === this.filters.academic_year_id);
    return year?.is_current === true && year.status === 'active';
  }

  searchChanged(): void {
    if (this.searchTimer) clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.loadStudents(), 250);
  }

  register(): void {
    const schoolClass = this.selectedClass();
    const sectionId = this.registration.section_id;
    if (!schoolClass || sectionId === null || (this.isRecordOfficer() && !this.selectedSchoolId)) {
      this.error.set('Choose a grade level and section before registering the student.');
      return;
    }
    this.busy.set(true);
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
        this.notice.set(response.message);
        this.registration.registration_number = '';
        this.registration.first_name = '';
        this.registration.middle_name = '';
        this.registration.last_name = '';
        this.registration.student_account_email = '';
        this.loadStudents();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadTeachers(): void {
    this.api.schoolTeachers().subscribe({
      next: (response) => this.teachers.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
  }

  saveTeacher(): void {
    const editingId = this.editingTeacherId();
    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    const saved = (message: string): void => {
      this.busy.set(false);
      this.notice.set(message);
      this.cancelTeacherEdit();
      this.loadTeachers();
    };
    if (editingId === null) {
      this.api.createTeacherAccount(this.teacherDraft).subscribe({
        next: (response) => saved(response.message),
        error: (error: unknown) => this.fail(error),
      });
    } else {
      this.api.updateTeacherAccount(editingId, this.teacherDraft).subscribe({
        next: (response) => saved(response.message),
        error: (error: unknown) => this.fail(error),
      });
    }
  }

  editTeacher(teacher: ManagedTeacherAccount): void {
    this.editingTeacherId.set(teacher.id);
    this.teacherDraft = {
      name: teacher.name,
      email: teacher.email ?? '',
      first_name: teacher.first_name,
      last_name: teacher.last_name,
      employee_number: teacher.employee_number,
      phone: teacher.phone ?? '',
    };
    this.scrollToEditor('teacher-account-form');
  }

  cancelTeacherEdit(): void {
    this.editingTeacherId.set(null);
    this.teacherDraft = { name: '', email: '', first_name: '', last_name: '', employee_number: '', phone: '' };
  }

  deleteTeacher(teacher: ManagedTeacherAccount): void {
    this.teacherPendingDelete.set(teacher);
    this.teacherDeleteChoice = '';
    this.error.set(null);
    this.notice.set(null);
  }

  cancelTeacherDelete(): void {
    this.teacherPendingDelete.set(null);
    this.teacherDeleteChoice = '';
  }

  confirmTeacherDelete(): void {
    const teacher = this.teacherPendingDelete();
    if (!teacher || this.teacherDeleteChoice !== 'delete') return;

    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.deleteTeacherAccount(teacher.id).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.cancelTeacherDelete();
        this.notice.set(response.message);
        if (this.editingTeacherId() === teacher.id) this.cancelTeacherEdit();
        this.loadTeachers();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.fail(error);
      },
    });
  }

  createClass(): void {
    if (!this.selectedSchoolId) return;
    this.run(this.api.createClass(this.selectedSchoolId, this.classDraft), 'Class created.', () => {
      this.classDraft.name = '';
      this.loadSchoolOptions();
    });
  }

  createSection(): void {
    if (!this.sectionDraft.school_class_id) return;
    this.run(this.api.createSection(this.sectionDraft.school_class_id, this.sectionDraft), 'Section created.', () => {
      this.sectionDraft.name = '';
      this.loadSchoolOptions();
    });
  }

  assignSubject(): void {
    if (!this.subjectDraft.section_id || !this.subjectDraft.subject_id) return;
    this.run(this.api.assignSubject(this.subjectDraft.section_id, this.subjectDraft), 'Subject assignment saved.', () => this.loadSchoolOptions());
  }

  key(item: AssessmentAssignment): string { return `${item.section_id}:${item.subject_id}`; }

  private selectedAssignment(): AssessmentAssignment | undefined {
    return this.assignments().find((item) => this.key(item) === this.assignmentKey);
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private run<T>(request: import('rxjs').Observable<T>, message: string, after: () => void): void {
    this.busy.set(true); this.error.set(null); this.notice.set(null);
    request.subscribe({ next: () => { this.busy.set(false); this.notice.set(message); after(); }, error: (error: unknown) => this.fail(error) });
  }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.requestErrorMessage(error));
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
