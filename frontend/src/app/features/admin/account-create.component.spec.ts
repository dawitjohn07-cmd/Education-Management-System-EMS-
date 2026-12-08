import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { CreateAccountComponent } from './account-create.component';
import { AccountManagementService } from './account-management.service';

describe('CreateAccountComponent', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('renders authorized create_roles without Teacher/Student/Parent, creates staff accounts, and resets cleanly', async () => {
    const api = {
      options: vi.fn(() => of({
        data: {
          roles: [
            { name: 'system_admin', label: 'System Admin' },
            { name: 'director', label: 'Director' },
            { name: 'record_officer', label: 'Record Officer' },
            { name: 'education_officer', label: 'Education Officer' },
          ],
          create_roles: [
            { name: 'director', label: 'Director' },
            { name: 'record_officer', label: 'Record Officer' },
            { name: 'education_officer', label: 'Education Officer' },
          ],
          schools: [{ id: 5, name: 'Menelik', region_id: 1 }],
          regions: [{ id: 1, name: 'Addis Ababa' }],
        },
      })),
      create: vi.fn(() => of({
        data: {
          id: 200,
          name: 'Selam Director',
          email: 'selam.director@ems-demo.test',
          is_active: true,
          roles: ['director'],
          schools: [{ id: 5, name: 'Menelik' }],
          must_change_password: true,
          scope: { school_ids: [5], education_access_level: null, region_id: null, school_id: 5 },
          profile: { first_name: null, last_name: null, employee_number: null },
        },
        message: 'Account created. The initial password was sent by email and must be changed on first sign-in.',
      })),
    };

    await TestBed.configureTestingModule({
      imports: [CreateAccountComponent],
      providers: [
        { provide: AccountManagementService, useValue: api },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(CreateAccountComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    const formEl = fixture.nativeElement.querySelector('#create-staff-account-form') as HTMLFormElement | null;
    expect(formEl).not.toBeNull();
    expect(fixture.nativeElement.querySelector('h1')?.textContent?.trim()).toBe('Create Account');

    const roleValues = Array.from(formEl?.querySelectorAll('select[name="newRole"] option') ?? []).map((opt) =>
      (opt as HTMLOptionElement).value,
    );
    expect(roleValues).toEqual(['director', 'record_officer', 'education_officer']);
    expect(roleValues).not.toContain('teacher');
    expect(roleValues).not.toContain('student');
    expect(roleValues).not.toContain('parent');

    component.draft.name = 'Selam Director';
    component.draft.email = 'selam.director@ems-demo.test';
    component.draft.role = 'director';
    component.roleChanged(component.draft);
    component.draft.school_id = 5;
    component.createAccount();
    fixture.detectChanges();

    expect(api.create).toHaveBeenCalledWith(expect.objectContaining({
      name: 'Selam Director',
      email: 'selam.director@ems-demo.test',
      role: 'director',
      school_id: 5,
    }));
    expect(component.notice()).toContain('initial password was sent by email');
    expect(component.draft.name).toBe('');
    expect(fixture.nativeElement.textContent).toContain('View Accounts & Access');

    // Validation errors from the API surface cleanly
    api.create.mockReturnValueOnce(throwError(() => ({
      error: { errors: { email: ['The email has already been taken.'] } },
    })));
    component.draft.name = 'Dup User';
    component.draft.email = 'selam.director@ems-demo.test';
    component.createAccount();
    fixture.detectChanges();
    expect(component.error()).toContain('The email has already been taken.');
  });
});
