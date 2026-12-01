import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { AcademicOptions, StudentApiService, StudentView, TeacherAccountDraft } from './student-api.service';

@Component({
  selector: 'app-student-operations',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">EMS school operations</p><h1>Students and classes</h1></div><button class="secondary" type="button" (click)="loadStudents()">Refresh</button></header>
      @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
      @if (notice()) { <div class="notice success" role="status">{{ notice() }}</div> }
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
            <label>Section<select name="section" [(ngModel)]="filters.section_id" (ngModelChange)="loadStudents()"><option [ngValue]="null">All sections</option>@for (schoolClass of setup.classes; track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.grade_level.name }} · {{ schoolClass.name }} / {{ section.name }}</option> } }</select></label> }
          <label>Search<input name="search" type="search" [(ngModel)]="filters.search" (ngModelChange)="searchChanged()" placeholder="Name or registration number"></label>
        </section>
      }

      @if (canRegister()) {
        <section class="panel"><p class="eyebrow">School staff</p><h2>Create teacher account</h2>
          <form class="form-grid" (ngSubmit)="createTeacher()">
            <label>Full name<input name="teacher_name" [(ngModel)]="teacherDraft.name" maxlength="255" required></label>
            <label>Email<input name="teacher_email" type="email" [(ngModel)]="teacherDraft.email" maxlength="255" required></label>
            <label>First name<input name="teacher_first_name" [(ngModel)]="teacherDraft.first_name" maxlength="120" required></label>
            <label>Last name<input name="teacher_last_name" [(ngModel)]="teacherDraft.last_name" maxlength="120" required></label>
            <label>Employee number<input name="teacher_employee_number" [(ngModel)]="teacherDraft.employee_number" maxlength="80" required></label>
            <div class="wide"><button type="submit" [disabled]="busy() || !selectedSchoolId">Create teacher account</button></div>
          </form>
          <p class="help">Your assigned school is set automatically. The teacher's initial password is emailed directly to them and is not shown to you.</p>
        </section>
        @if (options(); as setup) {
        <section class="panel"><p class="eyebrow">Record officer</p><h2>Register student and enroll for year</h2>
          <form class="form-grid" (ngSubmit)="register()">
            <label>Registration number<input name="registration_number" [(ngModel)]="registration.registration_number" maxlength="80" required></label>
            <label>First name<input name="first_name" [(ngModel)]="registration.first_name" maxlength="120" required></label>
            <label>Middle name<input name="middle_name" [(ngModel)]="registration.middle_name" maxlength="120"></label>
            <label>Last name<input name="last_name" [(ngModel)]="registration.last_name" maxlength="120" required></label>
            <label>Date of birth<input name="date_of_birth" type="date" [(ngModel)]="registration.date_of_birth"></label>
            <label>Gender<select name="gender" [(ngModel)]="registration.gender"><option value="">Not specified</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
            <label>Class<select name="class_id" [(ngModel)]="registration.school_class_id" (ngModelChange)="registrationClassChanged()" required><option [ngValue]="null">Select class</option>@for (item of setup.classes; track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }} · {{ item.name }} — {{ item.academic_year.name }}</option> }</select></label>
            <label>Section<select name="section_id" [(ngModel)]="registration.section_id" required><option [ngValue]="null">Select section</option>@for (section of selectedClass()?.sections ?? []; track section.id) { <option [ngValue]="section.id">{{ section.name }} ({{ section.capacity ?? 'no capacity set' }})</option> }</select></label>
            <label>Enrolled on<input name="enrolled_on" type="date" [(ngModel)]="registration.enrolled_on" required></label>
            <label>Linked parent ID (optional)<input name="parent_id" type="number" min="1" [(ngModel)]="registration.parent_id"></label>
            <label>Parent relationship<input name="relationship" [(ngModel)]="registration.relationship" maxlength="50" placeholder="Mother, father, guardian"></label>
            <label>Student account email (optional)<input name="student_account_email" type="email" [(ngModel)]="registration.student_account_email" maxlength="255"></label>
            <label>New parent email (optional)<input name="parent_email" type="email" [(ngModel)]="registration.parent_email" maxlength="255"></label>
            @if (registration.parent_email) {
              <label>Parent first name<input name="parent_first_name" [(ngModel)]="registration.parent_first_name" maxlength="120" required></label>
              <label>Parent last name<input name="parent_last_name" [(ngModel)]="registration.parent_last_name" maxlength="120" required></label>
              <label>Parent phone<input name="parent_phone" [(ngModel)]="registration.parent_phone" maxlength="40"></label>
            }
            <div class="wide"><button type="submit" [disabled]="busy() || !selectedSchoolId">Register and enroll</button></div>
          </form>
          <p class="help">You can link an existing parent or create a parent account here. Any new account holder receives their initial password by email and must change it at first sign-in.</p>
        </section>
        }
      }

      @if (canRegister()) {
        @if (enrollmentStudent(); as student) {
          @if (options(); as setup) {
            <section class="panel">
              <p class="eyebrow">Record officer</p>
              <h2>Enroll {{ student.first_name }} {{ student.last_name }} for another academic year</h2>
              <form class="form-grid" (ngSubmit)="enrollStudent()">
                <label>Academic year<select name="enrollment_year" [(ngModel)]="enrollmentDraft.academic_year_id" (ngModelChange)="enrollmentYearChanged()" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
                <label>Class<select name="enrollment_class" [(ngModel)]="enrollmentDraft.school_class_id" (ngModelChange)="enrollmentClassChanged()" required><option [ngValue]="null">Choose class</option>@for (item of enrollmentClasses(); track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }} · {{ item.name }}</option> }</select></label>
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
        <div class="table-wrap"><table><thead><tr><th>Registration</th><th>Student</th><th>Current class</th><th>Section</th><th>Status</th>@if (canRegister()) { <th>Actions</th> }</tr></thead><tbody>@for (student of students(); track student.id) { <tr><td>{{ student.registration_number }}</td><td>{{ student.first_name }} {{ student.middle_name || '' }} {{ student.last_name }}</td><td>{{ student.enrollments[0]?.school_class || 'Not enrolled' }}</td><td>{{ student.enrollments[0]?.section || '—' }}</td><td>{{ student.status }}</td>@if (canRegister()) { <td><button class="secondary" type="button" (click)="openEnrollment(student)">Enroll for another year</button></td> }</tr> }</tbody></table></div>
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
  readonly enrollmentStudent = signal<StudentView | null>(null);

  selectedSchoolId: number | null = null;
  assignmentKey = '';
  filters = { academic_year_id: null as number | null, section_id: null as number | null, search: '' };
  registration = {
    registration_number: '', first_name: '', middle_name: '', last_name: '', date_of_birth: '', gender: '',
    school_class_id: null as number | null, section_id: null as number | null, enrolled_on: new Date().toISOString().slice(0, 10),
    parent_id: null as number | null, relationship: '', student_account_email: '', parent_email: '',
    parent_first_name: '', parent_last_name: '', parent_phone: '',
  };
  classDraft = { grade_level_id: null as number | null, academic_year_id: null as number | null, name: '' };
  sectionDraft = { school_class_id: null as number | null, name: '', capacity: null as number | null };
  subjectDraft = { section_id: null as number | null, subject_id: null as number | null, teacher_id: null as number | null };
  teacherDraft: TeacherAccountDraft = { name: '', email: '', first_name: '', last_name: '', employee_number: '' };
  enrollmentDraft = {
    academic_year_id: null as number | null,
    school_class_id: null as number | null,
    section_id: null as number | null,
    enrolled_on: new Date().toISOString().slice(0, 10),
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

  registrationClassChanged(): void {
    this.registration.section_id = this.selectedClass()?.sections[0]?.id ?? null;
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
    this.busy.set(true);
    this.api.academicOptions(this.selectedSchoolId).subscribe({
      next: (response) => {
        this.options.set(response.data);
        this.filters.academic_year_id = response.data.academic_years.find((year) => year.is_current)?.id ?? null;
        this.classDraft.academic_year_id = this.filters.academic_year_id;
        this.loadStudents();
      },
      error: (error: unknown) => this.fail(error),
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
    if (!schoolClass || !this.registration.section_id || (this.isRecordOfficer() && !this.selectedSchoolId)) return;
    const parentLinks = this.registration.parent_id ? [{
      parent_id: this.registration.parent_id,
      relationship: this.registration.relationship || null,
      is_primary_contact: true,
    }] : [];
    const parentAccounts = this.registration.parent_email ? [{
      email: this.registration.parent_email,
      first_name: this.registration.parent_first_name,
      last_name: this.registration.parent_last_name,
      phone: this.registration.parent_phone || null,
      relationship: this.registration.relationship || null,
      is_primary_contact: true,
    }] : [];
    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.register({
      registration_number: this.registration.registration_number,
      first_name: this.registration.first_name,
      middle_name: this.registration.middle_name || null,
      last_name: this.registration.last_name,
      date_of_birth: this.registration.date_of_birth || null,
      gender: this.registration.gender || null,
      academic_year_id: schoolClass.academic_year_id,
      school_class_id: schoolClass.id,
      section_id: this.registration.section_id,
      enrolled_on: this.registration.enrolled_on,
      parent_links: parentLinks,
      student_account_email: this.registration.student_account_email || null,
      parent_accounts: parentAccounts,
    }).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.notice.set(response.message);
        this.registration.registration_number = '';
        this.registration.first_name = '';
        this.registration.middle_name = '';
        this.registration.last_name = '';
        this.registration.parent_id = null;
        this.registration.student_account_email = '';
        this.registration.parent_email = '';
        this.registration.parent_first_name = '';
        this.registration.parent_last_name = '';
        this.registration.parent_phone = '';
        this.loadStudents();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  createTeacher(): void {
    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.api.createTeacherAccount(this.teacherDraft).subscribe({
      next: (response) => {
        this.busy.set(false);
        this.notice.set(response.message);
        this.teacherDraft = { name: '', email: '', first_name: '', last_name: '', employee_number: '' };
        this.loadSchoolOptions();
      },
      error: (error: unknown) => this.fail(error),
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
    const response = error as HttpErrorResponse;
    const errors = response.error?.errors as Record<string, string[]> | undefined;
    this.error.set(errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'The request could not be completed.');
  }
}
