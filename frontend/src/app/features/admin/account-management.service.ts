import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export type StaffRole = 'system_admin' | 'record_officer' | 'director' | 'education_officer';
export type AccessLevel = 'global' | 'regional' | 'school';

export interface AccountScope {
  school_ids: number[];
  education_access_level: AccessLevel | null;
  region_id: number | null;
  school_id: number | null;
}

export interface ManagedAccount {
  id: number;
  name: string;
  email: string;
  is_active: boolean;
  roles: StaffRole[];
  schools: Array<{ id: number; name: string }>;
  must_change_password: boolean;
  scope: AccountScope;
  profile: { first_name: string | null; last_name: string | null; employee_number: string | null };
}

export interface AccountOptions {
  roles: Array<{ name: StaffRole; label: string }>;
  create_roles: Array<{ name: StaffRole; label: string }>;
  schools: Array<{ id: number; name: string; region_id: number }>;
  regions: Array<{ id: number; name: string }>;
  allow_peer_system_admin_creation?: boolean;
}

export interface AccountDraft {
  name: string;
  email: string;
  role: StaffRole;
  first_name: string;
  last_name: string;
  employee_number: string;
  school_id: number | null;
  access_level: AccessLevel | null;
  region_id: number | null;
}

export type AccountAuditCategory = 'staff' | 'all' | 'school_records';

export interface AccountAuditDetail {
  label: string;
  before: string | null;
  after: string | null;
}

export interface AccountAuditEvent {
  id: number;
  actor_user_id: number | null;
  actor_label: string;
  actor_name?: string;
  subject_user_id: number | null;
  subject_email: string;
  subject_name?: string;
  action: string;
  action_label?: string;
  category?: 'staff' | 'school_records';
  summary?: string;
  details?: AccountAuditDetail[];
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  created_at: string;
  actor?: { id: number; name: string } | null;
  subject?: { id: number; name: string } | null;
}

export function emptyAccountDraft(): AccountDraft {
  return {
    name: '',
    email: '',
    role: 'record_officer',
    first_name: '',
    last_name: '',
    employee_number: '',
    school_id: null,
    access_level: null,
    region_id: null,
  };
}

export function applyAccountRoleChange(draft: AccountDraft): void {
  draft.school_id = null;
  draft.region_id = null;
  draft.access_level = draft.role === 'education_officer' ? 'global' : null;
}

export function applyAccountAccessLevelChange(draft: AccountDraft): void {
  if (draft.access_level !== 'regional') draft.region_id = null;
  if (draft.access_level !== 'school') draft.school_id = null;
}

export function roleNeedsSchool(role: StaffRole): boolean {
  return role === 'record_officer' || role === 'director';
}

export function extractAccountErrorMessage(error: unknown, fallback = 'The account request could not be completed.'): string {
  if (typeof error === 'object' && error !== null && 'error' in error) {
    const body = (error as { error?: { errors?: Record<string, string[]>; message?: string } }).error;
    if (body?.errors) {
      return Object.values(body.errors).flat().join(' ');
    }
    if (body?.message) {
      return body.message;
    }
  }
  return fallback;
}

export interface AccountAuditFilterParams {
  category?: AccountAuditCategory;
  action?: string;
  search?: string;
  date_from?: string;
  date_to?: string;
}

export interface AccountAuditResponse {
  data: AccountAuditEvent[];
  meta?: {
    category: AccountAuditCategory;
    actions: Array<{ value: string; label: string }>;
  };
}

export interface AccountFilterParams {
  school_id?: number | null;
  role?: StaffRole | '';
  search?: string;
}

interface Envelope<T> { data: T; }

@Injectable({ providedIn: 'root' })
export class AccountManagementService {
  private readonly http = inject(HttpClient);
  private readonly url = `${environment.apiUrl}/admin/accounts`;

  options(): Observable<Envelope<AccountOptions>> {
    return this.http.get<Envelope<AccountOptions>>(`${this.url}/options`);
  }

  accounts(filters?: AccountFilterParams): Observable<Envelope<ManagedAccount[]>> {
    let params = new HttpParams();
    if (filters?.school_id !== undefined && filters.school_id !== null) {
      params = params.set('school_id', filters.school_id);
    }
    if (filters?.role) {
      params = params.set('role', filters.role);
    }
    const search = filters?.search?.trim();
    if (search) {
      params = params.set('search', search);
    }
    return this.http.get<Envelope<ManagedAccount[]>>(this.url, { params });
  }

  audit(filters?: AccountAuditFilterParams): Observable<AccountAuditResponse> {
    let params = new HttpParams();
    if (filters?.category) {
      params = params.set('category', filters.category);
    }
    if (filters?.action) {
      params = params.set('action', filters.action);
    }
    const search = filters?.search?.trim();
    if (search) {
      params = params.set('search', search);
    }
    if (filters?.date_from) {
      params = params.set('date_from', filters.date_from);
    }
    if (filters?.date_to) {
      params = params.set('date_to', filters.date_to);
    }
    return this.http.get<AccountAuditResponse>(`${this.url}/audit`, { params });
  }

  create(draft: AccountDraft): Observable<{ data: ManagedAccount; message: string }> {
    return this.http.post<{ data: ManagedAccount; message: string }>(this.url, draft);
  }

  updateAccess(id: number, draft: AccountDraft): Observable<Envelope<ManagedAccount> & { message: string }> {
    return this.http.put<Envelope<ManagedAccount> & { message: string }>(`${this.url}/${id}/access`, draft);
  }

  updateStatus(id: number, isActive: boolean): Observable<Envelope<ManagedAccount> & { message: string }> {
    return this.http.put<Envelope<ManagedAccount> & { message: string }>(`${this.url}/${id}/status`, { is_active: isActive });
  }

  deleteAccount(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.url}/${id}`);
  }
}
