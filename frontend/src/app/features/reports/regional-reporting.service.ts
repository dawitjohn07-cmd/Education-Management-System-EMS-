import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface RegionalPeriod {
  id: number;
  region_id: number;
  label: string;
  starts_on: string;
  ends_on: string;
  status: 'active' | 'archived';
  region?: { id: number; name: string };
}

export interface RegionalReport {
  period: { id: number; label: string; starts_on: string; ends_on: string };
  regional_subjects: Array<{ regional_subject_id: number; subject_name: string; subject_code: string; student_count: number; represented_school_count: number; average_percent: number }>;
  schools: Array<{ school_id: number; school_name: string; subjects: Array<{ regional_subject_id: number; subject_name: string; subject_code: string; student_count: number; average_percent: number }> }>;
  coverage: { interpretation: string; mapped_term_school_count: number; schools_with_published_results: number; unresolved_transfer_student_count: number };
  enrollment: { total: number; unresolved_transfer_student_count: number; snapshot_note: string; schools: Array<{ school_id: number; school_name: string; student_count: number }> };
  unmapped_terms: Array<{ term_id: number; term: string; academic_year: string; school: string; exclusion_reason: string }>;
  unmapped_subjects: Array<{ subject_id: number; subject_name: string; subject_code: string; school_id: number; school_name: string; exclusion_reason: string }>;
}

export interface RegionalAttendanceReport {
  period: { id: number; label: string; starts_on: string; ends_on: string };
  scope: 'region' | 'school';
  aggregation: string;
  totals: {
    approved_session_count: number;
    attendance_record_count: number;
    records_by_status: Record<'present' | 'absent' | 'late' | 'excused' | 'other', number>;
  };
  schools: Array<{
    school_id: number;
    school_name: string;
    approved_session_count: number;
    attendance_record_count: number;
    records_by_status: Record<'present' | 'absent' | 'late' | 'excused' | 'other', number>;
  }>;
}

export interface RegionalCatalogSubject {
  regional_subject_id: number;
  region_id: number;
  name: string;
  code: string;
  status: 'active' | 'inactive';
  school_mapping_count: number;
  region: { id: number; name: string } | null;
}

export interface SchoolSubjectMappingOptions {
  school: { id: number; name: string; region_id: number };
  subjects: Array<{ id: number; name: string; code: string; regional_subject: { id: number; name: string; code: string; status: 'active' | 'inactive' } | null }>;
  regional_subjects: Array<{ id: number; region_id: number; name: string; code: string }>;
}

export interface TermMappingOptions {
  school: { id: number; name: string; region_id: number };
  academic_years: Array<{
    id: number;
    name: string;
    terms: Array<{
      id: number;
      name: string;
      sequence: number;
      reporting_period_mapping: { regional_period: RegionalPeriod } | null;
    }>;
  }>;
  regional_periods: RegionalPeriod[];
}

export interface TermMappingStatus {
  term_id: number;
  term: string;
  academic_year: string;
  regional_period: RegionalPeriod | null;
  status: 'mapped' | 'unmapped';
}

@Injectable({ providedIn: 'root' })
export class RegionalReportingService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/regional-reporting`;

  periods(): Observable<{ data: { periods: RegionalPeriod[]; regions: Array<{ id: number; name: string }>; can_manage: boolean } }> {
    return this.http.get<{ data: { periods: RegionalPeriod[]; regions: Array<{ id: number; name: string }>; can_manage: boolean } }>(`${this.api}/periods`);
  }

  createPeriod(payload: { region_id: number; label: string; starts_on: string; ends_on: string }): Observable<{ data: RegionalPeriod }> {
    return this.http.post<{ data: RegionalPeriod }>(`${this.api}/periods`, payload);
  }

  updatePeriod(id: number, payload: { label: string; starts_on: string; ends_on: string; status: 'active' | 'archived' }): Observable<{ data: RegionalPeriod }> {
    return this.http.put<{ data: RegionalPeriod }>(`${this.api}/periods/${id}`, payload);
  }

  summary(periodId: number): Observable<{ data: RegionalReport }> {
    return this.http.get<{ data: RegionalReport }>(`${this.api}/periods/${periodId}/summary`);
  }

  attendanceSummary(periodId: number): Observable<{ data: RegionalAttendanceReport }> {
    return this.http.get<{ data: RegionalAttendanceReport }>(`${this.api}/periods/${periodId}/attendance-summary`);
  }

  export(periodId: number): Observable<Blob> {
    return this.http.get(`${this.api}/periods/${periodId}/export`, { responseType: 'blob' });
  }

  mappingOptions(schoolId: number): Observable<{ data: TermMappingOptions }> {
    return this.http.get<{ data: TermMappingOptions }>(`${this.api}/schools/${schoolId}/term-mappings`);
  }

  mappingStatus(schoolId: number): Observable<{ data: TermMappingStatus[] }> {
    return this.http.get<{ data: TermMappingStatus[] }>(`${this.api}/schools/${schoolId}/term-mappings/status`);
  }

  mapTerm(schoolId: number, termId: number, periodId: number): Observable<unknown> {
    return this.http.put(`${this.api}/schools/${schoolId}/terms/${termId}`, { regional_reporting_period_id: periodId });
  }

  unmapTerm(schoolId: number, termId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/schools/${schoolId}/terms/${termId}`);
  }

  catalog(regionId?: number): Observable<{ data: { subjects: RegionalCatalogSubject[]; can_manage: boolean } }> {
    const query = regionId === undefined ? '' : `?region_id=${regionId}`;
    return this.http.get<{ data: { subjects: RegionalCatalogSubject[]; can_manage: boolean } }>(`${this.api}/subjects${query}`);
  }

  createCatalogSubject(payload: { region_id: number; name: string; code: string }): Observable<{ data: RegionalCatalogSubject }> {
    return this.http.post<{ data: RegionalCatalogSubject }>(`${this.api}/subjects`, payload);
  }

  updateCatalogSubject(id: number, payload: { name: string; code: string; status: 'active' | 'inactive' }): Observable<{ data: RegionalCatalogSubject }> {
    return this.http.put<{ data: RegionalCatalogSubject }>(`${this.api}/subjects/${id}`, payload);
  }

  subjectMappingOptions(schoolId: number): Observable<{ data: SchoolSubjectMappingOptions }> {
    return this.http.get<{ data: SchoolSubjectMappingOptions }>(`${this.api}/schools/${schoolId}/subject-mappings`);
  }

  mapSubject(schoolId: number, subjectId: number, regionalSubjectId: number): Observable<unknown> {
    return this.http.put(`${this.api}/schools/${schoolId}/subjects/${subjectId}`, { regional_subject_id: regionalSubjectId });
  }

  unmapSubject(schoolId: number, subjectId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/schools/${schoolId}/subjects/${subjectId}`);
  }
}
