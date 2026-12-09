import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable, signal } from '@angular/core';
import { EMPTY, map, Observable, of, tap } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface EmsAnnouncement {
  id: number;
  school_id: number;
  title: string;
  body: string;
  audience_roles: string[];
  published_at: string;
  school: { id: number; name: string };
  author: { id: number; name: string };
}

export interface EmsMessage {
  id: number;
  school_id: number;
  student_id: number | null;
  body: string;
  read_at: string | null;
  created_at: string;
  school?: { id: number; name: string };
  sender: { id: number; name: string };
  recipient: { id: number; name: string };
  student?: { registration_number: string; first_name: string; last_name: string; school_id?: number } | null;
}

export type NotificationSource = 'assignment' | 'assessment' | 'attendance' | 'announcement' | 'message' | 'system';

export interface CommunicationRecipient {
  id: number;
  name: string;
  role: string;
  school_id?: number;
  school_name?: string | null;
}
export interface CommunicationRecipientsResponse extends CommunicationEnvelope<CommunicationRecipient[]> {
  student?: {
    id: number;
    school_id: number;
    school_name?: string | null;
  };
}
export interface EmsNotification {
  id: string;
  type?: string;
  source?: NotificationSource;
  source_label?: string;
  sender_name?: string | null;
  data: Record<string, unknown>;
  read_at: string | null;
  created_at: string;
}
export interface CommunicationEnvelope<T> { data: T; }
export interface CommunicationPage<T> { data: T[]; meta: { total: number; current_page: number; last_page: number }; unread_count?: number; }
interface RawCommunicationPage<T> { data: T[]; meta?: { total: number; current_page: number; last_page: number }; total?: number; current_page?: number; last_page?: number; unread_count?: number; }
export interface CommunicationNotificationPage<T> { data: T[]; current_page?: number; last_page?: number; total?: number; }
interface NotificationIndexResponse {
  data: CommunicationNotificationPage<EmsNotification>;
  unread_count?: number;
}
export interface UnreadCounts {
  unread_messages: number;
  unread_notifications: number;
}

@Injectable({ providedIn: 'root' })
export class CommunicationApiService {
  private readonly http = inject(HttpClient, { optional: true });
  private readonly api = `${environment.apiUrl}/communication`;

  readonly unreadMessagesCount = signal(0);
  readonly unreadNotificationsCount = signal(0);

  resetUnreadCounts(): void {
    this.unreadMessagesCount.set(0);
    this.unreadNotificationsCount.set(0);
  }

  refreshUnreadCounts(): Observable<UnreadCounts> {
    if (!this.http) {
      return EMPTY;
    }
    const request$ = this.http.get<CommunicationEnvelope<UnreadCounts>>(`${this.api}/unread-counts`);
    if (!request$ || typeof request$.subscribe !== 'function') {
      return EMPTY;
    }
    return request$.pipe(
      map((response) => response.data),
      tap((counts) => {
        this.unreadMessagesCount.set(Math.max(0, counts.unread_messages ?? 0));
        this.unreadNotificationsCount.set(Math.max(0, counts.unread_notifications ?? 0));
      }),
    );
  }

