import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Observable, Subject, of, throwError } from 'rxjs';
import { provideRouter } from '@angular/router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AttendanceWorkspaceComponent } from '../attendance/attendance-workspace.component';
import { CommunicationWorkspaceComponent } from '../communication/communication-workspace.component';
import { CommunicationApiService } from '../communication/communication-api.service';
import { AccountManagementComponent } from '../admin/account-management.component';
import { AccountManagementService } from '../admin/account-management.service';
import type { ManagedAccount } from '../admin/account-management.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AcademicOptions, ParentRegistrationStudentOption, StudentApiService, StudentView } from './student-api.service';
import { StudentOperationsComponent } from './student-operations.component';
import { StudentParentRegistrationComponent } from './student-parent-registration.component';

const eligibleStudent: ParentRegistrationStudentOption = {
  id: 3,
  registration_number: 'ST-003',
  first_name: 'Alemu',
  middle_name: null,
  last_name: 'Bekele',
};
const secondEligibleStudent: ParentRegistrationStudentOption = {
  id: 4,
  registration_number: 'ST-004',
  first_name: 'Hana',
  middle_name: null,
  last_name: 'Abebe',
};

const registeredParent = {
  data: {
    id: 5,
    student_ids: [eligibleStudent.id],
    first_name: 'Marta',
    last_name: 'Bekele',
    email: 'marta@example.test',
  },
  message: 'Parent account registered and linked to the selected students.',
};

function recordOfficerAuth() {
  return {
    currentUser: signal({
      id: 1,
      name: 'Record Officer',
      email: 'officer@example.test',
      email_verified: true,
      must_change_password: false,
      roles: ['record_officer'],
      schools: [{ id: 2, name: 'Menelik' }],
    }),
  };
}



describe('Record Officer school-scoped workspaces', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('loads the attendance roster without a client-supplied school and records teacher attendance in the assigned school', async () => {
    const schoolOptions = {
      teachers: [{ id: 6, employee_number: 'T-006', first_name: 'Saba', last_name: 'Alemu' }],
      classes: [],
    } as unknown as AcademicOptions;
    const studentApi = {
      academicOptions: vi.fn(() => of({ data: schoolOptions })),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
    };
    const http = { get: vi.fn((_url: string, _options?: unknown) => of({ data: [] })), post: vi.fn((_url: string, _payload: unknown) => of({ data: {} })) };
    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: {} },
        { provide: HttpClient, useValue: http },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.sectionId = 9;
    component.loadRoster();
    expect(studentApi.list).toHaveBeenCalledWith({ section_id: 9, per_page: 100 });
    expect(fixture.nativeElement.textContent).toContain('Assigned school: Menelik');
    expect(fixture.nativeElement.querySelector('select[name="schoolId"]')).toBeNull();
    expect(fixture.nativeElement.querySelector('select[name="reportSchool"]')).toBeNull();

    component.teacherAttendanceTeacherId = 6;
    component.recordTeacherAttendance();
    expect(http.post).toHaveBeenCalledWith(
      expect.stringMatching(/\/attendance\/teachers$/),
      { teacher_id: 6, attendance_date: component.teacherAttendanceDate, status: 'present' },
    );
    expect(http.post.mock.calls[0]?.[1]).not.toHaveProperty('school_id');
  });

  it('loads teacher-message roster without sending the Record Officer school id', async () => {
    const studentApi = {
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
    };
    const communicationApi = {
      announcements: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
      messages: vi.fn(() => of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } })),
      notifications: vi.fn(() => of([])),
    };
    await TestBed.configureTestingModule({
      imports: [CommunicationWorkspaceComponent],
      providers: [
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: StudentApiService, useValue: studentApi },
        { provide: AssessmentApiService, useValue: {} },
        { provide: CommunicationApiService, useValue: communicationApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(CommunicationWorkspaceComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.assignments.set([{
      teacher_assignment_id: 14,
      class_subject_id: 15,
      section_id: 9,
      section: 'A',
      school_class_id: 8,
      school_class: 'Grade 4',
      grade: '4',
      school_id: 2,
      academic_year_id: 4,
      academic_year: '2025/2026',
      subject_id: 11,
      subject: 'Math',
      subject_code: 'MTH',
      terms: [],
    }]);
    component.selectedAssignmentKey = '9:11';
    component.loadTeacherRoster();

    expect(studentApi.list).toHaveBeenCalledWith({ section_id: 9, per_page: 100 });
  });
});

