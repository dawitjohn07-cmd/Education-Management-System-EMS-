import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export type StaffRole = 'system_admin' | 'teacher' | 'record_officer' | 'director' | 'education_officer';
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

export interface AccountAuditEvent {
  id: number;
  actor_user_id: number | null;
  actor_label: string;
  subject_user_id: number | null;
  subject_email: string;
  action: string;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  created_at: string;
  actor?: { id: number; name: string } | null;
  subject?: { id: number; name: string } | null;
}

interface Envelope<T> { data: T; }

@Injectable({ providedIn: 'root' })
export class AccountManagementService {
  private readonly http = inject(HttpClient);
  private readonly url = `${environment.apiUrl}/admin/accounts`;

  options(): Observable<Envelope<AccountOptions>> {
    return this.http.get<Envelope<AccountOptions>>(`${this.url}/options`);
  }

  accounts(): Observable<Envelope<ManagedAccount[]>> {
    return this.http.get<Envelope<ManagedAccount[]>>(this.url);
  }

  audit(): Observable<Envelope<AccountAuditEvent[]>> {
    return this.http.get<Envelope<AccountAuditEvent[]>>(`${this.url}/audit`);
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
