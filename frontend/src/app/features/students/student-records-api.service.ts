import { HttpClient, HttpEvent, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface StudentRecordOption {
  id: number;
  school_id?: number;
  registration_number: string;
  first_name: string;
  middle_name?: string | null;
  last_name: string;
}

export type StudentDocumentCategoryCode =
  | 'birth_certificate'
  | 'medical_record'
  | 'previous_transcript'
  | 'identity_document'
  | 'other';

export interface StudentDocumentCategoryOption {
  code: StudentDocumentCategoryCode | string;
  label: string;
}

export interface StudentDocumentView {
  id: number;
  student_id: number;
  document_type: StudentDocumentCategoryCode | string;
  category_label?: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  status: 'pending' | 'verified' | 'rejected';
  review_note: string | null;
  uploaded_by: { id: number; name: string } | null;
  reviewed_by: { id: number; name: string } | null;
  reviewed_at: string | null;
  created_at: string;
}

export interface StudentIdCardView {
  id: number;
  card_number: string;
  student: {
    id: number;
    registration_number: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    school_id: number;
    school: string | null;
    academic_year?: string | null;
    grade?: string | null;
    school_class?: string | null;
    section?: string | null;
    has_photo?: boolean;
    photo_updated_at?: string | null;
  };
  issued_by: { id: number; name: string };
  issued_on: string;
  expires_on: string | null;
  status: 'active' | 'revoked' | 'expired';
}

export interface StudentRecordEnvelope<T> { data: T; }
export interface StudentRecordPage<T> {
  data: T[];
  links: Record<string, string | null>;
  meta: { current_page: number; last_page: number; total: number };
  can_upload?: boolean;
  eligible_categories?: StudentDocumentCategoryOption[];
}

@Injectable({ providedIn: 'root' })
export class StudentRecordsApiService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  documents(studentId: number): Observable<StudentRecordPage<StudentDocumentView>> {
    const params = new HttpParams().set('per_page', 100);
    return this.http.get<StudentRecordPage<StudentDocumentView>>(`${this.api}/students/${studentId}/documents`, { params });
  }

  uploadDocument(studentId: number, documentType: StudentDocumentView['document_type'], file: File): Observable<StudentRecordEnvelope<StudentDocumentView>> {
    const form = new FormData();
    form.append('document_type', documentType);
    form.append('file', file, file.name);

    return this.http.post<StudentRecordEnvelope<StudentDocumentView>>(`${this.api}/students/${studentId}/documents`, form);
  }

  uploadDocumentWithProgress(
    studentId: number,
    documentType: StudentDocumentView['document_type'],
    file: File,
  ): Observable<HttpEvent<StudentRecordEnvelope<StudentDocumentView>>> {
    const form = new FormData();
    form.append('document_type', documentType);
    form.append('file', file, file.name);

    return this.http.post<StudentRecordEnvelope<StudentDocumentView>>(`${this.api}/students/${studentId}/documents`, form, {
      reportProgress: true,
      observe: 'events',
    });
  }

  downloadDocument(documentId: number): Observable<Blob> {
    return this.http.get(`${this.api}/student-documents/${documentId}/download`, { responseType: 'blob' });
  }

  reviewDocument(documentId: number, decision: 'verified' | 'rejected', reviewNote: string | null): Observable<StudentRecordEnvelope<StudentDocumentView>> {
    return this.http.post<StudentRecordEnvelope<StudentDocumentView>>(`${this.api}/student-documents/${documentId}/review`, {
      decision,
      review_note: reviewNote,
    });
  }

  currentIdCard(studentId: number): Observable<StudentRecordEnvelope<StudentIdCardView | null>> {
    return this.http.get<StudentRecordEnvelope<StudentIdCardView | null>>(`${this.api}/students/${studentId}/id-card`);
  }

  issueIdCard(studentId: number, issuedOn: string, expiresOn: string | null): Observable<StudentRecordEnvelope<StudentIdCardView>> {
    return this.http.post<StudentRecordEnvelope<StudentIdCardView>>(`${this.api}/students/${studentId}/id-card`, {
      issued_on: issuedOn,
      expires_on: expiresOn,
    });
  }

  bulkIdCards(schoolId: number, page = 1): Observable<StudentRecordPage<StudentIdCardView>> {
    const params = new HttpParams().set('per_page', 100).set('page', page);
    return this.http.get<StudentRecordPage<StudentIdCardView>>(`${this.api}/schools/${schoolId}/id-cards/bulk`, { params });
  }

  issueBulkIdCards(
    schoolId: number,
    studentIds: number[],
    issuedOn: string,
    expiresOn: string | null,
  ): Observable<StudentRecordEnvelope<StudentIdCardView[]>> {
    return this.http.post<StudentRecordEnvelope<StudentIdCardView[]>>(`${this.api}/schools/${schoolId}/id-cards/bulk`, {
      student_ids: studentIds,
      issued_on: issuedOn,
      expires_on: expiresOn,
    });
  }

  studentPhoto(studentId: number): Observable<Blob> {
    return this.http.get(`${this.api}/students/${studentId}/photo`, { responseType: 'blob' });
  }

  uploadStudentPhoto(
    studentId: number,
    file: File,
  ): Observable<HttpEvent<StudentRecordEnvelope<{ has_photo: boolean; photo_updated_at: string | null }> & { message?: string }>> {
    const form = new FormData();
    form.append('photo', file, file.name);
    return this.http.post<StudentRecordEnvelope<{ has_photo: boolean; photo_updated_at: string | null }> & { message?: string }>(
      `${this.api}/students/${studentId}/photo`,
      form,
      { reportProgress: true, observe: 'events' },
    );
  }
}
