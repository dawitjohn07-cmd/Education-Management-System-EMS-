import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Observable, Subject, of, throwError } from 'rxjs';
import { provideRouter } from '@angular/router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AccountManagementComponent } from '../admin/account-management.component';
import { AccountManagementService } from '../admin/account-management.service';
import type { ManagedAccount } from '../admin/account-management.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { ParentRegistrationStudentOption, StudentApiService } from './student-api.service';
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
  });

  it('keeps the student form visible and offers a retry when school options fail to load', async () => {
    const api = {
      academicOptions: vi.fn(() => throwError(() => new HttpErrorResponse({ status: 404, error: { message: 'Academic options were not found.' } }))),
      list: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })),
      schoolTeachers: vi.fn(() => of({ data: [] })),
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
    expect(fixture.nativeElement.textContent).toContain('Register or manage parents');
  });

  it('shows loading and empty states when no eligible registered students are returned', async () => {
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

    students.next({ data: [] });
    students.complete();
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('No active students are registered');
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
    component.studentIds = [eligibleStudent.id, secondEligibleStudent.id];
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
      student_ids: [eligibleStudent.id, secondEligibleStudent.id],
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

  it('requires System Admin confirmation before deleting an account and retains deactivation', async () => {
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
    const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
    fixture.componentInstance.deleteAccount(account);
    expect(confirmSpy).toHaveBeenCalledOnce();
    expect(api.deleteAccount).not.toHaveBeenCalled();

    confirmSpy.mockReturnValue(true);
    fixture.componentInstance.deleteAccount(account);
    expect(api.deleteAccount).toHaveBeenCalledWith(account.id);
  });
});
