import { HttpClient, HttpEvent, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface AssignmentAttachmentView {
  original_name: string;
  mime_type: string;
  size_bytes: number | null;
}

export type AssignmentSubmissionAttachmentView = AssignmentAttachmentView;

export interface AssignmentLinkedChildView {
  id: number;
  registration_number: string;
  name: string;
}

export interface AssignmentSubmissionView {
  id: number;
  student_enrollment_id: number;
  student: { id: number; registration_number: string; name: string };
  answer: string | null;
  attachment: AssignmentSubmissionAttachmentView | null;
  status: string;
  is_late?: boolean;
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
  attachment?: AssignmentAttachmentView | null;
  due_at: string;
  maximum_score: string | null;
  status: 'draft' | 'published';
  linked_children?: AssignmentLinkedChildView[];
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

  create(
    payload: AssignmentPayload,
    attachment: File | null = null,
  ): Observable<HttpEvent<AssignmentEnvelope<AssignmentView>>> {
    const form = this.buildAssignmentFormData(payload, attachment, false);
    return this.http.post<AssignmentEnvelope<AssignmentView>>(this.endpoint, form, {
      reportProgress: true,
      observe: 'events',
    });
  }

  update(
    id: number,
    payload: AssignmentPayload,
    attachment: File | null = null,
    removeAttachment = false,
  ): Observable<HttpEvent<AssignmentEnvelope<AssignmentView>>> {
    const form = this.buildAssignmentFormData(payload, attachment, removeAttachment);
    form.append('_method', 'PUT');
    return this.http.post<AssignmentEnvelope<AssignmentView>>(`${this.endpoint}/${id}`, form, {
      reportProgress: true,
      observe: 'events',
    });
  }

  remove(id: number): Observable<{ message: string }> { return this.http.delete<{ message: string }>(`${this.endpoint}/${id}`); }
  publish(id: number): Observable<AssignmentEnvelope<AssignmentView>> { return this.http.post<AssignmentEnvelope<AssignmentView>>(`${this.endpoint}/${id}/publish`, {}); }

  downloadAssignmentAttachment(assignmentId: number): Observable<Blob> {
    return this.http.get(`${this.endpoint}/${assignmentId}/attachment`, {
      responseType: 'blob',
    });
  }

  submit(
    id: number,
    answer: string,
    attachment: File | null = null,
  ): Observable<HttpEvent<AssignmentEnvelope<AssignmentSubmissionView>>> {
    const form = new FormData();
    const trimmed = answer.trim();
    if (trimmed) {
      form.append('answer', trimmed);
    }
    if (attachment) {
      form.append('attachment', attachment, attachment.name);
    }

    return this.http.post<AssignmentEnvelope<AssignmentSubmissionView>>(
      `${this.endpoint}/${id}/submissions`,
      form,
      { reportProgress: true, observe: 'events' },
    );
  }

  downloadAttachment(
    assignmentId: number,
    submissionId: number,
    disposition: 'attachment' | 'inline' = 'attachment',
  ): Observable<Blob> {
    const params = disposition === 'inline' ? new HttpParams().set('disposition', 'inline') : undefined;
    return this.http.get(`${this.endpoint}/${assignmentId}/submissions/${submissionId}/attachment`, {
      params,
      responseType: 'blob',
    });
  }

  submissions(id: number): Observable<AssignmentPage<AssignmentSubmissionView>> {
    return this.http.get<AssignmentPage<AssignmentSubmissionView>>(`${this.endpoint}/${id}/submissions`);
  }

  grade(assignmentId: number, submissionId: number, score: number | null, feedback: string | null): Observable<AssignmentEnvelope<AssignmentSubmissionView>> {
    return this.http.post<AssignmentEnvelope<AssignmentSubmissionView>>(`${this.endpoint}/${assignmentId}/submissions/${submissionId}/grade`, { score, feedback });
  }

  private buildAssignmentFormData(
    payload: AssignmentPayload,
    attachment: File | null,
    removeAttachment: boolean,
  ): FormData {
    const form = new FormData();
    form.append('academic_year_id', String(payload.academic_year_id));
    if (payload.term_id !== null) {
      form.append('term_id', String(payload.term_id));
    }
    form.append('class_subject_id', String(payload.class_subject_id));
    form.append('teacher_assignment_id', String(payload.teacher_assignment_id));
    form.append('title', payload.title);
    form.append('instructions', payload.instructions);
    form.append('due_at', payload.due_at);
    if (payload.maximum_score !== null) {
      form.append('maximum_score', String(payload.maximum_score));
    }
    if (attachment) {
      form.append('attachment', attachment, attachment.name);
    } else if (removeAttachment) {
      form.append('remove_attachment', '1');
    }
    return form;
  }
}
