import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface AssignmentSubmissionView {
  id: number;
  student_enrollment_id: number;
  student: { id: number; registration_number: string; name: string };
  answer: string;
  status: string;
  submitted_at: string;
  score: string | null;
  feedback: string | null;
  graded_at: string | null;
}

export interface AssignmentView {
  id: number;
  school_id: number;
  academic_year_id: number;
  academic_year: string;
  term_id: number | null;
  term: string | null;
  section_id: number;
  section: string;
  grade: string | null;
  school_class: string;
  subject: string;
  class_subject_id: number;
  teacher_assignment_id: number;
  teacher: string;
  title: string;
  instructions: string;
  due_at: string;
  maximum_score: string | null;
  status: 'draft' | 'published';
  submissions?: AssignmentSubmissionView[];
}

export interface AssignmentPayload {
  academic_year_id: number;
  term_id: number | null;
  class_subject_id: number;
  teacher_assignment_id: number;
  title: string;
  instructions: string;
  due_at: string;
  maximum_score: number | null;
}

export interface AssignmentEnvelope<T> { data: T; }
export interface AssignmentPage<T> { data: T[]; meta: { total: number; current_page: number; last_page: number }; }

@Injectable({ providedIn: 'root' })
export class AssignmentApiService {
  private readonly http = inject(HttpClient);
  private readonly endpoint = `${environment.apiUrl}/assignments`;

  index(filters: { school_id?: number; academic_year_id?: number; search?: string; per_page?: number } = {}): Observable<AssignmentPage<AssignmentView>> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) {
      if (value !== undefined && value !== null && value !== '') params = params.set(key, value);
    }
    return this.http.get<AssignmentPage<AssignmentView>>(this.endpoint, { params });
  }

  create(payload: AssignmentPayload): Observable<AssignmentEnvelope<AssignmentView>> {
    return this.http.post<AssignmentEnvelope<AssignmentView>>(this.endpoint, payload);
  }

  update(id: number, payload: AssignmentPayload): Observable<AssignmentEnvelope<AssignmentView>> {
    return this.http.put<AssignmentEnvelope<AssignmentView>>(`${this.endpoint}/${id}`, payload);
  }

  remove(id: number): Observable<{ message: string }> { return this.http.delete<{ message: string }>(`${this.endpoint}/${id}`); }
  publish(id: number): Observable<AssignmentEnvelope<AssignmentView>> { return this.http.post<AssignmentEnvelope<AssignmentView>>(`${this.endpoint}/${id}/publish`, {}); }

  submit(id: number, answer: string): Observable<AssignmentEnvelope<AssignmentSubmissionView>> {
    return this.http.post<AssignmentEnvelope<AssignmentSubmissionView>>(`${this.endpoint}/${id}/submissions`, { answer });
  }

  submissions(id: number): Observable<AssignmentPage<AssignmentSubmissionView>> {
    return this.http.get<AssignmentPage<AssignmentSubmissionView>>(`${this.endpoint}/${id}/submissions`);
  }

  grade(assignmentId: number, submissionId: number, score: number | null, feedback: string | null): Observable<AssignmentEnvelope<AssignmentSubmissionView>> {
    return this.http.post<AssignmentEnvelope<AssignmentSubmissionView>>(`${this.endpoint}/${assignmentId}/submissions/${submissionId}/grade`, { score, feedback });
  }
}
