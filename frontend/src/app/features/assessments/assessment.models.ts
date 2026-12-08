export interface AssessmentProgress {
  entered?: number;
  absent?: number;
  missing?: number;
  graded: number;
  total: number;
}

export interface AssessmentMarkCorrection {
  id: number;
  previous_marks: string;
  requested_marks: string;
  reason: string;
  status: 'pending' | 'approved' | 'rejected';
  review_note: string | null;
  reviewed_at: string | null;
  created_at: string;
}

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
  academic_year_is_current?: boolean;
  active_student_count?: number;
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
  marks_obtained: string | number | null;
  is_absent?: boolean;
  percentage?: number | null;
  feedback: string | null;
  changes?: Array<{
    id?: number;
    previous_marks: string;
    new_marks: string;
    reason: string | null;
    changed_by: string;
    created_at: string;
  }>;
  corrections?: AssessmentMarkCorrection[];
}

export interface AssessmentRecord {
  id: number;
  school_id: number;
  academic_year_id: number;
  academic_year?: string;
  term?: { id: number; name: string; sequence?: number } | null;
  school_class_id?: number;
  school_class?: { id: number; name: string; grade: string };
  section_id?: number;
  section?: { id: number; name: string };
  subject_id?: number;
  subject?: { id: number; name: string; code: string | null };
  teacher_id?: number;
  teacher?: { id: number; first_name: string; last_name: string };
  title: string;
  type: string;
  description?: string | null;
  instructions?: string | null;
  maximum_marks: string;
  assessment_date: string | null;
  submission_deadline?: string | null;
  status: 'draft' | 'open' | 'closed';
  progress?: AssessmentProgress;
  result_batch?: {
    id?: number;
    status: 'draft' | 'submitted' | 'rejected' | 'approved' | 'published';
    revision?: number;
    submitted_at?: string | null;
    reviewed_at?: string | null;
    review_note: string | null;
    published_at?: string | null;
  } | null;
  marks?: AssessmentMark[];
  workflow_history?: Array<{
    id?: number;
    event: string;
    from_status?: string | null;
    to_status?: string | null;
    note: string | null;
    actor: string;
    occurred_at: string;
  }>;
}

export interface AssessmentRosterEntry {
  student_enrollment_id: number;
  student: AssessmentMark['student'];
  mark: { id: number; marks_obtained: string | null; is_absent?: boolean; feedback: string | null } | null;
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
    marks_obtained: string | null;
    is_absent?: boolean;
    maximum_marks: string;
    percentage?: number | null;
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
    marks_obtained: string | null;
    is_absent?: boolean;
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