describe('separate student and parent registration workflows', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('keeps the student registration form free of parent information and submits only student data', async () => {
    const registeredStudent = {
      id: 10,
      user_id: null,
      school_id: 2,
      registration_number: 'ST-010',
      first_name: 'Hana',
      middle_name: null,
      last_name: 'Kebede',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const academicOptions = {
      school: { id: 2, name: 'Menelik' },
      academic_years: [{ id: 4, name: '2025/2026', is_current: true, status: 'active' }],
      grade_levels: [],
      subjects: [],
      class_subjects: [],
      teachers: [],
      classes: [{
        id: 8,
        name: 'Grade 4',
        grade_level_id: 4,
        academic_year_id: 4,
        grade_level: { id: 4, name: 'Grade 4', sequence: 4 },
        academic_year: { id: 4, name: '2025/2026' },
        sections: [{ id: 9, name: 'A', capacity: null }],
      }],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: academicOptions })),
      list: vi.fn(() => of({
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
      })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      registerStudent: vi.fn(() => of({
        data: registeredStudent,
        message: 'Student registered and enrolled.',
      })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();
    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const studentRegistrationText = fixture.nativeElement.querySelector('#student-registration')?.textContent ?? '';
    expect(studentRegistrationText).not.toMatch(/parent|guardian/i);
    expect(fixture.nativeElement.querySelector('#parent-registration')).toBeNull();
    expect(fixture.nativeElement.querySelector('a[routerLink="/parent-registration"]')?.textContent.trim()).toBe('Register parent');
    expect(fixture.nativeElement.querySelector('.page-description')?.textContent).toContain('school accounts');
    expect(fixture.nativeElement.querySelectorAll('.student-quick-actions a')).toHaveLength(1);
    expect(fixture.nativeElement.querySelectorAll('.student-quick-actions button[type=button]')).toHaveLength(2);
    const targetIds = ['student-registration', 'teacher-account-form'];
    const navigationSpies = targetIds.map((targetId) => {
      const target = fixture.nativeElement.querySelector(`#${targetId}`) as HTMLElement;
      const scrollSpy = vi.fn();
      target.scrollIntoView = scrollSpy;
      const firstField = target.querySelector<HTMLElement>('input:not([disabled]), select:not([disabled])');
      expect(firstField).not.toBeNull();
      const focusSpy = vi.spyOn(firstField as HTMLElement, 'focus');
      return { scrollSpy, focusSpy };
    });
    const initialHash = window.location.hash;
    const quickActionButtons = fixture.nativeElement.querySelectorAll('.student-quick-actions button');
    quickActionButtons.forEach((button: HTMLButtonElement) => button.click());
    navigationSpies.forEach(({ scrollSpy, focusSpy }) => {
      expect(scrollSpy).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });
      expect(focusSpy).toHaveBeenCalledOnce();
    });
    expect(window.location.hash).toBe(initialHash);

    const component = fixture.componentInstance;
    component.registration = {
      ...component.registration,
      registration_number: 'ST-010',
      first_name: 'Hana',
      last_name: 'Kebede',
      school_class_id: 8,
      section_id: 9,
    };
    component.register();
    fixture.detectChanges();

    expect(api.registerStudent).toHaveBeenCalledWith({
      registration_number: 'ST-010',
      first_name: 'Hana',
      middle_name: null,
      last_name: 'Kebede',
      date_of_birth: null,
      gender: null,
      academic_year_id: 4,
      school_class_id: 8,
      section_id: 9,
      enrolled_on: component.registration.enrolled_on,
      student_account_email: null,
    });
    expect(api.parentRegistrationStudents).not.toHaveBeenCalled();
  });

  it('creates a teacher without client school scope and refreshes the school teacher list', async () => {
    const teacher = {
      id: 44,
      user_id: 45,
      name: 'Saba Alemu',
      email: 'saba@example.test',
      first_name: 'Saba',
      last_name: 'Alemu',
      employee_number: 'T-044',
      phone: null,
      status: 'active',
      is_active: true,
      must_change_password: true,
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      schoolTeachers: vi.fn()
        .mockReturnValueOnce(of({ data: [] }))
        .mockReturnValueOnce(of({ data: [teacher] })),
      createTeacherAccount: vi.fn(() => of({ data: { ...teacher, school_id: 2 }, message: 'Teacher account created.' })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.teacherDraft = {
      name: teacher.name,
      email: teacher.email,
      first_name: teacher.first_name,
      last_name: teacher.last_name,
      employee_number: teacher.employee_number,
      phone: '',
    };
    component.saveTeacher();
    fixture.detectChanges();

    expect(api.createTeacherAccount).toHaveBeenCalledWith({
      name: 'Saba Alemu',
      email: 'saba@example.test',
      first_name: 'Saba',
      last_name: 'Alemu',
      employee_number: 'T-044',
      phone: '',
    });
    expect(api.schoolTeachers).toHaveBeenCalledTimes(2);
    expect(component.teachers()).toEqual([teacher]);
  });

  it('opens and saves roster edits through the student update endpoint', async () => {
    const student: StudentView = {
      id: 21,
      user_id: 31,
      school_id: 2,
      registration_number: 'ST-021',
      first_name: 'Dawit',
      middle_name: null,
      last_name: 'Gebre',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [student], meta: { current_page: 1, last_page: 1, total: 1 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      update: vi.fn(() => of({ data: student })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.editStudent(student);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('#student-edit-panel')).not.toBeNull();
    component.studentEditDraft.first_name = 'Updated';
    component.saveStudentEdit();

    expect(api.update).toHaveBeenCalledWith(student.id, {
      first_name: 'Updated',
      middle_name: null,
      last_name: 'Gebre',
      date_of_birth: null,
      gender: null,
      status: 'active',
    });
  });

  it('requires an explicit in-page selection before permanently deleting a student login', async () => {
    const student: StudentView = {
      id: 22,
      user_id: 32,
      school_id: 2,
      registration_number: 'ST-022',
      first_name: 'Marta',
      middle_name: null,
      last_name: 'Bekele',
      date_of_birth: null,
      gender: null,
      status: 'active',
      enrollments: [],
    };
    const api = {
      academicOptions: vi.fn(() => of({ data: { school: { id: 2, name: 'Menelik' }, academic_years: [], grade_levels: [], subjects: [], class_subjects: [], teachers: [], classes: [] } })),
      list: vi.fn(() => of({ data: [student], meta: { current_page: 1, last_page: 1, total: 1 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
      deleteStudent: vi.fn(() => of({ message: 'Student account deleted.' })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.deleteStudent(student);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('[name="student_delete_confirmation"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.confirmation-dialog button.danger').disabled).toBe(true);
    component.confirmStudentDelete();
    expect(api.deleteStudent).not.toHaveBeenCalled();

    component.studentDeleteChoice = 'delete';
    component.confirmStudentDelete();
    expect(api.deleteStudent).toHaveBeenCalledWith(student.id);
  });

  it('keeps the student form visible and offers a retry when school options fail to load', async () => {
    const api = {
      academicOptions: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 404, error: { message: 'Academic options were not found.' } }))),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
      parentRegistrationStudents: vi.fn(() => of({ data: [] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentOperationsComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        { provide: AssessmentApiService, useValue: {} },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentOperationsComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('#student-registration')).not.toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Retry loading registration options');
    expect(fixture.nativeElement.textContent).toContain('Register parent');
    expect(fixture.nativeElement.querySelector('#parent-registration')).toBeNull();
    expect(fixture.nativeElement.querySelector('a[routerLink="/parent-registration"]')).not.toBeNull();
  });

  it('keeps the parent form visible and submission disabled when no eligible students are returned', async () => {
    const students = new Subject<{ data: ParentRegistrationStudentOption[] }>();
    const api = {
      parentRegistrationStudents: vi.fn((): Observable<{ data: ParentRegistrationStudentOption[] }> => students),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Loading eligible students');
    expect(fixture.nativeElement.querySelector('form')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="first_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="student_search"][role="combobox"]')).not.toBeNull();

    students.next({ data: [] });
    students.complete();
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('form')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="first_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="last_name"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('input[name="email"]')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('[role="status"]')?.textContent).toContain('No unlinked students currently available');
    expect(fixture.nativeElement.querySelector('button[type="submit"]').disabled).toBe(true);
  });

  it('submits a selected existing student with parent details and never exposes a password', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent, secondEligibleStudent] })),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    expect(fixture.nativeElement.querySelector('input[name="student_search"][role="combobox"]')).not.toBeNull();
    component.studentSearch = 'ST-004';
    expect(component.filteredEligibleStudents().map((student) => student.id)).toEqual([secondEligibleStudent.id]);
    component.toggleStudentSelection(secondEligibleStudent.id);
    component.studentSearch = '';
    component.toggleStudentSelection(eligibleStudent.id);
    expect(component.studentIds).toEqual([secondEligibleStudent.id, eligibleStudent.id]);
    component.parent = {
      first_name: ' Marta ',
      last_name: ' Bekele ',
      email: ' marta@example.test ',
      phone: ' 0911000000 ',
      relationship: ' Mother ',
    };
    component.registerParent();
    fixture.detectChanges();

    expect(api.registerParentAccount).toHaveBeenCalledWith({
      student_ids: [secondEligibleStudent.id, eligibleStudent.id],
      first_name: 'Marta',
      last_name: 'Bekele',
      email: 'marta@example.test',
      phone: '0911000000',
      relationship: 'Mother',
    });
    expect(fixture.nativeElement.textContent).toContain(registeredParent.message);
    expect(fixture.nativeElement.textContent).toContain('password is not shown');
    expect(fixture.nativeElement.textContent).not.toMatch(/password.{0,20}[A-Za-z0-9]{12,}/i);
  });

  it('rejects unlisted students and clearly reports duplicate parent email', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => of({ data: [eligibleStudent] })),
      registerParentAccount: vi.fn(() => throwError(() => new HttpErrorResponse({
        status: 422,
        error: { errors: { email: ['The email has already been taken.'] } },
      }))),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.studentIds = [999];
    component.registerParent();
    expect(component.registrationError()).toContain('eligible registered student');
    expect(api.registerParentAccount).not.toHaveBeenCalled();

    component.studentIds = [eligibleStudent.id];
    component.parent.email = 'existing@example.test';
    component.registerParent();
    fixture.detectChanges();

    expect(component.duplicateParent()).toBe(true);
    expect(fixture.nativeElement.textContent).toContain('An account with this email already exists');
  });

  it('shows a retryable error when the registered-student list cannot be loaded', async () => {
    const api = {
      parentRegistrationStudents: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 0 }))),
      registerParentAccount: vi.fn(() => of(registeredParent)),
      schoolParents: vi.fn(() => of({ data: [] })),
    };
    await TestBed.configureTestingModule({
      imports: [StudentParentRegistrationComponent],
      providers: [
        { provide: StudentApiService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentParentRegistrationComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Could not connect to EMS');
    expect(fixture.nativeElement.textContent).toContain('Try again');
  });

  it('requires in-page System Admin confirmation before permanent account deletion', async () => {
    const account: ManagedAccount = {
      id: 7,
      name: 'Staff Account',
      email: 'staff@example.test',
      is_active: true,
      roles: ['record_officer'],
      schools: [],
      must_change_password: false,
      scope: { school_ids: [], education_access_level: null, region_id: null, school_id: null },
      profile: { first_name: null, last_name: null, employee_number: null },
    };
    const api = {
      options: vi.fn(() => of({ data: { roles: [], create_roles: [], schools: [], regions: [] } })),
      accounts: vi.fn(() => of({ data: [account] })),
      audit: vi.fn(() => of({ data: [] })),
      deleteAccount: vi.fn(() => of({ message: 'Account deleted.' })),
    };
    await TestBed.configureTestingModule({
      imports: [AccountManagementComponent],
      providers: [
        { provide: AccountManagementService, useValue: api },
        { provide: AuthService, useValue: recordOfficerAuth() },
        provideRouter([]),
      ],
    }).compileComponents();
    const fixture = TestBed.createComponent(AccountManagementComponent);
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Deactivate');
    fixture.componentInstance.deleteAccount(account);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();
    expect(fixture.nativeElement.textContent).toContain('credentials, and database records linked to this user');
    expect(fixture.nativeElement.textContent).toContain('Deactivate');
    fixture.componentInstance.confirmDelete();
    expect(api.deleteAccount).not.toHaveBeenCalled();

    fixture.componentInstance.deleteChoice = 'delete';
    fixture.componentInstance.confirmDelete();
    expect(api.deleteAccount).toHaveBeenCalledWith(account.id);
  });
});
