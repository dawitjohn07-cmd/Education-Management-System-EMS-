import { HttpClient, HttpParams } from '@angular/common/http';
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

export type RegionalReportExportType = 'summary' | 'overview' | 'enrollment' | 'academic' | 'attendance';

export interface RegionalReportFilters {
  school_id?: number | null;
  academic_year_id?: number | null;
  term_id?: number | null;
  grade?: string | null;
  regional_subject_id?: number | null;
  report_type?: RegionalReportExportType;
}

export interface RegionalFilterOptions {
  academic_years: Array<{ id: number; school_id: number; school_name?: string | null; name: string; is_current: boolean }>;
  terms: Array<{ id: number; name: string; academic_year_id: number; academic_year_name?: string | null; school_id: number; school_name?: string | null }>;
  grades: Array<{ name: string; sequence: number }>;
  subjects: Array<{ id: number; name: string; code: string }>;
}

export interface RegionalReport {
  period: { id: number; label: string; starts_on: string; ends_on: string };
  scope_label?: string;
  generated_at?: string;
  applied_filters?: RegionalReportFilters;
  filter_options?: RegionalFilterOptions;
  regional_subjects: Array<{ regional_subject_id: number; subject_name: string; subject_code: string; student_count: number; represented_school_count: number; average_percent: number }>;
  schools: Array<{ school_id: number; school_name: string; subjects: Array<{ regional_subject_id: number; subject_name: string; subject_code: string; student_count: number; average_percent: number }> }>;
  school_comparison?: Array<{ school_id: number; school_name: string; represented_students: number; subject_count: number; average_percent: number | null; has_mapped_term: boolean }>;
  coverage: { interpretation: string; mapped_term_school_count: number; schools_with_published_results: number; unresolved_transfer_student_count: number };
  enrollment: {
    total: number;
    unresolved_transfer_student_count: number;
    snapshot_note: string;
    schools: Array<{ school_id: number; school_name: string; student_count: number }>;
    by_grade?: Array<{ grade_name: string; sequence: number; student_count: number }>;
    school_grades?: Array<{ school_id: number; school_name: string; grade_name: string; sequence: number; student_count: number }>;
  };
  unmapped_terms: Array<{ term_id: number; term: string; academic_year: string; school: string; exclusion_reason: string }>;
  unmapped_subjects: Array<{ subject_id: number; subject_name: string; subject_code: string; school_id: number; school_name: string; exclusion_reason: string }>;
}

export type AttendanceStatusCounts = Record<'present' | 'absent' | 'late' | 'excused' | 'other', number>;

export interface RegionalAttendanceReport {
  period: { id: number; label: string; starts_on: string; ends_on: string };
  effective_window?: { starts_on: string | null; ends_on: string | null };
  scope: 'region' | 'school';
  aggregation: string;
  coverage?: {
    total_schools_in_scope: number;
    schools_with_approved_sessions: number;
    eligible_section_count: number;
    sections_with_approved_sessions: number;
    section_coverage_percent: number | null;
    non_approved_sessions: { draft: number; submitted: number; rejected: number; total: number };
    coverage_note: string;
  };
  totals: {
    approved_session_count: number;
    attendance_record_count: number;
    present_share_percent?: number | null;
    records_by_status: AttendanceStatusCounts;
  };
  schools: Array<{
    school_id: number;
    school_name: string;
    approved_session_count: number;
    attendance_record_count: number;
    eligible_section_count?: number;
    sections_with_approved_sessions?: number;
    non_approved_session_count?: number;
    present_share_percent?: number | null;
    records_by_status: AttendanceStatusCounts;
  }>;
  by_grade?: Array<{
    grade_name: string;
    sequence: number;
    approved_session_count: number;
    attendance_record_count: number;
    eligible_section_count: number;
    sections_with_approved_sessions: number;
    present_share_percent: number | null;
    records_by_status: AttendanceStatusCounts;
  }>;
  trend_by_date?: Array<{
    date: string;
    approved_session_count: number;
    attendance_record_count: number;
    present: number;
    absent: number;
    late: number;
    excused: number;
    other: number;
    present_share_percent: number | null;
  }>;
}

