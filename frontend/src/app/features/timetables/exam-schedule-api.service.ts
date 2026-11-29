import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface ExamScheduleView {
  id: number;
  school_id: number;
  academic_year_id: number;
  academic_year: string;
  term_id: number | null;
  term: string | null;
  school_class_id: number;
  school_class: string;
  grade: string;
  section_id: number;
  section: string;
  subject_id: number;
  subject: string;
  teacher_id: number;
  teacher: { id: number; name: string } | null;
  title: string;
  exam_date: string;
  starts_at: string;
  ends_at: string;
  room: string | null;
  status: 'draft' | 'pending' | 'approved' | 'rejected';
  review_note: string | null;
}

export interface ExamSchedulePayload {
  school_id: number;
  academic_year_id: number;
  term_id: number | null;
  school_class_id: number;
  section_id: number;
  subject_id: number;
  teacher_id: number;
  title: string;
  exam_date: string;
  starts_at: string;
  ends_at: string;
  room: string | null;
}

export interface ExamScheduleEnvelope<T> { data: T; }
export interface ExamSchedulePage<T> { data: T[]; meta: { total: number; current_page: number; last_page: number }; }

@Injectable({ providedIn: 'root' })
export class ExamScheduleApiService {
  private readonly http = inject(HttpClient);
  private readonly endpoint = `${environment.apiUrl}/exam-schedules`;

  index(filters: { school_id?: number; academic_year_id?: number; section_id?: number }): Observable<ExamSchedulePage<ExamScheduleView>> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) if (value !== undefined) params = params.set(key, value);
    return this.http.get<ExamSchedulePage<ExamScheduleView>>(this.endpoint, { params });
  }

  create(payload: ExamSchedulePayload): Observable<ExamScheduleEnvelope<ExamScheduleView>> { return this.http.post<ExamScheduleEnvelope<ExamScheduleView>>(this.endpoint, payload); }
  update(id: number, payload: ExamSchedulePayload): Observable<ExamScheduleEnvelope<ExamScheduleView>> { return this.http.put<ExamScheduleEnvelope<ExamScheduleView>>(`${this.endpoint}/${id}`, payload); }
  submit(id: number): Observable<ExamScheduleEnvelope<ExamScheduleView>> { return this.http.post<ExamScheduleEnvelope<ExamScheduleView>>(`${this.endpoint}/${id}/submit`, {}); }
  review(id: number, decision: 'approved' | 'rejected', review_note: string | null): Observable<ExamScheduleEnvelope<ExamScheduleView>> { return this.http.post<ExamScheduleEnvelope<ExamScheduleView>>(`${this.endpoint}/${id}/review`, { decision, review_note }); }
}