  announcements(): Observable<CommunicationPage<EmsAnnouncement>> {
    if (!this.http) return of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } });
    return this.http.get<RawCommunicationPage<EmsAnnouncement>>(`${this.api}/announcements`)
      .pipe(map((response) => this.normalizePage(response)));
  }

  publishAnnouncement(payload: { school_id: number; title: string; body: string; audience_roles: string[] }): Observable<CommunicationEnvelope<EmsAnnouncement>> {
    return this.http!.post<CommunicationEnvelope<EmsAnnouncement>>(`${this.api}/announcements`, payload);
  }

  recipients(studentId?: number | null, schoolId?: number | null): Observable<CommunicationRecipientsResponse> {
    let params = new HttpParams();
    if (studentId !== undefined && studentId !== null) params = params.set('student_id', studentId);
    if (schoolId !== undefined && schoolId !== null) params = params.set('school_id', schoolId);
    return this.http!.get<CommunicationRecipientsResponse>(`${this.api}/recipients`, { params });
  }

  messages(currentUserId?: number | null): Observable<CommunicationPage<EmsMessage>> {
    if (!this.http) return of({ data: [], meta: { total: 0, current_page: 1, last_page: 1 }, unread_count: 0 });
    return this.http.get<RawCommunicationPage<EmsMessage>>(`${this.api}/messages`)
      .pipe(
        map((response) => this.normalizePage(response)),
        tap((page) => {
          if (typeof page.unread_count === 'number') {
            this.unreadMessagesCount.set(Math.max(0, page.unread_count));
          } else if (typeof currentUserId === 'number') {
            this.unreadMessagesCount.set(page.data.filter((item) => item.recipient.id === currentUserId && !item.read_at).length);
          }
        }),
      );
  }

  sendMessage(studentId: number, recipientId: number, body: string): Observable<CommunicationEnvelope<EmsMessage>> {
    return this.http!.post<CommunicationEnvelope<EmsMessage>>(`${this.api}/messages`, { student_id: studentId, recipient_id: recipientId, body });
  }

  sendOversightMessage(schoolId: number, recipientId: number, body: string): Observable<CommunicationEnvelope<EmsMessage>> {
    return this.http!.post<CommunicationEnvelope<EmsMessage>>(`${this.api}/messages`, { school_id: schoolId, recipient_id: recipientId, body });
  }

  markRead(id: number): Observable<{ message: string; unread_messages?: number }> {
    return this.http!.post<{ message: string; unread_messages?: number }>(`${this.api}/messages/${id}/read`, {}).pipe(
      tap((response) => {
        if (typeof response.unread_messages === 'number') {
          this.unreadMessagesCount.set(Math.max(0, response.unread_messages));
        } else {
          this.unreadMessagesCount.update((count) => Math.max(0, count - 1));
        }
      }),
    );
  }

  notifications(filters?: { unread_only?: boolean; source?: string }): Observable<EmsNotification[]> {
    if (!this.http) return of([]);
    let params = new HttpParams();
    if (filters?.unread_only) {
      params = params.set('unread_only', '1');
    }
    if (filters?.source) {
      params = params.set('source', filters.source);
    }
    const request$ = params.keys().length > 0
      ? this.http.get<NotificationIndexResponse>(`${environment.apiUrl}/notifications`, { params })
      : this.http.get<NotificationIndexResponse>(`${environment.apiUrl}/notifications`);

    return request$.pipe(
      tap((response) => {
        const hasFilter = Boolean(filters?.unread_only || filters?.source);
        if (typeof response.unread_count === 'number') {
          this.unreadNotificationsCount.set(Math.max(0, response.unread_count));
        } else if (!hasFilter) {
          this.unreadNotificationsCount.set(response.data.data.filter((item) => !item.read_at).length);
        }
      }),
      map((response) => response.data.data),
    );
  }

  markNotificationRead(id: string): Observable<{ message: string; unread_notifications?: number }> {
    return this.http!.post<{ message: string; unread_notifications?: number }>(`${environment.apiUrl}/notifications/${id}/read`, {}).pipe(
      tap((response) => {
        if (typeof response.unread_notifications === 'number') {
          this.unreadNotificationsCount.set(Math.max(0, response.unread_notifications));
        } else {
          this.unreadNotificationsCount.update((count) => Math.max(0, count - 1));
        }
      }),
    );
  }

  markAllNotificationsRead(): Observable<{ message: string; unread_notifications?: number }> {
    return this.http!.post<{ message: string; unread_notifications?: number }>(`${environment.apiUrl}/notifications/read-all`, {}).pipe(
      tap(() => {
        this.unreadNotificationsCount.set(0);
      }),
    );
  }

  private normalizePage<T>(response: RawCommunicationPage<T>): CommunicationPage<T> {
    return {
      data: response.data,
      meta: response.meta ?? {
        total: response.total ?? response.data.length,
        current_page: response.current_page ?? 1,
        last_page: response.last_page ?? 1,
      },
      unread_count: response.unread_count,
    };
  }
}
