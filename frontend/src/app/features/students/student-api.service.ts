import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface StudentEnrollmentView {
  id: number;
  academic_year_id: number;
  academic_year: string | null;
  school_class_id: number;
  school_class: string | null;
  class: string | null;
  grade: string | null;
  section_id: number;
  section: string | null;
  enrolled_on: string;
  status: string;
}

export interface StudentView {
  id: number;
  user_id: number | null;
  school_id: number;
  registration_number: string;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  date_of_birth: string | null;
  gender: string | null;
  status: string;
  enrollments: StudentEnrollmentView[];
}

export type StudentRegistrationResponse = ApiEnvelope<StudentView> & { message: string };

export interface StudentRegistrationDraft {
  registration_number: string;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  date_of_birth: string | null;
  gender: 'female' | 'male' | 'other' | null;
  academic_year_id: number;
  school_class_id: number;
  section_id: number;
  enrolled_on: string;
  student_account_email: string | null;
}

export interface ParentRegistrationStudentOption {
  id: number;
  registration_number: string;
  first_name: string;
  middle_name: string | null;
  last_name: string;
}

export interface ParentAccountRegistrationDraft {
  student_ids: number[];
  first_name: string;
  last_name: string;
  email: string;
  phone: string | null;
  relationship: string | null;
}

export interface ParentAccountRegistrationResponse {
  data: {
    id: number;
    student_ids: number[];
    first_name: string;
    last_name: string;
    email: string;
  };
  message: string;
}

export interface ParentAccountUpdateDraft {
  first_name: string;
  last_name: string;
  email: string;
  phone: string | null;
}

export interface ManagedParentAccount {
  id: number;
  user_id: number;
  first_name: string;
  last_name: string;
  email: string | null;
  phone: string | null;
  is_active: boolean;
  students: Array<{
    id: number;
    registration_number: string;
    first_name: string;
    last_name: string;
  }>;
}

export interface TeacherAccountDraft {
  name: string;
  email: string;
  first_name: string;
  last_name: string;
  employee_number: string;
  phone?: string | null;
}

export interface ManagedTeacherAccount extends TeacherAccountDraft {
  id: number;
  user_id: number;
  school_id?: number;
  status: string;
  is_active: boolean;
  must_change_password: boolean;
}

export interface TeacherAccountResponse {
  data: TeacherAccountDraft & { id: number; school_id: number; must_change_password: boolean };
  message: string;
}

export interface AcademicOptions {
  school: { id: number; name: string };
  academic_years: Array<{ id: number; name: string; is_current: boolean; status: string; terms?: Array<{ id: number; name: string; sequence: number }> }>;
  grade_levels: Array<{ id: number; name: string; sequence: number }>;
  subjects: Array<{ id: number; name: string; code: string }>;
  class_subjects: Array<{
    id: number;
    section_id: number;
    subject_id: number;
    section: { id: number; school_class_id: number; name: string };
    subject: { id: number; name: string; code: string };
    teacher_assignments: Array<{ id: number; teacher_id: number; teacher: { first_name: string; last_name: string; employee_number: string; status: string } }>;
  }>;
  teachers: Array<{ id: number; employee_number: string; first_name: string; last_name: string }>;
  classes: Array<{
    id: number;
    name: string;
    grade_level_id: number;
    academic_year_id: number;
    grade_level: { id: number; name: string; sequence: number };
    academic_year: { id: number; name: string };
    sections: Array<{ id: number; name: string; capacity: number | null; active_students_count?: number }>;
  }>;
}

export type TransferAcademicOptions = Pick<AcademicOptions, 'school' | 'academic_years' | 'grade_levels' | 'classes'>;

export interface ApiEnvelope<T> { data: T; }
export interface PageEnvelope<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page?: number;
    total: number;
    from?: number | null;
    to?: number | null;
  };
}

export interface MobilityRequestView {
  id: number;
  student_id: number;
  type: 'promotion' | 'transfer';
  status: 'pending' | 'approved' | 'rejected';
  from_school_id: number;
  to_school_id: number;
  effective_on: string | null;
  reason: string | null;
  review_note: string | null;
  student: { id: number; registration_number: string; first_name: string; last_name: string };
  from_school: { id: number; name: string };
  to_school: { id: number; name: string };
}

