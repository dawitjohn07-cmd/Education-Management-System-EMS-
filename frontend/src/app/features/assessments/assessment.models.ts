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

export interface IncompleteAssignmentRef {
  assignment_id: number;
  title: string;
  submission_status?: string;
  incomplete: 'missing_submission' | 'ungraded';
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
    final_subject_result_id?: number;
    published_revision?: number;
    school_id: number;
    school_name: string;
    academic_year_id: number;
    academic_year: string;
    term_id: number | null;
    term: string | null;
    section_id?: number;
    section?: string | null;
    subject_id: number;
    subject: string;
    marks_obtained: string | null;
    has_no_graded_marks?: boolean;
    is_absent?: boolean;
    maximum_marks: string | null;
    percentage: number | null;
    grade: string | null;
    grade_point: string | null;
    grade_label?: string | null;
    is_incomplete?: boolean;
    is_provisional?: boolean;
    incomplete_assignments?: IncompleteAssignmentRef[];
    assessment_count: number;
    absent_assessment_count?: number;
    assignment_count?: number;
    published_at?: string | null;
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

export interface FinalSubjectAssessmentSource {
  id: number;
  title: string;
  type: string;
  maximum_marks: string;
  assessment_date: string | null;
  status: string;
  batch_status: string;
  missing_count: number;
}

export interface FinalSubjectAssignmentSource {
  id: number;
  title: string;
  maximum_score: string;
  due_at: string | null;
  status: string;
  incomplete_count: number;
}

export interface FinalSubjectWorkflowEvent {
  id: number;
  revision: number;
  event: string;
  from_status: string | null;
  to_status: string | null;
  note: string | null;
  actor: string;
  occurred_at: string;
}

export interface FinalSubjectSnapshotComparison {
  revision: number;
  earned_marks: string | null;
  maximum_marks: string | null;
  percentage: number | null;
  grade: string | null;
  has_no_graded_marks: boolean;
}

export interface FinalSubjectPreviewRow {
  student_enrollment_id: number;
  student: AssessmentMark['student'];
  assessments: Array<{
    assessment_id: number;
    title: string;
    type: string;
    maximum_marks: string;
    marks_obtained: string | null;
    is_absent: boolean;
    missing: boolean;
  }>;
  assignments: Array<{
    assignment_id: number;
    title: string;
    maximum_score: string;
    score: string | null;
    submission_status: string;
    incomplete: 'missing_submission' | 'ungraded' | null;
  }>;
  assessment_count: number;
  absent_assessment_count: number;
  missing_assessment_count: number;
  assignment_count: number;
  incomplete_assignment_count: number;
  has_no_graded_marks: boolean;
  earned_marks: string | null;
  maximum_marks: string | null;
  percentage: number | null;
  grade: string | null;
  grade_point: string | null;
  grade_label?: string | null;
  is_incomplete?: boolean;
  is_provisional?: boolean;
  incomplete_assignments?: IncompleteAssignmentRef[];
  is_complete: boolean;
  published_snapshot: FinalSubjectSnapshotComparison | null;
  changed_since_published: boolean;
}

export interface FinalSubjectResultSummary {
  id: number;
  status: 'draft' | 'submitted' | 'rejected' | 'approved' | 'published';
  current_revision: number;
  published_revision: number;
  correction_reason: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  review_note: string | null;
  published_at: string | null;
  workflow_history: FinalSubjectWorkflowEvent[];
}

export interface FinalSubjectResultPreview {
  scope: {
    school_id: number;
    school_name: string;
    academic_year_id: number;
    academic_year: string;
    term_id: number;
    term: string;
    school_class_id: number;
    school_class: string;
    grade: string;
    section_id: number;
    section: string;
    subject_id: number;
    subject: string;
    subject_code: string | null;
  };
  grading_scale: { id: number; name: string } | null;
  final_result: FinalSubjectResultSummary | null;
  sources: {
    assessments: FinalSubjectAssessmentSource[];
    assignments: FinalSubjectAssignmentSource[];
  };
  counts: {
    total_students: number;
    assessment_entered: number;
    assessment_absent: number;
    assessment_missing: number;
    assignment_graded: number;
    assignment_incomplete: number;
    complete_students: number;
    incomplete_students: number;
    blocked: boolean;
  };
  blockers: string[];
  incomplete_warnings?: string[];
  can_submit: boolean;
  is_locked: boolean;
  requires_correction_reason: boolean;
  has_source_changes: boolean;
  rows: FinalSubjectPreviewRow[];
}

export interface FinalSubjectResultEntry {
  id: number;
  revision: number;
  student_enrollment_id: number;
  student: AssessmentMark['student'];
  earned_marks: string | null;
  maximum_marks: string | null;
  percentage: number | null;
  grade: string | null;
  grade_point: string | null;
  grade_label?: string | null;
  is_incomplete?: boolean;
  is_provisional?: boolean;
  incomplete_assignments?: IncompleteAssignmentRef[];
  assessment_count: number;
  absent_assessment_count: number;
  assignment_count: number;
  has_no_graded_marks: boolean;
  breakdown: {
    assessments: FinalSubjectPreviewRow['assessments'];
    assignments: FinalSubjectPreviewRow['assignments'];
  };
  published_snapshot: FinalSubjectSnapshotComparison | null;
}

export interface FinalSubjectResultRecord {
  id: number;
  school_id: number;
  school_name: string | null;
  academic_year_id: number;
  academic_year: string | null;
  term_id: number;
  term: string | null;
  school_class_id: number;
  school_class: string | null;
  grade: string | null;
  section_id: number;
  section: string | null;
  subject_id: number;
  subject: string | null;
  subject_code: string | null;
  teacher: { id: number; first_name: string; last_name: string } | null;
  status: 'draft' | 'submitted' | 'rejected' | 'approved' | 'published';
  current_revision: number;
  published_revision: number;
  is_revision: boolean;
  correction_reason: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  review_note: string | null;
  published_at: string | null;
  grading_scale: { id: number; name: string } | null;
  source_summary: {
    assessments: FinalSubjectAssessmentSource[];
    assignments: FinalSubjectAssignmentSource[];
  };
  incomplete_student_count?: number;
  entries: FinalSubjectResultEntry[];
  workflow_history: FinalSubjectWorkflowEvent[];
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
