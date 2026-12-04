import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';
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
  student_id: number;
  body: string;
  read_at: string | null;
  created_at: string;
  sender: { id: number; name: string };
  recipient: { id: number; name: string };
  student: { registration_number: string; first_name: string; last_name: string };
}

export interface CommunicationRecipient { id: number; name: string; role: string; }
export interface EmsNotification { id: string; data: Record<string, unknown>; read_at: string | null; created_at: string; }
export interface CommunicationEnvelope<T> { data: T; }
export interface CommunicationPage<T> { data: T[]; meta: { total: number; current_page: number; last_page: number }; }
interface RawCommunicationPage<T> { data: T[]; meta?: { total: number; current_page: number; last_page: number }; total?: number; current_page?: number; last_page?: number; }
export interface CommunicationNotificationPage<T> { data: T[]; }

@Injectable({ providedIn: 'root' })
export class CommunicationApiService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/communication`;

  announcements(): Observable<CommunicationPage<EmsAnnouncement>> {
    return this.http.get<RawCommunicationPage<EmsAnnouncement>>(`${this.api}/announcements`)
      .pipe(map((response) => this.normalizePage(response)));
  }

  publishAnnouncement(payload: { school_id: number; title: string; body: string; audience_roles: string[] }): Observable<CommunicationEnvelope<EmsAnnouncement>> {
    return this.http.post<CommunicationEnvelope<EmsAnnouncement>>(`${this.api}/announcements`, payload);
  }

  recipients(studentId: number): Observable<CommunicationEnvelope<CommunicationRecipient[]>> {
    return this.http.get<CommunicationEnvelope<CommunicationRecipient[]>>(`${this.api}/recipients`, { params: { student_id: studentId } });
  }

  messages(): Observable<CommunicationPage<EmsMessage>> {
    return this.http.get<RawCommunicationPage<EmsMessage>>(`${this.api}/messages`)
      .pipe(map((response) => this.normalizePage(response)));
  }

  sendMessage(studentId: number, recipientId: number, body: string): Observable<CommunicationEnvelope<EmsMessage>> {
    return this.http.post<CommunicationEnvelope<EmsMessage>>(`${this.api}/messages`, { student_id: studentId, recipient_id: recipientId, body });
  }

  markRead(id: number): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/messages/${id}/read`, {});
  }

  notifications(): Observable<EmsNotification[]> {
    return this.http.get<CommunicationEnvelope<CommunicationNotificationPage<EmsNotification>>>(`${environment.apiUrl}/notifications`)
      .pipe(map((response) => response.data.data));
  }

  markNotificationRead(id: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${environment.apiUrl}/notifications/${id}/read`, {});
  }

  private normalizePage<T>(response: RawCommunicationPage<T>): CommunicationPage<T> {
    return {
      data: response.data,
      meta: response.meta ?? {
        total: response.total ?? response.data.length,
        current_page: response.current_page ?? 1,
        last_page: response.last_page ?? 1,
      },
    };
  }
}
