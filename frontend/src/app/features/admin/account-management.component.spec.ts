import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AccountManagementComponent } from './account-management.component';
import { AccountManagementService, ManagedAccount } from './account-management.service';

describe('AccountManagementComponent (Staff accounts table layout)', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('renders all 7 columns with fixed-layout colgroup, wrapping data-labels, status/first-sign-in badges, and all action buttons', async () => {
    const accounts: ManagedAccount[] = [
      {
        id: 1,
        name: 'System Administrator',
        email: 'admin.super.long.address@ems.education.gov.et',
        is_active: true,
        roles: ['system_admin'],
        schools: [],
        must_change_password: false,
        scope: { school_ids: [], education_access_level: null, region_id: null, school_id: null },
        profile: { first_name: null, last_name: null, employee_number: null },
      },
      {
        id: 28,
        name: 'Regional Education Officer',
        email: 'dawit.very.long.email.address-4173-16@aau.edu.et',
        is_active: true,
        roles: ['education_officer'],
        schools: [],
        must_change_password: true,
        scope: { school_ids: [], education_access_level: 'global', region_id: null, school_id: null },
        profile: { first_name: 'Dawit', last_name: 'Officer', employee_number: 'EO-1' },
      },
      {
        id: 101,
        name: 'Record Officer Menelik',
        email: 'record.officer.menelik.school@ems-demo.test',
        is_active: false,
        roles: ['record_officer'],
        schools: [{ id: 5, name: 'Menelik' }],
        must_change_password: true,
        scope: { school_ids: [5], education_access_level: null, region_id: null, school_id: 5 },
        profile: { first_name: null, last_name: null, employee_number: null },
      },
    ];

    const api = {
      options: vi.fn(() => of({
        data: {
          roles: [
            { name: 'system_admin', label: 'System Admin' },
            { name: 'education_officer', label: 'Education Officer' },
            { name: 'record_officer', label: 'Record Officer' },
          ],
          create_roles: [
            { name: 'education_officer', label: 'Education Officer' },
            { name: 'record_officer', label: 'Record Officer' },
          ],
          schools: [{ id: 5, name: 'Menelik' }],
          regions: [],
        },
      })),
      accounts: vi.fn(() => of({ data: accounts })),
      audit: vi.fn(() => of({ data: [] })),
      updateStatus: vi.fn(() => of({ message: 'Status updated.' })),
    };

    await TestBed.configureTestingModule({
      imports: [AccountManagementComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 1,
              name: 'System Administrator',
              email: 'admin.super.long.address@ems.education.gov.et',
              email_verified: true,
              must_change_password: false,
              roles: ['system_admin'],
              schools: [],
            }),
          },
        },
        { provide: AccountManagementService, useValue: api },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AccountManagementComponent);
    fixture.detectChanges();

    const panel = fixture.nativeElement.querySelector('.staff-accounts-panel') as HTMLElement | null;
    const wrap = fixture.nativeElement.querySelector('.staff-accounts-table-wrap') as HTMLElement | null;
    const table = fixture.nativeElement.querySelector('table.staff-accounts-table') as HTMLTableElement | null;
    expect(panel).not.toBeNull();
    expect(wrap).not.toBeNull();
    expect(table).not.toBeNull();

    const cols = Array.from(table?.querySelectorAll('colgroup col') ?? []).map((col) => col.className);
    expect(cols).toEqual(['col-name', 'col-email', 'col-role', 'col-scope', 'col-status', 'col-signin', 'col-actions']);

    const headers = Array.from(table?.querySelectorAll('thead th') ?? []).map((th) => th.textContent?.trim());
    expect(headers).toEqual(['Name', 'Email', 'Role', 'Scope', 'Status', 'First sign-in', 'Action']);

    const rows = Array.from(table?.querySelectorAll('tbody tr') ?? []) as HTMLTableRowElement[];
    expect(rows.length).toBe(3);

    // Every cell carries a responsive data-label matching its column
    const firstRowLabels = Array.from(rows[0].querySelectorAll('td')).map((td) => td.getAttribute('data-label'));
    expect(firstRowLabels).toEqual(['Name', 'Email', 'Role', 'Scope', 'Status', 'First sign-in', 'Action']);

    // Current user row shows "You"; managed rows show all 3 actions intact
    expect(rows[0].querySelectorAll('td')[6].textContent?.trim()).toBe('You');
    const officerButtons = Array.from(rows[1].querySelectorAll('.table-actions button')).map((btn) => btn.textContent?.trim());
    expect(officerButtons).toEqual(['Change access', 'Deactivate', 'Delete']);
    const inactiveButtons = Array.from(rows[2].querySelectorAll('.table-actions button')).map((btn) => btn.textContent?.trim());
    expect(inactiveButtons).toEqual(['Change access', 'Activate', 'Delete']);

    // Status and First sign-in badges preserve full text
    expect(rows[1].textContent).toContain('Active');
    expect(rows[1].textContent).toContain('Password setup required');
    expect(rows[2].textContent).toContain('Inactive');
  });

  it('filters by school, role, and name together, renders empty/reset and error states, and excludes restricted roles', async () => {
    const accounts: ManagedAccount[] = [
      {
        id: 101,
        name: 'Dawit Record Officer',
        email: 'dawit.officer@ems-demo.test',
        is_active: true,
        roles: ['record_officer'],
        schools: [{ id: 5, name: 'Menelik' }],
        must_change_password: false,
        scope: { school_ids: [5], education_access_level: null, region_id: null, school_id: 5 },
        profile: { first_name: null, last_name: null, employee_number: null },
      },
    ];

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
          schools: [{ id: 5, name: 'Menelik', region_id: 1 }, { id: 6, name: 'Entoto', region_id: 1 }],
          regions: [],
        },
      })),
      accounts: vi.fn((filters?: { school_id?: number; role?: string; search?: string }) => {
        if (filters?.search === 'NonExistent') {
          return of({ data: [] });
        }
        return of({ data: accounts });
      }),
      audit: vi.fn(() => of({ data: [] })),
    };

    await TestBed.configureTestingModule({
      imports: [AccountManagementComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 1,
              name: 'System Admin',
              email: 'admin@ems-demo.test',
              email_verified: true,
              must_change_password: false,
              roles: ['system_admin'],
              schools: [],
            }),
          },
        },
        { provide: AccountManagementService, useValue: api },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AccountManagementComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    const filterPanel = fixture.nativeElement.querySelector('#accounts-filter-panel') as HTMLElement | null;
    expect(filterPanel).not.toBeNull();
    // Create form is moved off Accounts & Access, replaced by a visible Create Account link
    const createLink = fixture.nativeElement.querySelector('#open-create-account-link') as HTMLAnchorElement | null;
    expect(createLink).not.toBeNull();
    expect(createLink?.textContent?.trim()).toBe('Create Account');
    expect(createLink?.getAttribute('href')).toBe('/admin/accounts/create');
    expect(fixture.nativeElement.querySelector('input[name="newName"]')).toBeNull();
    expect(fixture.nativeElement.textContent).not.toContain('Create staff account');
    // Audit log section is removed from Accounts & Access and kept on its dedicated page
    expect(api.audit).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('.audit-event')).toBeNull();
    expect(fixture.nativeElement.textContent).not.toContain('Recent account activity');
    const roleOptionTexts = Array.from(filterPanel?.querySelectorAll('#accounts-role-filter option') ?? []).map((o) =>
      (o as HTMLOptionElement).value,
    );
    expect(roleOptionTexts).not.toContain('teacher');
    expect(roleOptionTexts).not.toContain('student');
    expect(roleOptionTexts).not.toContain('parent');

    // Combined filters query the backend together
    vi.useFakeTimers();
    component.onSchoolFilterChange(5);
    component.onRoleFilterChange('record_officer');
    component.onSearchFilterChange('Dawit');
    vi.advanceTimersByTime(250);
    fixture.detectChanges();
    vi.useRealTimers();

    expect(api.accounts).toHaveBeenLastCalledWith({ school_id: 5, role: 'record_officer', search: 'Dawit' });
    expect(fixture.nativeElement.textContent).toContain('Menelik');

    // Empty state + Reset filters action
    vi.useFakeTimers();
    component.onSearchFilterChange('NonExistent');
    vi.advanceTimersByTime(250);
    fixture.detectChanges();
    vi.useRealTimers();

    expect(fixture.nativeElement.textContent).toContain('No staff accounts match your current school, role, or name filters.');
    component.clearFilters();
    fixture.detectChanges();
    expect(component.hasActiveFilters()).toBe(false);
    expect(api.accounts).toHaveBeenLastCalledWith(undefined);

    // Error state displays inline notice cleanly
    api.accounts.mockReturnValueOnce(throwError(() => new Error('Network error')));
    component.loadAccounts();
    fixture.detectChanges();
    expect(component.accountsError()).toContain('could not be completed');
  });

  it('opens staff account access edit in a modal, keeps it open on save error, and closes on cancel or success', async () => {
    const targetAccount: ManagedAccount = {
      id: 101,
      name: 'Dawit Record Officer',
      email: 'dawit.officer@ems-demo.test',
      is_active: true,
      roles: ['record_officer'],
      schools: [{ id: 5, name: 'Menelik' }],
      must_change_password: false,
      scope: { school_ids: [5], education_access_level: null, region_id: null, school_id: 5 },
      profile: { first_name: null, last_name: null, employee_number: null },
    };

    const api = {
      options: vi.fn(() => of({
        data: {
          roles: [
            { name: 'system_admin', label: 'System Admin' },
            { name: 'director', label: 'Director' },
            { name: 'record_officer', label: 'Record Officer' },
          ],
          create_roles: [
            { name: 'director', label: 'Director' },
            { name: 'record_officer', label: 'Record Officer' },
          ],
          schools: [{ id: 5, name: 'Menelik' }],
          regions: [],
        },
      })),
      accounts: vi.fn(() => of({ data: [targetAccount] })),
      updateAccess: vi.fn()
        .mockReturnValueOnce(throwError(() => ({ error: { message: 'School scope is required.' } })))
        .mockReturnValueOnce(of({ data: targetAccount })),
    };

    await TestBed.configureTestingModule({
      imports: [AccountManagementComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 1,
              name: 'System Admin',
              email: 'admin@ems-demo.test',
              email_verified: true,
              must_change_password: false,
              roles: ['system_admin'],
              schools: [],
            }),
          },
        },
        { provide: AccountManagementService, useValue: api },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AccountManagementComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(fixture.nativeElement.querySelector('#account-edit-modal')).toBeNull();
    component.edit(targetAccount);
    fixture.detectChanges();

    const modal = fixture.nativeElement.querySelector('#account-edit-modal') as HTMLElement | null;
    expect(modal).not.toBeNull();
    expect(modal?.getAttribute('role')).toBe('dialog');
    expect(modal?.getAttribute('aria-modal')).toBe('true');

    component.saveAccess();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#account-edit-modal')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('#account-edit-modal')?.textContent).toContain('School scope is required.');

    component.saveAccess();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('#account-edit-modal')).toBeNull();
    expect(component.notice()).toContain('Account access updated and recorded.');
  });
});
