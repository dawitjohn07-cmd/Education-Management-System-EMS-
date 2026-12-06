import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { AcademicOptions } from '../students/student-api.service';

export interface TimetableView {
  id: number;
  school_id: number;
  academic_year_id: number;
  academic_year: string;
  term_id: number | null;
  term: string | null;
  section_id: number;
  section: string;
  school_class: string;
  grade: string;
  class_subject_id: number;
  teacher_assignment_id: number;
  subject: string;
  teacher: { id: number; name: string };
  weekday: number;
  period_number: number;
  starts_at: string;
  ends_at: string;
  status: 'draft' | 'pending' | 'approved' | 'rejected';
  review_note: string | null;
}

export interface TimetablePayload {
  school_id?: number;
  academic_year_id: number;
  term_id: number | null;
  section_id: number;
  class_subject_id: number;
  teacher_assignment_id: number;
  weekday: number;
  period_number: number;
  starts_at: string;
  ends_at: string;
}

export interface TimetableApiEnvelope<T> { data: T; }
export interface TimetablePage<T> { data: T[]; meta: { total: number; current_page: number; last_page: number }; }

@Injectable({ providedIn: 'root' })
export class TimetableApiService {
  private readonly http = inject(HttpClient);
  private readonly endpoint = `${environment.apiUrl}/timetables`;

  options(schoolId?: number | null): Observable<TimetableApiEnvelope<AcademicOptions>> {
    let params = new HttpParams();
    if (schoolId !== undefined && schoolId !== null) params = params.set('school_id', schoolId);

    return this.http.get<TimetableApiEnvelope<AcademicOptions>>(`${this.endpoint}/options`, { params });
  }

  index(filters: { school_id?: number; academic_year_id?: number; weekday?: number; student_id?: number; per_page?: number }): Observable<TimetablePage<TimetableView>> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) {
      if (value !== undefined && value !== null) params = params.set(key, value);
    }

    return this.http.get<TimetablePage<TimetableView>>(this.endpoint, { params });
  }

  create(payload: TimetablePayload): Observable<TimetableApiEnvelope<TimetableView>> {
    return this.http.post<TimetableApiEnvelope<TimetableView>>(this.endpoint, payload);
  }

  update(id: number, payload: TimetablePayload): Observable<TimetableApiEnvelope<TimetableView>> {
    return this.http.put<TimetableApiEnvelope<TimetableView>>(`${this.endpoint}/${id}`, payload);
  }

  submit(id: number): Observable<TimetableApiEnvelope<TimetableView>> {
    return this.http.post<TimetableApiEnvelope<TimetableView>>(`${this.endpoint}/${id}/submit`, {});
  }

  review(id: number, decision: 'approved' | 'rejected', review_note: string | null): Observable<TimetableApiEnvelope<TimetableView>> {
    return this.http.post<TimetableApiEnvelope<TimetableView>>(`${this.endpoint}/${id}/review`, { decision, review_note });
  }
}
