import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  ApiEnvelope,
  AssessmentOptions,
  AssessmentRecord,
  AssessmentRosterEntry,
  PaginatedEnvelope,
  StudentResults,
  StudentTranscript,
} from './assessment.models';

@Injectable({ providedIn: 'root' })
export class AssessmentApiService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  options(): Observable<ApiEnvelope<AssessmentOptions>> {
    return this.http.get<ApiEnvelope<AssessmentOptions>>(`${this.api}/assessments/options`);
  }

  assessments(status?: string, perPage?: number): Observable<PaginatedEnvelope<AssessmentRecord>> {
    let params = new HttpParams();
    if (status) params = params.set('result_status', status);
    if (perPage) params = params.set('per_page', perPage);
    return this.http.get<PaginatedEnvelope<AssessmentRecord>>(`${this.api}/assessments`, { params });
  }

  create(payload: Record<string, unknown>): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments`, payload);
  }

  update(id: number, payload: Record<string, unknown>): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.put<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}`, payload);
  }

  delete(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.api}/assessments/${id}`);
  }

  assessment(id: number): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.get<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}`);
  }

  activate(id: number): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/activate`, {});
  }

  close(id: number): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/close`, {});
  }

  roster(id: number): Observable<ApiEnvelope<AssessmentRosterEntry[]>> {
    return this.http.get<ApiEnvelope<AssessmentRosterEntry[]>>(`${this.api}/assessments/${id}/roster`);
  }

  saveMarks(
    id: number,
    marks: Array<{ student_enrollment_id: number; marks_obtained: number | null; is_absent?: boolean; feedback: string | null }>,
  ): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.put<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/marks`, { marks });
  }

  submit(id: number): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/submit`, {});
  }

  requestCorrection(
    assessmentId: number,
    payload: { assessment_mark_id: number; requested_marks: number; reason: string },
  ): Observable<{ data: unknown; message: string }> {
    return this.http.post<{ data: unknown; message: string }>(`${this.api}/assessments/${assessmentId}/corrections`, payload);
  }

  reviewQueue(status = 'submitted', perPage?: number): Observable<PaginatedEnvelope<AssessmentRecord>> {
    let params = new HttpParams().set('status', status);
    if (perPage) params = params.set('per_page', perPage);
    return this.http.get<PaginatedEnvelope<AssessmentRecord>>(`${this.api}/assessments/review`, { params });
  }

  decide(id: number, decision: 'approved' | 'rejected', review_note?: string): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/review`, { decision, review_note });
  }

  publish(id: number): Observable<ApiEnvelope<AssessmentRecord>> {
    return this.http.post<ApiEnvelope<AssessmentRecord>>(`${this.api}/assessments/${id}/publish`, {});
  }

  children(): Observable<ApiEnvelope<Array<{
    id: number;
    school_id?: number;
    registration_number: string;
    first_name: string;
    middle_name: string;
    last_name: string;
    status?: string;
    school?: { id: number; name: string } | null;
  }>>> {
    return this.http.get<ApiEnvelope<Array<{
      id: number;
      school_id?: number;
      registration_number: string;
      first_name: string;
      middle_name: string;
      last_name: string;
      status?: string;
      school?: { id: number; name: string } | null;
    }>>>(`${this.api}/results/children`);
  }

  results(studentId: number): Observable<ApiEnvelope<StudentResults>> {
    return this.http.get<ApiEnvelope<StudentResults>>(`${this.api}/results/students/${studentId}`);
  }

  myResults(): Observable<ApiEnvelope<StudentResults>> {
    return this.http.get<ApiEnvelope<StudentResults>>(`${this.api}/results/me`);
  }

  transcript(studentId: number): Observable<ApiEnvelope<StudentTranscript>> {
    return this.http.get<ApiEnvelope<StudentTranscript>>(`${this.api}/results/students/${studentId}/transcript`);
  }

  exportClassResults(filters: {
    schoolId?: number | null;
    academicYearId: number;
    termId?: number | null;
    gradeLevelId?: number | null;
    sectionId?: number | null;
  }): Observable<Blob> {
    let params = new HttpParams().set('academic_year_id', filters.academicYearId);
    if (filters.schoolId !== undefined && filters.schoolId !== null) {
      params = params.set('school_id', filters.schoolId);
    }
    if (filters.termId !== undefined && filters.termId !== null) {
      params = params.set('term_id', filters.termId);
    }
    if (filters.gradeLevelId !== undefined && filters.gradeLevelId !== null) {
      params = params.set('grade_level_id', filters.gradeLevelId);
    }
    if (filters.sectionId !== undefined && filters.sectionId !== null) {
      params = params.set('section_id', filters.sectionId);
    }
    return this.http.get(`${this.api}/assessments/reports/class-results`, { params, responseType: 'blob' });
  }
}
