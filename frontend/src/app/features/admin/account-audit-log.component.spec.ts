import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../../app';
import { AuthService } from '../../core/auth/auth.service';
import { AccountAuditLogComponent } from './account-audit-log.component';
import { AccountAuditEvent, AccountManagementService } from './account-management.service';

describe('AccountAuditLogComponent & System Admin navigation', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('shows Accounts & Access, Create Account, and Audit Log menu items only for System Admin', async () => {
    const userSignal = signal({
      id: 1,
      name: 'System Admin',
      email: 'admin@ems-demo.test',
      email_verified: true,
      must_change_password: false,
      roles: ['system_admin'],
      schools: [],
    });

    await TestBed.configureTestingModule({
      imports: [App],
      providers: [
        { provide: AuthService, useValue: { currentUser: userSignal, logout: vi.fn(() => of(void 0)) } },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    const links = Array.from(fixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>).map((a) => ({
      text: a.textContent?.trim() ?? '',
      href: a.getAttribute('href'),
    }));
    expect(links.some((l) => l.text.includes('Accounts & Access') && l.href === '/admin/accounts')).toBe(true);
    expect(links.some((l) => l.text.includes('Create Account') && l.href === '/admin/accounts/create')).toBe(true);
    expect(links.some((l) => l.text.includes('Audit Log') && l.href === '/admin/audit-log')).toBe(true);

    userSignal.set({
      id: 2,
      name: 'Teacher One',
      email: 'teacher@ems-demo.test',
      email_verified: true,
      must_change_password: false,
      roles: ['teacher'],
      schools: [],
    });
    fixture.detectChanges();
    const teacherLinks = Array.from(fixture.nativeElement.querySelectorAll('.drawer-link') as NodeListOf<HTMLAnchorElement>).map((a) =>
      a.textContent?.trim() ?? '',
    );
    expect(teacherLinks.some((t) => t.includes('Audit Log'))).toBe(false);
    expect(teacherLinks.some((t) => t.includes('Create Account'))).toBe(false);
    expect(teacherLinks.some((t) => t.includes('Accounts & Access'))).toBe(false);
  });

  it('renders readable audit details without raw JSON by default, supports filters/reset/error states, and has no edit/delete actions', async () => {
    const staffEvent: AccountAuditEvent = {
      id: 501,
      actor_user_id: 1,
      actor_label: 'admin@ems.local',
      actor_name: 'System Admin',
      subject_user_id: 12,
      subject_email: 'director@ems-demo.test',
      subject_name: 'Selam Director',
      action: 'account.scope_changed',
      action_label: 'Access scope changed',
      category: 'staff',
      summary: 'School access: Menelik → Entoto',
      details: [{ label: 'School access', before: 'Menelik', after: 'Entoto' }],
      old_values: { school_ids: [5] },
      new_values: { school_ids: [6] },
      created_at: '2026-12-08T10:15:00Z',
    };
    const historicalEvent: AccountAuditEvent = {
      id: 502,
      actor_user_id: 8,
      actor_label: 'record@ems-demo.test',
      actor_name: 'Dawit Record Officer',
      subject_user_id: 44,
      subject_email: 'student@ems-demo.test',
      subject_name: 'Abebe Student',
      action: 'account.created',
      action_label: 'Account created',
      category: 'school_records',
      summary: 'Role: Student · School: Menelik',
      details: [
        { label: 'Role', before: null, after: 'Student' },
        { label: 'School', before: null, after: 'Menelik' },
      ],
      old_values: null,
      new_values: { role: 'student', school_id: 5 },
      created_at: '2026-12-07T09:00:00Z',
    };

    const api = {
      audit: vi.fn((filters?: { category?: string; action?: string; search?: string }) => {
        if (filters?.search === 'NonExistent') {
          return of({ data: [], meta: { category: 'staff', actions: [] } });
        }
        if (filters?.category === 'school_records') {
          return of({ data: [historicalEvent], meta: { category: 'school_records', actions: [] } });
        }
        return of({ data: [staffEvent], meta: { category: 'staff', actions: [{ value: 'account.scope_changed', label: 'Access scope changed' }] } });
      }),
    };

    await TestBed.configureTestingModule({
      imports: [AccountAuditLogComponent],
      providers: [
        { provide: AccountManagementService, useValue: api },
        provideRouter([]),
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AccountAuditLogComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    const listEl = fixture.nativeElement.querySelector('#audit-log-list') as HTMLElement;
    expect(listEl.textContent).toContain('Access scope changed');
    expect(listEl.textContent).toContain('Selam Director');
    expect(listEl.textContent).toContain('System Admin (admin@ems.local)');
    expect(listEl.textContent).toContain('School access: Menelik → Entoto');
    // No raw JSON by default
    expect(listEl.textContent).not.toContain('{"school_ids"');
    // Details exist inside an expandable disclosure without edit/delete actions
    const detailsEl = listEl.querySelector('details.audit-details') as HTMLDetailsElement;
    expect(detailsEl).not.toBeNull();
    expect(detailsEl.open).toBe(false);
    const listButtons = Array.from(listEl.querySelectorAll('button') as NodeListOf<HTMLButtonElement>).map((b) =>
      b.textContent?.trim() ?? '',
    );
    expect(listButtons.some((t) => /edit|delete|deactivate|purge/i.test(t))).toBe(false);

    // Filter to Student/Teacher/Parent historical records and search
    vi.useFakeTimers();
    component.onCategoryChange('school_records');
    component.onActionChange('account.created');
    component.onSearchChange('abebe');
    vi.advanceTimersByTime(250);
    fixture.detectChanges();
    vi.useRealTimers();

    expect(api.audit).toHaveBeenLastCalledWith({
      category: 'school_records',
      action: 'account.created',
      search: 'abebe',
    });
    expect(fixture.nativeElement.textContent).toContain('Abebe Student');

    // Empty state + Reset filters button
    vi.useFakeTimers();
    component.onSearchChange('NonExistent');
    vi.advanceTimersByTime(250);
    fixture.detectChanges();
    vi.useRealTimers();
    expect(fixture.nativeElement.textContent).toContain('No audit events match your current filters.');

    component.clearFilters();
    fixture.detectChanges();
    expect(component.category()).toBe('staff');
    expect(component.hasCustomFilters()).toBe(false);

    // Error state displays alert
    api.audit.mockReturnValueOnce(throwError(() => new Error('Forbidden')));
    component.refresh();
    fixture.detectChanges();
    expect(component.error()).toContain('could not be loaded');
  });
});
