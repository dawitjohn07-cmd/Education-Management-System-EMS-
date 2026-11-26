export interface AssessmentAssignment {
  teacher_assignment_id: number;
  class_subject_id: number;
  section_id: number;
  section: string;
  school_class_id: number;
  school_class: string;
  grade: string;
  school_id: number;
  academic_year_id: number;
  academic_year: string;
  subject_id: number;
  subject: string;
  subject_code: string | null;
  terms: Array<{ id: number; name: string; sequence: number }>;
}

export interface AssessmentOptions {
  assignments: AssessmentAssignment[];
  assessment_types: string[];
}

export interface AssessmentMark {
  id?: number;
  student_enrollment_id: number;
  student: {
    id: number;
    registration_number: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
  };
  marks_obtained: string | number;
  feedback: string | null;
  changes?: Array<{ previous_marks: string; new_marks: string; reason: string | null; changed_by: string; created_at: string }>;
}

export interface AssessmentRecord {
  id: number;
  school_id: number;
  academic_year_id: number;
  term?: { id: number; name: string } | null;
  school_class?: { id: number; name: string; grade: string };
  section?: { id: number; name: string };
  subject?: { id: number; name: string; code: string | null };
  teacher?: { id: number; first_name: string; last_name: string };
  title: string;
  type: string;
  maximum_marks: string;
  assessment_date: string | null;
  status: 'draft' | 'open' | 'closed';
  result_batch?: { status: 'draft' | 'submitted' | 'rejected' | 'approved' | 'published'; review_note: string | null } | null;
  marks?: AssessmentMark[];
  workflow_history?: Array<{ event: string; note: string | null; actor: string; occurred_at: string }>;
}

export interface AssessmentRosterEntry {
  student_enrollment_id: number;
  student: AssessmentMark['student'];
  mark: { id: number; marks_obtained: string; feedback: string | null } | null;
}

export interface StudentResults {
  student: { id: number; registration_number: string; first_name: string; middle_name: string; last_name: string; school_id: number };
  grading_scale: { id: number; name: string } | null;
  assessment_results: Array<{
    id: number;
    school_id: number;
    school_name: string;
    title: string;
    assessment_date: string | null;
    subject: { id: number; name: string; code: string | null };
    marks_obtained: string;
    maximum_marks: string;
    feedback: string | null;
  }>;
  subject_results: Array<{
    school_id: number;
    school_name: string;
    academic_year_id: number;
    academic_year: string;
    term_id: number | null;
    term: string | null;
    subject_id: number;
    subject: string;
    marks_obtained: string;
    maximum_marks: string;
    percentage: number | null;
    grade: string | null;
    grade_point: string | null;
    assessment_count: number;
  }>;
  term_summaries: Array<{
    school_id: number;
    school_name: string;
    academic_year_id: number;
    academic_year: string;
    term_id: number | null;
    term: string | null;
  }>;
  overall: Record<string, unknown>;
}

export interface StudentTranscript extends StudentResults {
  document_type: 'unofficial_student_transcript';
  generated_at: string;
}

export interface ApiEnvelope<T> {
  data: T;
  meta?: { count?: number; maximum_marks?: string };
}

export interface PaginatedEnvelope<T> {
  data: T[];
  links: Record<string, string | null>;
  meta: { current_page: number; last_page: number; total: number };
}