@Injectable({ providedIn: 'root' })
export class StudentApiService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  list(filters: {
    school_id?: number;
    academic_year_id?: number;
    section_id?: number;
    status?: string;
    search?: string;
    page?: number;
    per_page?: number;
  }): Observable<PageEnvelope<StudentView>> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) {
      if (value !== undefined && value !== null && value !== '') params = params.set(key, value);
    }
    return this.http.get<PageEnvelope<StudentView>>(`${this.api}/students`, { params });
  }

  exportRoster(schoolId: number, academicYearId: number, sectionId?: number | null): Observable<Blob> {
    let params = new HttpParams().set('academic_year_id', academicYearId);
    if (sectionId) params = params.set('section_id', sectionId);
    return this.http.get(`${this.api}/schools/${schoolId}/students/roster/export`, { params, responseType: 'blob' });
  }

  academicOptions(schoolId: number): Observable<ApiEnvelope<AcademicOptions>> {
    return this.http.get<ApiEnvelope<AcademicOptions>>(`${this.api}/schools/${schoolId}/academic-options`);
  }

  parentRegistrationStudents(): Observable<ApiEnvelope<ParentRegistrationStudentOption[]>> {
    return this.http.get<ApiEnvelope<ParentRegistrationStudentOption[]>>(`${this.api}/students/parent-registration-options`);
  }

  registerStudent(payload: StudentRegistrationDraft): Observable<StudentRegistrationResponse> {
    return this.http.post<StudentRegistrationResponse>(`${this.api}/students`, payload);
  }

  registerParentAccount(payload: ParentAccountRegistrationDraft): Observable<ParentAccountRegistrationResponse> {
    return this.http.post<ParentAccountRegistrationResponse>(`${this.api}/students/parents`, payload);
  }

  schoolParents(): Observable<ApiEnvelope<ManagedParentAccount[]>> {
    return this.http.get<ApiEnvelope<ManagedParentAccount[]>>(`${this.api}/students/school-parents`);
  }

  updateSchoolParent(id: number, payload: ParentAccountUpdateDraft): Observable<ApiEnvelope<ManagedParentAccount> & { message: string }> {
    return this.http.put<ApiEnvelope<ManagedParentAccount> & { message: string }>(`${this.api}/students/school-parents/${id}`, payload);
  }

  deleteSchoolParent(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.api}/students/school-parents/${id}`);
  }

  linkStudentToParent(id: number, studentId: number): Observable<ApiEnvelope<ManagedParentAccount> & { message: string }> {
    return this.http.post<ApiEnvelope<ManagedParentAccount> & { message: string }>(
      `${this.api}/students/school-parents/${id}/students`,
      { student_id: studentId },
    );
  }

  createTeacherAccount(payload: TeacherAccountDraft): Observable<TeacherAccountResponse> {
    return this.http.post<TeacherAccountResponse>(`${this.api}/teachers`, payload);
  }

  schoolTeachers(): Observable<ApiEnvelope<ManagedTeacherAccount[]>> {
    return this.http.get<ApiEnvelope<ManagedTeacherAccount[]>>(`${this.api}/teachers`);
  }

  updateTeacherAccount(id: number, payload: TeacherAccountDraft): Observable<ApiEnvelope<ManagedTeacherAccount> & { message: string }> {
    return this.http.put<ApiEnvelope<ManagedTeacherAccount> & { message: string }>(`${this.api}/teachers/${id}`, payload);
  }

  deleteTeacherAccount(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.api}/teachers/${id}`);
  }

  deleteStudent(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.api}/students/${id}`);
  }

  update(id: number, payload: Record<string, unknown>): Observable<ApiEnvelope<StudentView>> {
    return this.http.put<ApiEnvelope<StudentView>>(`${this.api}/students/${id}`, payload);
  }

  createClass(schoolId: number, payload: Record<string, unknown>): Observable<ApiEnvelope<unknown>> {
    return this.http.post<ApiEnvelope<unknown>>(`${this.api}/schools/${schoolId}/classes`, payload);
  }

  createSection(classId: number, payload: Record<string, unknown>): Observable<ApiEnvelope<unknown>> {
    return this.http.post<ApiEnvelope<unknown>>(`${this.api}/classes/${classId}/sections`, payload);
  }

  assignSubject(sectionId: number, payload: Record<string, unknown>): Observable<ApiEnvelope<unknown>> {
    return this.http.post<ApiEnvelope<unknown>>(`${this.api}/sections/${sectionId}/subjects`, payload);
  }

  enroll(id: number, payload: Record<string, unknown>): Observable<ApiEnvelope<StudentEnrollmentView>> {
    return this.http.post<ApiEnvelope<StudentEnrollmentView>>(`${this.api}/students/${id}/enrollments`, payload);
  }

  mobility(): Observable<PageEnvelope<MobilityRequestView>> {
    return this.http.get<PageEnvelope<MobilityRequestView>>(`${this.api}/student-mobility`);
  }

  transferDestinations(): Observable<ApiEnvelope<Array<{ id: number; name: string }>>> {
    return this.http.get<ApiEnvelope<Array<{ id: number; name: string }>>>(`${this.api}/student-mobility/destinations`);
  }

  transferAcademicOptions(schoolId: number): Observable<ApiEnvelope<TransferAcademicOptions>> {
    return this.http.get<ApiEnvelope<TransferAcademicOptions>>(`${this.api}/student-mobility/destinations/${schoolId}/academic-options`);
  }

  promote(id: number, payload: Record<string, unknown>): Observable<ApiEnvelope<MobilityRequestView>> {
    return this.http.post<ApiEnvelope<MobilityRequestView>>(`${this.api}/students/${id}/promotions`, payload);
  }

  requestTransfer(id: number, payload: Record<string, unknown>): Observable<ApiEnvelope<MobilityRequestView>> {
    return this.http.post<ApiEnvelope<MobilityRequestView>>(`${this.api}/students/${id}/transfers`, payload);
  }

  reviewTransfer(id: number, decision: 'approved' | 'rejected', review_note: string | null): Observable<ApiEnvelope<MobilityRequestView>> {
    return this.http.post<ApiEnvelope<MobilityRequestView>>(`${this.api}/student-mobility/${id}/review`, { decision, review_note });
  }
}