export interface RegionalTrendPoint {
  period: { id: number; region_id: number; region_name?: string | null; label: string; starts_on: string; ends_on: string; status: 'active' | 'archived' };
  enrollment_total: number;
  unresolved_transfer_student_count: number;
  academic_average_percent: number | null;
  represented_student_count: number;
  mapped_term_school_count: number;
  schools_with_published_results: number;
  approved_session_count: number;
  attendance_record_count: number;
  present_share_percent: number | null;
  section_coverage_percent: number | null;
  records_by_status: AttendanceStatusCounts;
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

export interface RegionalPeriodsData {
  periods: RegionalPeriod[];
  regions: Array<{ id: number; name: string }>;
  schools?: Array<{ id: number; name: string; region_id: number }>;
  access_level?: 'global' | 'regional' | 'school' | 'director';
  can_manage: boolean;
}

@Injectable({ providedIn: 'root' })
export class RegionalReportingService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/regional-reporting`;

  periods(): Observable<{ data: RegionalPeriodsData }> {
    return this.http.get<{ data: RegionalPeriodsData }>(`${this.api}/periods`);
  }

  trends(filters?: { region_id?: number | null; school_id?: number | null; grade?: string | null; regional_subject_id?: number | null }): Observable<{ data: { periods: RegionalTrendPoint[] } }> {
    let params = new HttpParams();
    if (filters?.region_id !== undefined && filters.region_id !== null) params = params.set('region_id', filters.region_id);
    if (filters?.school_id !== undefined && filters.school_id !== null) params = params.set('school_id', filters.school_id);
    if (filters?.grade) params = params.set('grade', filters.grade);
    if (filters?.regional_subject_id !== undefined && filters.regional_subject_id !== null) params = params.set('regional_subject_id', filters.regional_subject_id);
    return this.http.get<{ data: { periods: RegionalTrendPoint[] } }>(`${this.api}/trends`, { params });
  }

  createPeriod(payload: { region_id: number; label: string; starts_on: string; ends_on: string }): Observable<{ data: RegionalPeriod }> {
    return this.http.post<{ data: RegionalPeriod }>(`${this.api}/periods`, payload);
  }

  updatePeriod(id: number, payload: { label: string; starts_on: string; ends_on: string; status: 'active' | 'archived' }): Observable<{ data: RegionalPeriod }> {
    return this.http.put<{ data: RegionalPeriod }>(`${this.api}/periods/${id}`, payload);
  }

  summary(periodId: number, schoolIdOrFilters?: number | null | RegionalReportFilters): Observable<{ data: RegionalReport }> {
    const params = this.buildFilterParams(schoolIdOrFilters);
    return this.http.get<{ data: RegionalReport }>(`${this.api}/periods/${periodId}/summary`, { params });
  }

  attendanceSummary(periodId: number, schoolIdOrFilters?: number | null | RegionalReportFilters): Observable<{ data: RegionalAttendanceReport }> {
    const params = this.buildFilterParams(schoolIdOrFilters);
    return this.http.get<{ data: RegionalAttendanceReport }>(`${this.api}/periods/${periodId}/attendance-summary`, { params });
  }

  export(periodId: number, schoolIdOrFilters?: number | null | RegionalReportFilters): Observable<Blob> {
    const params = this.buildFilterParams(schoolIdOrFilters);
    return this.http.get(`${this.api}/periods/${periodId}/export`, { params, responseType: 'blob' });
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

  private buildFilterParams(schoolIdOrFilters?: number | null | RegionalReportFilters): HttpParams {
    let params = new HttpParams();
    if (schoolIdOrFilters === undefined || schoolIdOrFilters === null) {
      return params;
    }
    if (typeof schoolIdOrFilters === 'number') {
      return params.set('school_id', schoolIdOrFilters);
    }
    if (schoolIdOrFilters.school_id !== undefined && schoolIdOrFilters.school_id !== null) {
      params = params.set('school_id', schoolIdOrFilters.school_id);
    }
    if (schoolIdOrFilters.academic_year_id !== undefined && schoolIdOrFilters.academic_year_id !== null) {
      params = params.set('academic_year_id', schoolIdOrFilters.academic_year_id);
    }
    if (schoolIdOrFilters.term_id !== undefined && schoolIdOrFilters.term_id !== null) {
      params = params.set('term_id', schoolIdOrFilters.term_id);
    }
    if (schoolIdOrFilters.grade) {
      params = params.set('grade', schoolIdOrFilters.grade);
    }
    if (schoolIdOrFilters.regional_subject_id !== undefined && schoolIdOrFilters.regional_subject_id !== null) {
      params = params.set('regional_subject_id', schoolIdOrFilters.regional_subject_id);
    }
    if (schoolIdOrFilters.report_type) {
      params = params.set('report_type', schoolIdOrFilters.report_type);
    }
    return params;
  }
}
