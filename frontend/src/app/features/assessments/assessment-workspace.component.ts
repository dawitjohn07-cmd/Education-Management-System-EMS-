import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, HostListener, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { SubjectTone, subjectToneFor } from '../../shared/subject-tone';
import { AssessmentApiService } from './assessment-api.service';
import {
  AssessmentAssignment,
  AssessmentMark,
  AssessmentRecord,
  AssessmentRosterEntry,
  StudentResults,
  StudentTranscript,
} from './assessment.models';
import { StudentApiService, AcademicOptions } from '../students/student-api.service';

interface EditableRosterEntry extends AssessmentRosterEntry {
  markInput: number | string | null;
  absentInput: boolean;
  feedbackInput: string;
  initialMarkInput: string;
  initialAbsentInput: boolean;
  initialFeedbackInput: string;
}

const PRIMARY_TYPES = ['Quiz', 'Test', 'Exam'] as const;

@Component({
  selector: 'app-assessment-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header class="topbar">
        <div>
          <p class="eyebrow">Education Management System</p>
          <h1>Assessments & results</h1>
        </div>
        <button type="button" class="secondary" (click)="requestRefresh()">Refresh</button>
      </header>

      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()">
      </app-confirm-dialog>

      @if (busy()) { <p class="loading" role="status">Loading…</p> }

      @if (isTeacher()) {
        <div class="teacher-toolbar">
          <button
            type="button"
            id="new-assessment-btn"
            (click)="toggleAssessmentForm()"
            [disabled]="busy()">
            {{ showAssessmentForm() ? (editingAssessmentId() ? 'Cancel edit' : 'Hide assessment form') : 'New assessment' }}
          </button>
        </div>

        @if (createError() && !showAssessmentForm()) { <div class="notice error" role="alert">{{ createError() }}</div> }
        @if (createNotice() && !showAssessmentForm()) { <div class="notice success" role="status">{{ createNotice() }}</div> }

        @if (showAssessmentForm()) {
          <section class="panel" id="teacher-assessment-form">
            <div class="section-heading">
              <div>
                <p class="eyebrow">{{ editingAssessmentId() ? 'Editing draft' : 'Teacher' }}</p>
                <h2>{{ editingAssessmentId() ? 'Edit draft assessment' : 'New assessment' }}</h2>
              </div>
              <button type="button" class="secondary" (click)="cancelEditDraft()" [disabled]="busy()">
                {{ editingAssessmentId() ? 'Cancel edit' : 'Close' }}
              </button>
            </div>

            @if (createError()) { <div class="notice error" role="alert">{{ createError() }}</div> }
            @if (createNotice()) { <div class="notice success" role="status">{{ createNotice() }}</div> }

            @if (assignments().length === 0 && !editingAssessmentId()) {
              <p class="empty">No active subject and section assignments are available.</p>
            } @else {
              <form (ngSubmit)="saveAssessmentDraft()" class="form-grid">
                @if (editingAssessmentId()) {
                  <div class="wide locked-scope-box">
                    <span class="locked-scope-label">Assigned section and subject</span>
                    <strong>{{ editingScopeLabel() }}</strong>
                  </div>
                } @else {
                  <label class="wide">
                    Assigned section and subject
                    <select name="assignment" [(ngModel)]="selectedAssignmentKey" (ngModelChange)="assignmentChanged()" required>
                      @for (assignment of assignments(); track assignment.section_id + ':' + assignment.subject_id) {
                        <option [value]="assignment.section_id + ':' + assignment.subject_id">
                          {{ assignment.grade }} · {{ assignment.school_class }} / {{ assignment.section }} · {{ assignment.subject }} ({{ assignment.academic_year }})
                        </option>
                      }
                    </select>
                  </label>
                }

                <label>
                  Assessment title
                  <input name="title" [(ngModel)]="draft.title" maxlength="180" placeholder="e.g., Chapter 3 Physics Quiz" required>
                </label>

                <label>
                  Type
                  <select name="type" [(ngModel)]="draft.type" required>
                    @for (type of availableFormTypes(); track type) {
                      <option [value]="type">{{ type }}</option>
                    }
                  </select>
                </label>

                <label>
                  Maximum marks
                  <input name="maximum_marks" type="number" min="0.01" max="1000000" step="0.01" [(ngModel)]="draft.maximum_marks" required>
                </label>

                <label>
                  Assessment date
                  <input name="assessment_date" type="date" [(ngModel)]="draft.assessment_date" required>
                </label>

                <label>
                  Term
                  <select name="term_id" [(ngModel)]="draft.term_id" [required]="availableFormTerms().length > 0">
                    @if (availableFormTerms().length === 0) {
                      <option [ngValue]="null">No terms configured</option>
                    } @else {
                      <option [ngValue]="null" disabled>Choose term</option>
                      @for (term of availableFormTerms(); track term.id) {
                        <option [ngValue]="term.id">{{ term.name }}</option>
                      }
                    }
                  </select>
                </label>

                <div class="wide form-actions">
                  <button type="submit" [disabled]="busy()">
                    {{ editingAssessmentId() ? 'Save draft changes' : 'Save draft' }}
                  </button>
                  <button type="button" class="secondary" (click)="cancelEditDraft()" [disabled]="busy()">Cancel</button>
                </div>
              </form>
            }
          </section>
        }

        <section class="panel" id="teacher-assessments-list">
          <div class="section-heading list-heading">
            <div>
              <p class="eyebrow">My work</p>
              <h2>My assessments <span class="count-pill">{{ filteredAssessments().length }}</span></h2>
            </div>
            <div class="list-filters">
              <label class="inline-filter">
                <span class="sr-only">Filter by section</span>
                <select name="assessmentSectionFilter" [ngModel]="assessmentSectionFilter()" (ngModelChange)="assessmentSectionFilter.set($event === null ? null : +$event)">
                  <option [ngValue]="null">All sections</option>
                  @for (sec of teacherSectionFilters(); track sec.id) {
                    <option [ngValue]="sec.id">{{ sec.label }}</option>
                  }
                </select>
              </label>
              <label class="inline-filter">
                <span class="sr-only">Filter by status</span>
                <select name="assessmentStatusFilter" [ngModel]="assessmentStatusFilter()" (ngModelChange)="assessmentStatusFilter.set($event)">
                  <option value="all">All statuses</option>
                  <option value="draft">Draft</option>
                  <option value="open">Open</option>
                  <option value="submitted">Submitted for review</option>
                  <option value="rejected">Returned for revision</option>
                  <option value="approved">Approved</option>
                  <option value="published">Published</option>
                  <option value="closed">Closed</option>
                </select>
              </label>
              <label class="inline-filter">
                <span class="sr-only">Search assessments</span>
                <input
                  type="search"
                  name="assessmentSearch"
                  [ngModel]="assessmentSearch()"
                  (ngModelChange)="assessmentSearch.set($event)"
                  placeholder="Search title or subject">
              </label>
            </div>
          </div>

          @if (listError()) { <div class="notice error" role="alert">{{ listError() }}</div> }
          @if (listNotice()) { <div class="notice success" role="status">{{ listNotice() }}</div> }

          @if (assessments().length === 0) {
            <p class="empty">No assessments yet. Click “New assessment” above to create a draft.</p>
          } @else if (filteredAssessments().length === 0) {
            <p class="empty">No assessments match your selected status, section, or search filter.</p>
          } @else {
            <div class="card-list">
              @for (assessment of filteredAssessments(); track assessment.id) {
                <article class="assessment-card" [class.active-card]="selectedAssessment()?.id === assessment.id">
                  <div class="card-body">
                    <div class="card-eyebrow">
                      <span class="subject-indicator" [attr.data-subject-tone]="subjectTone(assessment.subject?.name)" aria-hidden="true"></span>
                      <span>{{ formatScope(assessment) }}</span>
                      @if (assessment.term?.name) { <span>· {{ assessment.term?.name }}</span> }
                      @if (assessment.academic_year) { <span>· {{ assessment.academic_year }}</span> }
                    </div>

                    <div class="card-title-row">
                      <h3>{{ assessment.title }}</h3>
                      <span class="badge" [attr.data-tone]="workflowTone(assessment)">{{ workflowLabel(assessment) }}</span>
                      @if (assessment.status === 'closed' && assessment.result_batch?.status) {
                        <span class="badge" data-tone="neutral">Closed</span>
                      }
                    </div>

                    <p class="card-meta">
                      {{ assessment.type }} · {{ assessment.term?.name ?? 'No term' }} · {{ assessment.assessment_date || 'No date' }} · Maximum {{ assessment.maximum_marks }} marks
                    </p>

                    @if (assessment.progress; as prog) {
                      <div class="progress-row">
                        <span class="progress-label">
                          @if (prog.total === 0) {
                            No active students enrolled
                          } @else {
                            {{ prog.graded }} of {{ prog.total }} entered@if ((prog.absent ?? 0) > 0) { ({{ prog.absent }} absent) }
                          }
                        </span>
                        @if (prog.total > 0) {
                          <span class="progress-track" aria-hidden="true">
                            <span class="progress-fill" [class.complete]="prog.graded >= prog.total" [style.width.%]="progressPercent(prog.graded, prog.total)"></span>
                          </span>
                        }
                      </div>
                    }

                    @if (assessment.result_batch?.status === 'rejected' && assessment.result_batch?.review_note) {
                      <div class="review-note-callout" role="status">
                        <strong>Director review comment:</strong> {{ assessment.result_batch?.review_note }}
                      </div>
                    }
                  </div>

                  <div class="card-actions">
                    @if (assessment.status === 'draft') {
                      <button type="button" class="secondary" (click)="startEditDraft(assessment)" [disabled]="busy()">Edit draft</button>
                      <button type="button" (click)="activate(assessment)" [disabled]="busy()">Open for mark entry</button>
                      <button type="button" class="danger" (click)="confirmArchiveDraft(assessment)" [disabled]="busy()">Archive</button>
                    } @else if (canTeacherEditMarks(assessment)) {
                      <button type="button" (click)="openRoster(assessment)" [disabled]="busy()">
                        {{ assessment.result_batch?.status === 'rejected' ? 'Revise marks' : (assessment.progress?.graded ? 'Edit marks' : 'Enter marks') }}
                      </button>
                    } @else {
                      <button type="button" class="secondary" (click)="inspectTeacherAssessment(assessment)" [disabled]="busy()">View marks & history</button>
                      @if (canTeacherClose(assessment)) {
                        <button type="button" class="secondary" (click)="confirmCloseAssessment(assessment)" [disabled]="busy()">Close</button>
                      }
                    }
                  </div>
                </article>
              }
            </div>
          }
        </section>

        @if (selectedAssessment(); as selected) {
          <section class="panel" id="teacher-marks-panel">
            <div class="section-heading marks-heading">
              <div>
                <p class="eyebrow">{{ formatScope(selected) }} · {{ selected.type }} · Maximum {{ selected.maximum_marks }} marks</p>
                <div class="marks-title-row">
                  <h2>{{ selected.title }}</h2>
                  <span class="badge" [attr.data-tone]="workflowTone(selected)">{{ workflowLabel(selected) }}</span>
                  @if (hasUnsavedMarkChanges()) {
                    <span class="badge" data-tone="warn" role="status">Unsaved changes</span>
                  }
                </div>
              </div>
              <div class="marks-header-actions">
                <button type="button" class="secondary" (click)="requestCloseRoster()">Close</button>
              </div>
            </div>

            @if (marksError()) { <div class="notice error" role="alert">{{ marksError() }}</div> }
            @if (marksNotice()) { <div class="notice success" role="status">{{ marksNotice() }}</div> }

            @if (selected.result_batch?.status === 'rejected' && selected.result_batch?.review_note) {
              <div class="review-note-callout" role="status">
                <strong>Director review comment:</strong> {{ selected.result_batch?.review_note }}
              </div>
            }

            @if (rosterLoading()) {
              <p class="loading" role="status">Loading eligible students for {{ formatScope(selected) }}…</p>
            } @else if (teacherPanelMode() === 'edit') {
              @if (isDeadlinePassed(selected)) {
                <div class="notice error" role="alert">
                  The deadline for this assessment has passed, so marks can no longer be edited.
                </div>
              }

              <div class="roster-toolbar">
                <div class="progress-summary" role="status">
                  <span class="count-chip" data-tone="ok">{{ enteredRosterCount() }} entered</span>
                  <span class="count-chip" data-tone="warn">{{ absentRosterCount() }} absent</span>
                  <span class="count-chip" data-tone="missing">{{ missingRosterCount() }} missing</span>
                  <span class="progress-subtext">of {{ roster().length }} eligible students</span>
                </div>

                @if (roster().length > 0) {
                  <label class="inline-filter">
                    <span class="sr-only">Filter students</span>
                    <input
                      type="search"
                      name="rosterSearch"
                      [ngModel]="rosterSearch()"
                      (ngModelChange)="rosterSearch.set($event)"
                      placeholder="Filter students by name or ID">
                  </label>
                }
              </div>

              @if (roster().length === 0) {
                <p class="empty">No active students are enrolled in this section.</p>
              } @else {
                <div class="table-wrap results-table-wrap">
                  <table class="results-table marks-entry-table">
                    <thead>
                      <tr>
                        <th>Student</th>
                        <th>Student ID</th>
                        <th>Mark / {{ selected.maximum_marks }}</th>
                        <th>Percentage</th>
                        <th>Absent</th>
                        <th>Feedback (optional)</th>
                      </tr>
                    </thead>
                    <tbody>
                      @for (entry of filteredRoster(); track entry.student_enrollment_id) {
                        <tr>
                          <td class="cell-strong">{{ formatStudentName(entry.student) }}</td>
                          <td class="cell-muted cell-nowrap">{{ entry.student.registration_number }}</td>
                          <td class="mark-cell">
                            <input
                              class="mark-input"
                              [class.input-invalid]="rowMarkError(entry) !== null"
                              type="number"
                              min="0"
                              [max]="selected.maximum_marks"
                              step="0.01"
                              [(ngModel)]="entry.markInput"
                              (ngModelChange)="markEdited(entry)"
                              [name]="'mark-' + entry.student_enrollment_id"
                              [disabled]="busy() || entry.absentInput || isDeadlinePassed(selected)"
                              [attr.aria-label]="'Mark for ' + formatStudentName(entry.student)"
                              [placeholder]="entry.absentInput ? 'Absent' : '0–' + selected.maximum_marks">
                            @if (rowMarkError(entry); as rowErr) {
                              <span class="inline-field-error" role="alert">{{ rowErr }}</span>
                            }
                          </td>
                          <td class="cell-marks cell-nowrap">
                            @if (entry.absentInput) {
                              <span class="cell-muted">—</span>
                            } @else if (rowMarkError(entry) !== null) {
                              <span class="cell-muted">—</span>
                            } @else {
                              {{ formatRowPercent(entry.markInput, selected.maximum_marks, false) }}
                            }
                          </td>
                          <td class="absent-cell">
                            <label class="absent-toggle">
                              <input
                                type="checkbox"
                                [(ngModel)]="entry.absentInput"
                                (ngModelChange)="toggleAbsent(entry, $event)"
                                [name]="'absent-' + entry.student_enrollment_id"
                                [disabled]="busy() || isDeadlinePassed(selected)">
                              <span>Absent</span>
                            </label>
                          </td>
                          <td>
                            <input
                              class="feedback-input"
                              type="text"
                              [(ngModel)]="entry.feedbackInput"
                              (ngModelChange)="markEdited()"
                              [name]="'feedback-' + entry.student_enrollment_id"
                              [disabled]="busy() || isDeadlinePassed(selected)"
                              [attr.aria-label]="'Feedback for ' + formatStudentName(entry.student)"
                              maxlength="2000"
                              placeholder="Optional feedback">
                          </td>
                        </tr>
                      }
                    </tbody>
                  </table>
                </div>

                <div class="marks-footer">
                  <p class="help">
                    @if (hasUnsavedMarkChanges()) {
                      You have unsaved changes. Save draft marks before closing or submitting for Director review.
                    } @else if (missingRosterCount() > 0) {
                      You can save partial work anytime. Every student must have a mark or be marked Absent before submitting for review.
                    } @else if (roster().length > 0) {
                      All {{ roster().length }} students are recorded and saved. Ready to submit for Director review.
                    }
                  </p>
                  <div class="actions">
                    <button
                      type="button"
                      class="secondary"
                      (click)="saveMarks()"
                      [disabled]="busy() || isDeadlinePassed(selected) || hasInvalidRosterMarks() || recordedRosterCount() === 0">
                      Save draft marks
                    </button>
                    <button
                      type="button"
                      (click)="submitMarks()"
                      [disabled]="busy() || hasUnsavedMarkChanges() || missingRosterCount() > 0 || hasInvalidRosterMarks() || roster().length === 0">
                      Submit for review
                    </button>
                  </div>
                </div>
              }
            } @else {
              <p class="help readonly-note">
                @if (selected.result_batch?.status === 'submitted') {
                  Submitted for Director review. Marks are locked unless returned for revision.
                } @else if (selected.result_batch?.status === 'approved') {
                  Approved by Director and awaiting publication. Post-approval changes require a Director-reviewed mark correction.
                } @else if (selected.result_batch?.status === 'published') {
                  Published to enrolled students and linked parents. Post-publication changes require a Director-reviewed mark correction.
                } @else {
                  Read-only mark summary and workflow audit trail.
                }
              </p>

              <div class="roster-toolbar">
                <div class="progress-summary" role="status">
                  <span class="count-chip" data-tone="ok">{{ readonlyCounts(selected).entered }} entered</span>
                  <span class="count-chip" data-tone="warn">{{ readonlyCounts(selected).absent }} absent</span>
                  <span class="count-chip" data-tone="missing">{{ readonlyCounts(selected).missing }} missing</span>
                  <span class="progress-subtext">of {{ readonlyCounts(selected).total }} eligible students</span>
                </div>
              </div>

              @if ((selected.marks?.length ?? 0) === 0) {
                <p class="empty">No marks have been recorded for this assessment.</p>
              } @else {
                <div class="table-wrap results-table-wrap">
                  <table class="results-table">
                    <thead>
                      <tr>
                        <th>Student</th>
                        <th>Student ID</th>
                        <th>Mark</th>
                        <th>Percentage</th>
                        <th>Feedback</th>
                        <th>Audit & corrections</th>
                      </tr>
                    </thead>
                    <tbody>
                      @for (mark of selected.marks ?? []; track mark.id ?? mark.student_enrollment_id) {
                        <tr>
                          <td class="cell-strong">{{ formatStudentName(mark.student) }}</td>
                          <td class="cell-muted cell-nowrap">{{ mark.student.registration_number }}</td>
                          <td class="cell-marks cell-nowrap">
                            @if (mark.is_absent) {
                              <span class="badge" data-tone="warn">Absent</span>
                            } @else {
                              {{ mark.marks_obtained }} / {{ selected.maximum_marks }}
                            }
                          </td>
                          <td class="cell-marks cell-nowrap">
                            @if (mark.is_absent) {
                              <span class="cell-muted">—</span>
                            } @else {
                              {{ formatMarkPercent(mark.percentage, mark.marks_obtained, selected.maximum_marks, mark.is_absent) }}
                            }
                          </td>
                          <td class="cell-feedback">{{ mark.feedback || '—' }}</td>
                          <td class="audit-cell">
                            @for (change of mark.changes ?? []; track change.id ?? $index) {
                              <p class="mini-audit">
                                Changed {{ change.previous_marks ?? 'Absent' }} → {{ change.new_marks ?? 'Absent' }} by {{ change.changed_by }}
                                @if (change.reason) { <span>({{ change.reason }})</span> }
                              </p>
                            }
                            @for (corr of mark.corrections ?? []; track corr.id) {
                              <p class="mini-audit correction-status" [attr.data-status]="corr.status">
                                Correction {{ corr.status }}: {{ corr.previous_marks ?? 'Absent' }} → {{ corr.requested_marks }}
                                @if (corr.review_note) { <span>— {{ corr.review_note }}</span> }
                              </p>
                            }
                            @if (canRequestCorrection(selected, mark)) {
                              @if (correctionMarkId() === mark.id) {
                                <div class="correction-form">
                                  <label>
                                    Requested mark (0–{{ selected.maximum_marks }})
                                    <input
                                      type="number"
                                      min="0"
                                      [max]="selected.maximum_marks"
                                      step="0.01"
                                      [(ngModel)]="correctionRequestedMarks"
                                      [name]="'corr-marks-' + mark.id">
                                  </label>
                                  <label>
                                    Reason (min 10 characters)
                                    <textarea
                                      rows="2"
                                      [(ngModel)]="correctionReason"
                                      [name]="'corr-reason-' + mark.id"
                                      maxlength="2000"
                                      placeholder="Explain why this mark needs Director-approved correction"></textarea>
                                  </label>
                                  <div class="correction-actions">
                                    <button type="button" class="compact-btn" (click)="submitCorrection(selected, mark)" [disabled]="busy()">Submit request</button>
                                    <button type="button" class="secondary compact-btn" (click)="cancelCorrection()" [disabled]="busy()">Cancel</button>
                                  </div>
                                </div>
                              } @else {
                                <button type="button" class="secondary compact-btn" (click)="startCorrection(mark)" [disabled]="busy()">Request correction</button>
                              }
                            } @else if ((mark.changes?.length ?? 0) === 0 && (mark.corrections?.length ?? 0) === 0) {
                              <span class="cell-muted">—</span>
                            }
                          </td>
                        </tr>
                      }
                    </tbody>
                  </table>
                </div>
              }
            }

            @if ((selected.workflow_history?.length ?? 0) > 0) {
              <div class="audit-section">
                <h3>Workflow & audit history</h3>
                <ul class="history-list">
                  @for (event of selected.workflow_history ?? []; track event.id ?? $index) {
                    <li class="history-item">
                      <strong>{{ formatEventLabel(event.event) }}</strong>
                      <span>by {{ event.actor }}</span>
                      <span class="history-date">{{ event.occurred_at | date:'medium' }}</span>
                      @if (event.note) { <p class="history-note">{{ event.note }}</p> }
                    </li>
                  }
                </ul>
              </div>
            }
          </section>
        }
      }

      @if (isDirector()) {
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Director</p><h2>Submitted results</h2></div></div>
          @if (reviewError()) { <div class="notice error" role="alert">{{ reviewError() }}</div> }
          @if (reviewNotice()) { <div class="notice success" role="status">{{ reviewNotice() }}</div> }
          @if (reviewQueue().length === 0) { <p class="empty">There are no submitted result batches to review.</p> }
          <div class="card-list">@for (item of reviewQueue(); track item.id) { <article class="assessment-card"><div><h3>{{ item.title }}</h3><p>{{ item.subject?.name }} · {{ item.school_class?.name }} / {{ item.section?.name }} · {{ item.teacher?.first_name }} {{ item.teacher?.last_name }}</p><p>{{ item.marks?.length ?? 0 }} student marks</p></div>
            <div class="card-actions">
              <button [id]="'director-review-btn-' + item.id" type="button" class="secondary" (click)="inspectReview(item, $event)">Review marks</button><button type="button" (click)="decide(item, 'approved')">Approve</button><button type="button" class="danger" (click)="decide(item, 'rejected')">Reject</button></div>
          </article> }</div>
        </section>
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Approved</p><h2>Ready to publish</h2></div></div>
          @if (approvedQueue().length === 0) { <p class="empty">No approved results are waiting for publication.</p> }
          <div class="card-list">@for (item of approvedQueue(); track item.id) { <article class="assessment-card"><div><h3>{{ item.title }}</h3><p>{{ item.subject?.name }} · {{ item.school_class?.name }} / {{ item.section?.name }}</p></div><button type="button" (click)="publish(item)">Publish results</button></article> }</div>
        </section>
        @if (selectedAssessment(); as selected) {
          <div class="dialog-backdrop review-modal-backdrop" (click)="onDirectorModalBackdropClick($event)">
            <section
              id="director-review-modal"
              class="confirmation-dialog review-modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="director-review-modal-title"
              aria-describedby="director-review-modal-summary"
              (keydown)="onDirectorModalKeydown($event)">
              <div class="section-heading marks-heading">
                <div>
                  <p class="eyebrow">Review details</p>
                  <div class="marks-title-row">
                    <h2 id="director-review-modal-title">{{ selected.title }}</h2>
                    <span class="badge" [attr.data-tone]="workflowTone(selected)">{{ workflowLabel(selected) }}</span>
                  </div>
                </div>
                <button
                  id="director-review-close-btn"
                  class="secondary"
                  type="button"
                  aria-label="Close marks review dialog"
                  (click)="closeDirectorReviewModal()">Close</button>
              </div>

              <div id="director-review-modal-summary" class="review-meta-grid">
                <div><span>Class &amp; subject</span><strong>{{ formatScope(selected) }}</strong></div>
                <div><span>Type &amp; max marks</span><strong>{{ selected.type }} · {{ selected.maximum_marks }} marks</strong></div>
                <div><span>Teacher</span><strong>{{ selected.teacher ? (selected.teacher.first_name + ' ' + selected.teacher.last_name) : '—' }}</strong></div>
                <div><span>Term &amp; date</span><strong>{{ selected.term?.name || '—' }} · {{ selected.assessment_date || '—' }}</strong></div>
              </div>

              <div class="review-modal-body">
                @if ((selected.marks?.length ?? 0) === 0) {
                  <p class="empty">No submitted marks were found for this assessment.</p>
                } @else {
                  <div class="table-wrap results-table-wrap">
                    <table class="results-table">
                      <thead>
                        <tr><th>Student</th><th>Student ID</th><th>Submitted mark</th><th>Percentage</th><th>Feedback</th></tr>
                      </thead>
                      <tbody>
                        @for (mark of selected.marks ?? []; track mark.id ?? mark.student_enrollment_id) {
                          <tr>
                            <td class="cell-strong">{{ formatStudentName(mark.student) }}</td>
                            <td class="cell-muted cell-nowrap">{{ mark.student.registration_number }}</td>
                            <td class="cell-marks cell-nowrap">@if (mark.is_absent) { <span class="badge" data-tone="warn">Absent</span> } @else { {{ mark.marks_obtained }} / {{ selected.maximum_marks }} }</td>
                            <td class="cell-marks cell-nowrap">@if (mark.is_absent) { <span class="cell-muted">—</span> } @else { {{ formatMarkPercent(mark.percentage, mark.marks_obtained, selected.maximum_marks, mark.is_absent) }} }</td>
                            <td class="cell-feedback">{{ mark.feedback || '—' }}</td>
                          </tr>
                        }
                      </tbody>
                    </table>
                  </div>
                }

                @if ((selected.workflow_history?.length ?? 0) > 0) {
                  <div class="audit-section">
                    <h3>Workflow history</h3>
                    <ul class="history-list">
                      @for (event of selected.workflow_history ?? []; track event.id ?? $index) {
                        <li class="history-item">
                          <strong>{{ formatEventLabel(event.event) }}</strong>
                          <span>by {{ event.actor }}</span>
                          <span class="history-date">{{ event.occurred_at | date:'medium' }}</span>
                          @if (event.note) { <p class="history-note">{{ event.note }}</p> }
                        </li>
                      }
                    </ul>
                  </div>
                }
              </div>

              <div class="dialog-actions review-modal-footer">
                <button type="button" class="secondary" (click)="closeDirectorReviewModal()">Close</button>
                <button type="button" class="danger" (click)="decide(selected, 'rejected')" [disabled]="busy()">Reject</button>
                <button type="button" (click)="decide(selected, 'approved')" [disabled]="busy()">Approve</button>
              </div>
            </section>
          </div>
        }
      }

      @if (isStudent() || isParent()) {
        <section class="panel"><div class="section-heading"><div><p class="eyebrow">Published only</p><h2>Student results</h2></div></div>
          @if (resultsError()) { <div class="notice error" role="alert">{{ resultsError() }}</div> }
          @if (isParent()) { <label class="child-select">Choose linked child<select name="child" [ngModel]="selectedChildId()" (ngModelChange)="loadChildResults($event)"><option [ngValue]="null">Select a child</option>@for (child of children(); track child.id) { <option [ngValue]="child.id">{{ child.first_name }} {{ child.last_name }} · {{ child.registration_number }}</option> }</select></label> }
          @if (results(); as result) { <p class="student-name">{{ result.student.first_name }} {{ result.student.last_name }} · {{ result.student.registration_number }}</p>
            <div class="summary"><strong>{{ formatPercent(asNumber(result.overall['percentage'])) }}</strong><span>Overall published performance@if (hasNumericTotal(result.overall)) { · {{ result.overall['marks_obtained'] }} / {{ result.overall['maximum_marks'] }} }@if (result.overall['grade']) { · Grade {{ result.overall['grade'] }} }</span></div>
            <h3 class="results-section-title">Published results</h3>
            <div class="table-wrap results-table-wrap"><table class="results-table"><thead><tr><th>School</th><th>Year</th><th>Term</th><th>Subject</th><th>Marks</th><th>Percent</th>@if (hasConfiguredGrade(result)) { <th>Grade</th> }</tr></thead><tbody>@for (subject of result.subject_results; track subject.school_id + ':' + subject.academic_year_id + ':' + subject.term_id + ':' + subject.subject_id) { <tr><td><span class="school-pill">{{ subject.school_name }}</span></td><td class="cell-muted cell-nowrap">{{ subject.academic_year }}</td><td>@if (subject.term) { <span class="term-pill">{{ subject.term }}</span> } @else { <span class="cell-muted">—</span> }</td><td class="cell-subject"><span class="subject-indicator" [attr.data-subject-tone]="subjectTone(subject.subject)" aria-hidden="true"></span><strong>{{ subject.subject }}</strong></td><td class="cell-marks cell-nowrap">{{ subject.marks_obtained }} / {{ subject.maximum_marks }}</td><td class="cell-percent cell-nowrap"><span class="percent-value">{{ formatPercent(subject.percentage) }}</span><span class="percent-track" aria-hidden="true"><span class="percent-fill" [attr.data-grade-tone]="gradeTone(subject.grade, subject.percentage)" [style.width.%]="clampPercent(subject.percentage)"></span></span></td>@if (hasConfiguredGrade(result)) { <td class="cell-grade">@if (subject.grade) { <span class="grade-badge" [attr.data-grade-tone]="gradeTone(subject.grade, subject.percentage)">{{ subject.grade }}</span> } @else { <span class="cell-muted">—</span> }</td> }</tr> }</tbody></table></div>
            <h3 class="results-section-title">Assessment marks</h3>
            <div class="table-wrap results-table-wrap"><table class="results-table"><thead><tr><th>School</th><th>Assessment</th><th>Subject</th><th>Date</th><th>Marks</th><th>Percentage</th><th>Feedback</th></tr></thead><tbody>@for (assessment of result.assessment_results; track assessment.id) { <tr><td><span class="school-pill">{{ assessment.school_name }}</span></td><td class="cell-strong">{{ assessment.title }}</td><td class="cell-subject"><span class="subject-indicator" [attr.data-subject-tone]="subjectTone(assessment.subject.name)" aria-hidden="true"></span><strong>{{ assessment.subject.name }}</strong></td><td class="cell-muted cell-nowrap">{{ assessment.assessment_date || '—' }}</td><td class="cell-marks cell-nowrap">@if (assessment.is_absent) { <span class="badge" data-tone="warn">Absent</span> } @else { {{ assessment.marks_obtained }} / {{ assessment.maximum_marks }} }</td><td class="cell-marks cell-nowrap">@if (assessment.is_absent) { <span class="cell-muted">—</span> } @else { {{ formatMarkPercent(assessment.percentage, assessment.marks_obtained, assessment.maximum_marks, assessment.is_absent) }} }</td><td class="cell-feedback">{{ assessment.feedback || '—' }}</td></tr> }</tbody></table></div>
          } @else if (!busy() && (!isParent() || selectedChildId())) { <p class="empty">No published results are available for this learner.</p> }
          @if (results()) { <div class="transcript-actions"><button type="button" class="transcript-button" (click)="printTranscript()" [disabled]="busy()">Prepare and print unofficial transcript</button></div> }
        </section>
      }

      @if (transcript(); as document) {
        <section class="panel transcript-sheet">
          <p class="eyebrow">Unofficial student transcript</p>
          <h2>{{ document.student.first_name }} {{ document.student.middle_name || '' }} {{ document.student.last_name }}</h2>
          <p>{{ document.student.registration_number }} · Generated {{ document.generated_at | date:'medium' }}</p>
          <h3>Published subjects</h3>
          <div class="table-wrap"><table><thead><tr><th>School</th><th>Year</th><th>Term</th><th>Subject</th><th>Marks</th><th>Percent</th>@if (hasConfiguredGrade(document)) { <th>Grade</th> }</tr></thead><tbody>
            @for (subject of document.subject_results; track subject.school_id + ':' + subject.academic_year_id + ':' + subject.term_id + ':' + subject.subject_id) { <tr><td>{{ subject.school_name }}</td><td>{{ subject.academic_year }}</td><td>{{ subject.term || '—' }}</td><td>{{ subject.subject }}</td><td>{{ subject.marks_obtained }} / {{ subject.maximum_marks }}</td><td>{{ formatPercent(subject.percentage) }}</td>@if (hasConfiguredGrade(document)) { <td>{{ subject.grade ?? '—' }}</td> }</tr> }
          </tbody></table></div>
          <p>Overall: @if (hasNumericTotal(document.overall)) { {{ document.overall['marks_obtained'] }} / {{ document.overall['maximum_marks'] }} · }{{ formatPercent(asNumber(document.overall['percentage'])) }}@if (document.overall['grade']) { · Grade {{ document.overall['grade'] }} }</p>
          <p class="help">This transcript includes published assessment results only and is not an official certified record.</p>
        </section>
      }

      @if (canReport()) { <section class="panel" id="class-result-export"><div class="section-heading"><div><p class="eyebrow">Reporting</p><h2>Class result export</h2></div></div>
        @if (reportOptionsLoading()) { <p class="loading" role="status">Loading your school report options…</p> }
        @if (reportOptionsError()) {
          <div class="notice error" role="alert">{{ reportOptionsError() }}</div>
          <p><button type="button" class="secondary" (click)="reloadReportOptions()">Retry loading report options</button></p>
        }
        @if (exportError()) { <div class="notice error" role="alert">{{ exportError() }}</div> }
        @if (exportNotice()) { <div class="notice success" role="status">{{ exportNotice() }}</div> }
        @if (!reportSchools().length && !reportOptionsLoading()) { <p class="empty">No active school membership is available for class reports.</p> }
        @if (reportSchools().length) {
          <form class="form-grid" (ngSubmit)="exportReport()">
            @if (isRecordOfficer() || reportSchools().length === 1) { <p class="school-scope-label wide">Assigned school: <strong>{{ reportSchools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label class="wide">School<select name="reportSchool" [(ngModel)]="report.school_id" (ngModelChange)="reportSchoolChanged($event)" required><option [ngValue]="null">Choose a school</option>@for (school of reportSchools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
            <div class="report-filters-row">
              <label>Academic year<select name="reportYear" [(ngModel)]="report.academic_year_id" (ngModelChange)="reportYearChanged()" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !(reportAcademicOptions()?.academic_years?.length)" required><option [ngValue]="null">Choose an academic year</option>@for (year of reportAcademicOptions()?.academic_years ?? []; track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }</select></label>
              <label>Grade level<select name="reportGradeLevel" [(ngModel)]="report.grade_level_id" (ngModelChange)="reportGradeChanged()" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !report.academic_year_id || !reportGradeLevels().length"><option [ngValue]="null">All grade levels</option>@for (grade of reportGradeLevels(); track grade.id) { <option [ngValue]="grade.id">{{ grade.name }}</option> }</select></label>
              <label>Section<select name="reportSection" [(ngModel)]="report.section_id" [disabled]="!reportAcademicOptions() || reportOptionsLoading() || !report.academic_year_id || !reportSections().length"><option [ngValue]="null">All sections</option>@for (section of reportSections(); track section.id) { <option [ngValue]="section.id">{{ section.label }}</option> }</select></label>
            </div>
            @if (selectedSchoolReportYear()?.terms?.length) { <label>Term (optional)<select name="reportTerm" [(ngModel)]="report.term_id"><option [ngValue]="null">All terms</option>@for (term of selectedSchoolReportYear()?.terms ?? []; track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }</select></label> }
            @if (reportAcademicOptions() && !reportOptionsLoading() && !reportAcademicOptions()?.academic_years?.length) {
              <p class="empty wide">No academic years are configured for this school yet.</p>
            } @else if (report.academic_year_id && !reportOptionsLoading() && !reportGradeLevels().length) {
              <p class="empty wide">No grade levels are configured for this school yet.</p>
            } @else if (report.academic_year_id && !reportOptionsLoading() && !reportSections().length) {
              <p class="empty wide">{{ report.grade_level_id ? 'No sections are configured for the selected grade level in this academic year.' : 'No sections are configured for the selected academic year.' }}</p>
            }
            <div class="wide report-actions"><button type="submit" [disabled]="busy() || reportOptionsLoading() || reportExporting() || !report.academic_year_id">{{ reportExporting() ? 'Downloading CSV…' : 'Download class results CSV' }}</button></div>
          </form>
        }
        <p class="help">The export contains published student-level results for your assigned school. The server verifies your school access.</p>
      </section> }
    </main>
  `,
  styleUrl: './assessment-workspace.component.scss',
})
export class AssessmentWorkspaceComponent {
  private readonly api = inject(AssessmentApiService);
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);

  readonly busy = signal(false);
  readonly rosterLoading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly createError = signal<string | null>(null);
  readonly createNotice = signal<string | null>(null);
  readonly listError = signal<string | null>(null);
  readonly listNotice = signal<string | null>(null);
  readonly marksError = signal<string | null>(null);
  readonly marksNotice = signal<string | null>(null);
  readonly reviewError = signal<string | null>(null);
  readonly reviewNotice = signal<string | null>(null);
  readonly resultsError = signal<string | null>(null);
  readonly exportError = signal<string | null>(null);
  readonly exportNotice = signal<string | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;

  readonly showAssessmentForm = signal(false);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly types = signal<string[]>([]);
  readonly assessments = signal<AssessmentRecord[]>([]);
  readonly assessmentSearch = signal('');
  readonly assessmentStatusFilter = signal<string>('all');
  readonly assessmentSectionFilter = signal<number | null>(null);
  readonly editingAssessmentId = signal<number | null>(null);
  readonly editingScopeLabel = signal('');

  readonly reviewQueue = signal<AssessmentRecord[]>([]);
  readonly approvedQueue = signal<AssessmentRecord[]>([]);
  readonly roster = signal<EditableRosterEntry[]>([]);
  readonly rosterSearch = signal('');
  readonly marksVersion = signal(0);
  readonly teacherPanelMode = signal<'edit' | 'view'>('edit');
  readonly selectedAssessment = signal<AssessmentRecord | null>(null);

  readonly correctionMarkId = signal<number | null>(null);
  correctionRequestedMarks: number | null = null;
  correctionReason = '';

  readonly children = signal<Array<{ id: number; registration_number: string; first_name: string; middle_name: string; last_name: string }>>([]);
  readonly results = signal<StudentResults | null>(null);
  readonly transcript = signal<StudentTranscript | null>(null);
  readonly selectedChildId = signal<number | null>(null);
  readonly user = computed(() => this.auth.currentUser());
  readonly reportSchools = computed(() => this.user()?.schools ?? []);
  readonly reportOptionsLoading = signal(false);
  readonly reportOptionsError = signal<string | null>(null);
  readonly reportExporting = signal(false);
  readonly reportAcademicOptions = signal<AcademicOptions | null>(null);
  private readonly reportFilterVersion = signal(0);

  readonly reportGradeLevels = computed<Array<{ id: number; name: string; sequence: number }>>(() => {
    this.reportFilterVersion();
    const options = this.reportAcademicOptions();
    const academicYearId = this.report.academic_year_id;
    if (!options || academicYearId === null) return [];

    const configured = [...(options.grade_levels ?? [])].sort((a, b) => a.sequence - b.sequence);
    if (configured.length > 0) return configured;

    const byId = new Map<number, { id: number; name: string; sequence: number }>();
    for (const schoolClass of options.classes ?? []) {
      if (schoolClass.academic_year_id === academicYearId && schoolClass.grade_level) {
        byId.set(schoolClass.grade_level.id, schoolClass.grade_level);
      }
    }
    return [...byId.values()].sort((a, b) => a.sequence - b.sequence);
  });

  readonly reportSections = computed<Array<{ id: number; label: string }>>(() => {
    this.reportFilterVersion();
    const options = this.reportAcademicOptions();
    const academicYearId = this.report.academic_year_id;
    if (!options || academicYearId === null) return [];

    const gradeLevelId = this.report.grade_level_id;
    return (options.classes ?? [])
      .filter((schoolClass) => {
        if (schoolClass.academic_year_id !== academicYearId) return false;
        if (gradeLevelId === null) return true;
        return (schoolClass.grade_level_id ?? schoolClass.grade_level?.id) === gradeLevelId;
      })
      .flatMap((schoolClass) => schoolClass.sections.map((section) => ({
        id: section.id,
        label: `${schoolClass.grade_level?.name ?? 'Grade'} · ${schoolClass.name} / ${section.name}`,
      })));
  });

  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canReport = computed(() => this.hasRole('record_officer') || this.isDirector());

  readonly teacherSectionFilters = computed<Array<{ id: number; label: string }>>(() => {
    const byId = new Map<number, string>();
    for (const item of this.assignments()) {
      byId.set(item.section_id, `${item.grade} · ${item.school_class} / ${item.section} (${item.academic_year})`);
    }
    for (const assessment of this.assessments()) {
      if (assessment.section_id && !byId.has(assessment.section_id)) {
        const label = [assessment.school_class?.grade, assessment.school_class?.name].filter(Boolean).join(' · ')
          + (assessment.section?.name ? ` / ${assessment.section.name}` : '');
        if (label) byId.set(assessment.section_id, label);
      }
    }
    return [...byId.entries()].map(([id, label]) => ({ id, label }));
  });

  readonly availableFormTypes = computed<string[]>(() => {
    const list: string[] = [...PRIMARY_TYPES];
    const editingId = this.editingAssessmentId();
    if (editingId !== null) {
      const current = this.assessments().find((a) => a.id === editingId)?.type;
      if (current && !list.includes(current)) {
        list.push(current);
      }
    }
    return list;
  });

  readonly filteredAssessments = computed(() => {
    const query = this.assessmentSearch().trim().toLowerCase();
    const statusFilter = this.assessmentStatusFilter();
    const sectionFilter = this.assessmentSectionFilter();
    return this.assessments().filter((item) => {
      if (sectionFilter !== null && item.section_id !== sectionFilter) {
        return false;
      }
      if (statusFilter !== 'all') {
        const effective = this.effectiveWorkflowState(item);
        if (statusFilter === 'closed') {
          if (item.status !== 'closed') return false;
        } else if (effective !== statusFilter) {
          return false;
        }
      }
      if (!query) return true;
      const haystack = [
        item.title,
        item.type,
        item.subject?.name ?? '',
        item.school_class?.grade ?? '',
        item.school_class?.name ?? '',
        item.section?.name ?? '',
        item.term?.name ?? '',
      ]
        .join(' ')
        .toLowerCase();
      return haystack.includes(query);
    });
  });

  readonly filteredRoster = computed(() => {
    const query = this.rosterSearch().trim().toLowerCase();
    const entries = this.roster();
    if (!query) return entries;
    return entries.filter((entry) => {
      const fullName = this.formatStudentName(entry.student).toLowerCase();
      return fullName.includes(query) || entry.student.registration_number.toLowerCase().includes(query);
    });
  });

  readonly enteredRosterCount = computed(() => {
    this.marksVersion();
    return this.roster().filter((entry) => !entry.absentInput && this.isMarkEntered(entry.markInput)).length;
  });

  readonly absentRosterCount = computed(() => {
    this.marksVersion();
    return this.roster().filter((entry) => entry.absentInput).length;
  });

  readonly recordedRosterCount = computed(() => this.enteredRosterCount() + this.absentRosterCount());

  readonly missingRosterCount = computed(() => {
    this.marksVersion();
    return Math.max(0, this.roster().length - this.recordedRosterCount());
  });

  readonly hasInvalidRosterMarks = computed(() => {
    this.marksVersion();
    return this.roster().some((entry) => this.rowMarkError(entry) !== null);
  });

  readonly hasUnsavedMarkChanges = computed(() => {
    this.marksVersion();
    if (this.teacherPanelMode() !== 'edit' || this.selectedAssessment() === null) {
      return false;
    }
    return this.roster().some(
      (entry) =>
        entry.absentInput !== entry.initialAbsentInput
        || (!entry.absentInput && this.normalizeMarkInput(entry.markInput) !== entry.initialMarkInput)
        || entry.feedbackInput.trim() !== entry.initialFeedbackInput,
    );
  });

  selectedAssignmentKey = '';
  draft = this.emptyDraft();
  report = {
    school_id: null as number | null,
    academic_year_id: null as number | null,
    term_id: null as number | null,
    grade_level_id: null as number | null,
    section_id: null as number | null,
  };

  constructor() {
    this.refresh();
    this.loadReportOptions();
  }

  private lastReviewTrigger: HTMLElement | null = null;
  private lastReviewAssessmentId: number | null = null;

  @HostListener('window:beforeunload', ['$event'])
  handleBeforeUnload(event: BeforeUnloadEvent): void {
    if (this.hasUnsavedMarkChanges()) {
      event.preventDefault();
      event.returnValue = '';
    }
  }

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.isDirector() && this.selectedAssessment() !== null && this.activeDialog() === null) {
      this.closeDirectorReviewModal();
    }
  }

  toggleAssessmentForm(): void {
    if (this.showAssessmentForm()) {
      this.cancelEditDraft();
      return;
    }
    this.createError.set(null);
    this.createNotice.set(null);
    this.resetDraftForm();
    this.showAssessmentForm.set(true);
  }

  private loadReportOptions(): void {
    if (this.canReport()) {
      const firstSchoolId = this.reportSchools()[0]?.id ?? null;
      this.report.school_id = firstSchoolId;
      if (firstSchoolId !== null) {
        this.reportSchoolChanged(firstSchoolId);
      }
    }
  }

  reloadReportOptions(): void {
    const schoolId = this.report.school_id ?? this.reportSchools()[0]?.id ?? null;
    this.reportSchoolChanged(schoolId);
  }

  reportSchoolChanged(schoolId: number | null): void {
    this.report.school_id = schoolId;
    this.report.academic_year_id = null;
    this.report.term_id = null;
    this.report.grade_level_id = null;
    this.report.section_id = null;
    this.reportAcademicOptions.set(null);
    this.reportOptionsError.set(null);
    this.reportFilterVersion.update((v) => v + 1);
    if (schoolId === null) return;

    this.reportOptionsLoading.set(true);
    this.studentsApi.academicOptions(schoolId).subscribe({
      next: (response) => {
        if (this.report.school_id === schoolId) {
          this.reportAcademicOptions.set(response.data);
          const years = response.data.academic_years ?? [];
          const preferred = years.find((year) => year.is_current && year.status === 'active')
            ?? years.find((year) => year.is_current)
            ?? years[0]
            ?? null;
          this.report.academic_year_id = preferred?.id ?? null;
          this.reportFilterVersion.update((v) => v + 1);
        }
        this.reportOptionsLoading.set(false);
      },
      error: (error: unknown) => {
        this.reportOptionsLoading.set(false);
        this.reportOptionsError.set(this.extractErrorMessage(error, 'Report filter options could not be loaded.'));
      },
    });
  }

  reportYearChanged(): void {
    this.report.term_id = null;
    this.report.grade_level_id = null;
    this.report.section_id = null;
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.reportFilterVersion.update((v) => v + 1);
  }

  reportGradeChanged(): void {
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.reportFilterVersion.update((v) => v + 1);
    if (this.report.section_id !== null && !this.reportSections().some((section) => section.id === this.report.section_id)) {
      this.report.section_id = null;
      this.reportFilterVersion.update((v) => v + 1);
    }
  }

  selectedSchoolReportYear(): AcademicOptions['academic_years'][number] | undefined {
    return this.reportAcademicOptions()?.academic_years.find((year) => year.id === this.report.academic_year_id);
  }

  requestRefresh(): void {
    this.guardUnsavedChanges(() => this.refresh());
  }

  refresh(): void {
    this.error.set(null);
    this.busy.set(true);
    if (this.isTeacher()) {
      this.api.options().subscribe({
        next: (response) => {
          this.assignments.set(response.data.assignments);
          this.types.set(response.data.assessment_types);
          if (!this.selectedAssignmentKey && response.data.assignments[0]) {
            this.selectedAssignmentKey = this.key(response.data.assignments[0]);
            this.assignmentChanged();
          }
          this.loadAssessments();
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isDirector()) {
      let pending = 2;
      const done = (): void => { pending -= 1; if (pending === 0) this.busy.set(false); };
      this.api.reviewQueue().subscribe({ next: (response) => { this.reviewQueue.set(response.data); done(); }, error: (error: unknown) => this.fail(error) });
      this.api.reviewQueue('approved').subscribe({ next: (response) => { this.approvedQueue.set(response.data); done(); }, error: (error: unknown) => this.fail(error) });
    } else if (this.isParent()) {
      this.api.children().subscribe({
        next: (response) => {
          this.children.set(response.data);
          const preferredChildId = this.selectedChildId() ?? response.data[0]?.id ?? null;
          if (preferredChildId !== null) {
            this.loadChildResults(preferredChildId);
          } else {
            this.busy.set(false);
          }
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isStudent()) {
      this.api.myResults().subscribe({ next: (response) => { this.results.set(response.data); this.busy.set(false); }, error: (error: unknown) => this.fail(error) });
    } else {
      this.busy.set(false);
    }
  }

  selectedAssignment(): AssessmentAssignment | undefined {
    return this.assignments().find((item) => this.key(item) === this.selectedAssignmentKey);
  }

  availableFormTerms(): Array<{ id: number; name: string; sequence: number }> {
    const editingId = this.editingAssessmentId();
    if (editingId !== null) {
      const target = this.assessments().find((item) => item.id === editingId);
      const matched = target
        ? this.assignments().find((a) => a.section_id === target.section_id && a.subject_id === target.subject_id)
        : undefined;
      return matched?.terms ?? [];
    }
    return this.selectedAssignment()?.terms ?? [];
  }

  assignmentChanged(): void {
    this.draft.term_id = this.selectedAssignment()?.terms[0]?.id ?? null;
  }

  startEditDraft(assessment: AssessmentRecord): void {
    if (assessment.status !== 'draft') return;
    this.editingAssessmentId.set(assessment.id);
    this.editingScopeLabel.set(this.formatScope(assessment) + (assessment.academic_year ? ` (${assessment.academic_year})` : ''));
    this.createError.set(null);
    this.createNotice.set(null);
    this.showAssessmentForm.set(true);
    this.draft = {
      title: assessment.title,
      type: assessment.type,
      maximum_marks: Number(assessment.maximum_marks),
      assessment_date: assessment.assessment_date ?? this.localToday(),
      term_id: assessment.term?.id ?? null,
    };
  }

  cancelEditDraft(): void {
    this.editingAssessmentId.set(null);
    this.editingScopeLabel.set('');
    this.createError.set(null);
    this.showAssessmentForm.set(false);
    this.resetDraftForm();
  }

  saveAssessmentDraft(): void {
    const editingId = this.editingAssessmentId();
    if (editingId !== null) {
      this.updateDraftAssessment(editingId);
    } else {
      this.createAssessment();
    }
  }

  createAssessment(): void {
    const assignment = this.selectedAssignment();
    if (!assignment) return;

    const validationError = this.validateDraftForm();
    if (validationError) {
      this.setFeedback('create', validationError, null);
      return;
    }

    const maxMarks = Number(this.draft.maximum_marks);

    this.runFor('create', this.api.create({
      section_id: assignment.section_id,
      subject_id: assignment.subject_id,
      term_id: this.draft.term_id,
      title: this.draft.title.trim(),
      type: this.draft.type,
      maximum_marks: maxMarks,
      assessment_date: this.draft.assessment_date,
    }), 'Assessment draft created.', () => {
      this.showAssessmentForm.set(false);
      this.resetDraftForm();
      this.loadAssessments();
    });
  }

  private updateDraftAssessment(id: number): void {
    const validationError = this.validateDraftForm();
    if (validationError) {
      this.setFeedback('create', validationError, null);
      return;
    }

    const maxMarks = Number(this.draft.maximum_marks);

    this.runFor('create', this.api.update(id, {
      term_id: this.draft.term_id,
      title: this.draft.title.trim(),
      type: this.draft.type,
      maximum_marks: maxMarks,
      assessment_date: this.draft.assessment_date,
    }), 'Draft assessment updated.', () => {
      this.cancelEditDraft();
      this.loadAssessments();
    });
  }

  activate(item: AssessmentRecord): void {
    this.runFor('list', this.api.activate(item.id), 'Assessment opened for mark entry.', () => {
      if (this.editingAssessmentId() === item.id) {
        this.cancelEditDraft();
      }
      this.loadAssessments();
    });
  }

  confirmArchiveDraft(item: AssessmentRecord): void {
    this.activeDialog.set({
      eyebrow: 'Archive draft',
      title: `Archive draft “${item.title}”?`,
      message: 'This draft assessment will be removed from your active list.',
      confirmLabel: 'Archive draft',
      tone: 'danger',
    });
    this.pendingDialogAction = () => {
      this.runFor('list', this.api.delete(item.id), 'Draft assessment archived.', () => {
        this.closeDialog();
        if (this.editingAssessmentId() === item.id) {
          this.cancelEditDraft();
        }
        if (this.selectedAssessment()?.id === item.id) {
          this.closeRoster();
        }
        this.loadAssessments();
      }, () => this.closeDialog());
    };
  }

  confirmCloseAssessment(item: AssessmentRecord): void {
    this.activeDialog.set({
      eyebrow: 'Close assessment',
      title: `Close “${item.title}”?`,
      message: 'Closing marks the assessment as complete while preserving its submitted, approved, or published results.',
      confirmLabel: 'Close assessment',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.runFor('list', this.api.close(item.id), 'Assessment closed.', () => {
        this.closeDialog();
        this.loadAssessments();
      }, () => this.closeDialog());
    };
  }

  openRoster(item: AssessmentRecord): void {
    this.guardUnsavedChanges(() => this.loadRosterForAssessment(item));
  }

  private loadRosterForAssessment(item: AssessmentRecord): void {
    this.busy.set(true);
    this.rosterLoading.set(true);
    this.marksError.set(null);
    this.marksNotice.set(null);
    this.rosterSearch.set('');
    this.correctionMarkId.set(null);
    this.teacherPanelMode.set('edit');
    this.api.assessment(item.id).subscribe({
      next: (response) => {
        this.selectedAssessment.set(response.data);
        this.api.roster(item.id).subscribe({
          next: (rosterResponse) => {
            this.roster.set(
              rosterResponse.data.map((entry) => {
                const isAbsent = Boolean(entry.mark?.is_absent);
                const initialMark = !isAbsent && entry.mark && entry.mark.marks_obtained !== null
                  ? Number(entry.mark.marks_obtained)
                  : null;
                const initialFeedback = entry.mark?.feedback ?? '';
                return {
                  ...entry,
                  markInput: initialMark,
                  absentInput: isAbsent,
                  feedbackInput: initialFeedback,
                  initialMarkInput: this.normalizeMarkInput(initialMark),
                  initialAbsentInput: isAbsent,
                  initialFeedbackInput: initialFeedback.trim(),
                };
              }),
            );
            this.marksVersion.update((v) => v + 1);
            this.rosterLoading.set(false);
            this.busy.set(false);
          },
          error: (error: unknown) => {
            this.rosterLoading.set(false);
            this.failTarget('marks', error);
          },
        });
      },
      error: (error: unknown) => {
        this.rosterLoading.set(false);
        this.failTarget('list', error);
      },
    });
  }

  inspectTeacherAssessment(item: AssessmentRecord): void {
    this.guardUnsavedChanges(() => {
      this.busy.set(true);
      this.rosterLoading.set(true);
      this.marksError.set(null);
      this.marksNotice.set(null);
      this.correctionMarkId.set(null);
      this.roster.set([]);
      this.teacherPanelMode.set('view');
      this.api.assessment(item.id).subscribe({
        next: (response) => {
          this.selectedAssessment.set(response.data);
          this.rosterLoading.set(false);
          this.busy.set(false);
        },
        error: (error: unknown) => {
          this.rosterLoading.set(false);
          this.failTarget('list', error);
        },
      });
    });
  }

  toggleAbsent(entry: EditableRosterEntry, isAbsent: boolean): void {
    entry.absentInput = Boolean(isAbsent);
    if (entry.absentInput) {
      entry.markInput = null;
    }
    this.marksVersion.update((v) => v + 1);
  }

  markEdited(entry?: EditableRosterEntry): void {
    if (entry && this.isMarkEntered(entry.markInput) && entry.absentInput) {
      entry.absentInput = false;
    }
    this.marksVersion.update((v) => v + 1);
  }

  rowMarkError(entry: EditableRosterEntry): string | null {
    const selected = this.selectedAssessment();
    if (!selected || entry.absentInput || !this.isMarkEntered(entry.markInput)) {
      return null;
    }
    const parsed = Number(entry.markInput);
    const max = Number(selected.maximum_marks);
    if (!Number.isFinite(parsed)) {
      return 'Enter a valid numeric score.';
    }
    if (parsed < 0) {
      return 'Score cannot be negative.';
    }
    if (parsed > max) {
      return `Cannot exceed ${selected.maximum_marks}.`;
    }
    return null;
  }

  saveMarks(): void {
    const selected = this.selectedAssessment();
    if (!selected) return;

    const recordedEntries = this.roster().filter((entry) => entry.absentInput || this.isMarkEntered(entry.markInput));
    if (recordedEntries.length === 0) {
      const msg = 'Enter at least one student mark or record Absent before saving.';
      this.marksError.set(msg);
      this.error.set(msg);
      return;
    }

    const maxMarks = Number(selected.maximum_marks);
    const marks = recordedEntries.map((entry) => ({
      student_enrollment_id: entry.student_enrollment_id,
      marks_obtained: entry.absentInput ? null : Number(entry.markInput),
      is_absent: entry.absentInput,
      feedback: entry.feedbackInput.trim() || null,
    }));

    if (marks.some((entry) => !entry.is_absent && (entry.marks_obtained === null || !Number.isFinite(entry.marks_obtained) || entry.marks_obtained < 0 || entry.marks_obtained > maxMarks))) {
      const msg = 'Every entered mark must be numeric and between 0 and the maximum marks.';
      this.marksError.set(msg);
      this.error.set(msg);
      return;
    }

    this.runFor('marks', this.api.saveMarks(selected.id, marks), 'Draft marks saved.', () => {
      this.loadRosterForAssessment(selected);
      this.loadAssessmentsQuietly();
    });
  }

  submitMarks(): void {
    const selected = this.selectedAssessment();
    if (!selected) return;

    if (this.hasUnsavedMarkChanges()) {
      this.setFeedback('marks', 'Save your draft marks before submitting for Director review.', null);
      return;
    }
    if (this.missingRosterCount() > 0) {
      this.setFeedback('marks', 'Enter a mark or record Absent for every eligible student before submitting for review.', null);
      return;
    }

    this.activeDialog.set({
      eyebrow: 'Confirm submission',
      title: `Submit marks for “${selected.title}”?`,
      message: 'Submit all marks for Director review? Marks become read-only unless the Director returns them for revision.',
      confirmLabel: 'Submit for review',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.runFor('marks', this.api.submit(selected.id), 'Results submitted for review.', () => {
        this.closeDialog();
        this.closeRoster();
        this.listNotice.set('Results submitted for Director review.');
        this.loadAssessments();
      }, () => this.closeDialog());
    };
  }

  startCorrection(mark: AssessmentMark): void {
    if (!mark.id) return;
    this.correctionMarkId.set(mark.id);
    this.correctionRequestedMarks = mark.is_absent || mark.marks_obtained === null ? 0 : Number(mark.marks_obtained);
    this.correctionReason = '';
    this.marksError.set(null);
    this.marksNotice.set(null);
  }

  cancelCorrection(): void {
    this.correctionMarkId.set(null);
    this.correctionRequestedMarks = null;
    this.correctionReason = '';
  }

  submitCorrection(assessment: AssessmentRecord, mark: AssessmentMark): void {
    if (!mark.id) return;
    const requested = Number(this.correctionRequestedMarks);
    const max = Number(assessment.maximum_marks);
    const reason = this.correctionReason.trim();

    if (!Number.isFinite(requested) || requested < 0 || requested > max) {
      this.setFeedback('marks', `Requested mark must be between 0 and ${assessment.maximum_marks}.`, null);
      return;
    }
    if (reason.length < 10) {
      this.setFeedback('marks', 'Please enter a correction reason of at least 10 characters.', null);
      return;
    }

    this.runFor(
      'marks',
      this.api.requestCorrection(assessment.id, {
        assessment_mark_id: mark.id,
        requested_marks: requested,
        reason,
      }),
      'Mark correction request submitted for Director approval.',
      () => {
        this.cancelCorrection();
        this.inspectTeacherAssessment(assessment);
      },
    );
  }

  requestCloseRoster(): void {
    this.guardUnsavedChanges(() => this.closeRoster());
  }

  closeRoster(): void {
    this.selectedAssessment.set(null);
    this.roster.set([]);
    this.rosterSearch.set('');
    this.rosterLoading.set(false);
    this.correctionMarkId.set(null);
    this.marksError.set(null);
    this.marksNotice.set(null);
    this.marksVersion.update((v) => v + 1);
  }

  inspectReview(item: AssessmentRecord, event?: Event): void {
    this.lastReviewTrigger = (event?.currentTarget as HTMLElement | null) ?? null;
    this.lastReviewAssessmentId = item.id;
    this.reviewError.set(null);
    this.api.assessment(item.id).subscribe({
      next: (response) => {
        this.selectedAssessment.set(response.data);
        setTimeout(() => {
          document.getElementById('director-review-close-btn')?.focus();
        }, 0);
      },
      error: (error: unknown) => this.failTarget('review', error),
    });
  }

  onDirectorModalBackdropClick(event: MouseEvent): void {
    if (event.target === event.currentTarget && this.activeDialog() === null) {
      this.closeDirectorReviewModal();
    }
  }

  onDirectorModalKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab' || this.activeDialog() !== null) return;
    const modal = event.currentTarget as HTMLElement | null;
    if (!modal) return;
    const focusables = Array.from(
      modal.querySelectorAll<HTMLElement>(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ).filter((el) => el.offsetParent !== null || el.getClientRects().length > 0);
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  closeDirectorReviewModal(): void {
    const trigger = this.lastReviewTrigger;
    const fallbackId = this.lastReviewAssessmentId;
    this.lastReviewTrigger = null;
    this.lastReviewAssessmentId = null;
    this.closeRoster();
    setTimeout(() => {
      if (trigger?.isConnected) {
        trigger.focus();
      } else if (fallbackId !== null) {
        document.getElementById(`director-review-btn-${fallbackId}`)?.focus();
      }
    }, 0);
  }

  decide(item: AssessmentRecord, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject results' : 'Approve results',
      title: `${isReject ? 'Reject' : 'Approve'} results for “${item.title}”?`,
      message: isReject
        ? 'Enter a reason so the teacher knows what to correct before resubmitting.'
        : 'Approved results will move to the Ready to publish queue.',
      confirmLabel: isReject ? 'Reject results' : 'Approve results',
      tone: isReject ? 'danger' : 'primary',
      showNote: isReject,
      noteLabel: 'Reason for rejection',
      notePlaceholder: 'Explain why these results are being rejected',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (note) => {
      this.runFor('review', this.api.decide(item.id, decision, note ?? undefined), `Results ${decision}.`, () => {
        this.closeDialog();
        this.closeDirectorReviewModal();
        this.refresh();
      }, () => this.closeDialog());
    };
  }

  publish(item: AssessmentRecord): void {
    this.activeDialog.set({
      eyebrow: 'Confirm publication',
      title: `Publish results for “${item.title}”?`,
      message: 'Published results become visible to enrolled students, linked parents, and authorized school reports.',
      confirmLabel: 'Publish results',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.runFor('review', this.api.publish(item.id), 'Results published.', () => {
        this.closeDialog();
        this.refresh();
      }, () => this.closeDialog());
    };
  }

  confirmDialogAction(note: string | null): void {
    const action = this.pendingDialogAction;
    if (action) action(note);
  }

  closeDialog(): void {
    this.activeDialog.set(null);
    this.pendingDialogAction = null;
  }

  loadChildResults(id: number | null = this.selectedChildId()): void {
    this.transcript.set(null);
    if (!id) { this.results.set(null); return; }
    this.selectedChildId.set(id);
    this.busy.set(true);
    this.resultsError.set(null);
    this.api.results(id).subscribe({
      next: (response) => { this.results.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.failTarget('results', error),
    });
  }

  printTranscript(): void {
    const studentId = this.isParent() ? this.selectedChildId() : this.results()?.student.id;
    if (!studentId) return;
    this.busy.set(true);
    this.resultsError.set(null);
    this.api.transcript(studentId).subscribe({
      next: (response) => {
        this.transcript.set(response.data);
        this.busy.set(false);
        setTimeout(() => window.print(), 100);
      },
      error: (error: unknown) => this.failTarget('results', error),
    });
  }

  exportReport(): void {
    if (this.report.academic_year_id === null || (!this.isRecordOfficer() && !this.report.school_id)) {
      const msg = 'Choose an academic year for the class results export.';
      this.exportError.set(msg);
      this.error.set(msg);
      return;
    }
    this.busy.set(true);
    this.reportExporting.set(true);
    this.exportError.set(null);
    this.exportNotice.set(null);
    this.error.set(null);
    this.notice.set(null);
    this.api.exportClassResults({
      schoolId: this.isRecordOfficer() ? undefined : this.report.school_id,
      academicYearId: this.report.academic_year_id,
      termId: this.report.term_id,
      gradeLevelId: this.report.grade_level_id,
      sectionId: this.report.section_id,
    }).subscribe({
      next: (blob) => {
        void this.readBlobText(blob)
          .then((csvText) => {
            const nonEmptyLines = csvText.split(/\r?\n/).filter((line) => line.trim().length > 0);
            const dataRowCount = Math.max(0, nonEmptyLines.length - 1);
            this.busy.set(false);
            this.reportExporting.set(false);
            if (dataRowCount === 0) {
              const emptyMsg = 'No published assessment results matched the selected filters. Choose an academic year, grade level, section, or term with published results.';
              this.exportError.set(emptyMsg);
              this.error.set(emptyMsg);
              return;
            }
            this.downloadBlob(blob, 'ems-class-results.csv');
            const okMsg = `Class results CSV downloaded (${dataRowCount} row${dataRowCount === 1 ? '' : 's'}).`;
            this.exportNotice.set(okMsg);
            this.notice.set(okMsg);
          })
          .catch(() => {
            this.downloadBlob(blob, 'ems-class-results.csv');
            this.busy.set(false);
            this.reportExporting.set(false);
            this.exportNotice.set('Class results CSV downloaded.');
            this.notice.set('Class results CSV downloaded.');
          });
      },
      error: (error: unknown) => {
        this.reportExporting.set(false);
        this.failTarget('export', error);
      },
    });
  }

  canTeacherEditMarks(item: AssessmentRecord): boolean {
    const batchStatus = item.result_batch?.status ?? null;
    return item.status === 'open' && (batchStatus === null || batchStatus === 'draft' || batchStatus === 'rejected');
  }

  canTeacherClose(item: AssessmentRecord): boolean {
    const batchStatus = item.result_batch?.status ?? null;
    return item.status === 'open' && (batchStatus === 'submitted' || batchStatus === 'approved' || batchStatus === 'published');
  }

  canRequestCorrection(assessment: AssessmentRecord, mark: AssessmentMark): boolean {
    const batchStatus = assessment.result_batch?.status;
    if (!mark.id || (batchStatus !== 'approved' && batchStatus !== 'published')) {
      return false;
    }
    return !(mark.corrections ?? []).some((corr) => corr.status === 'pending');
  }

  isDeadlinePassed(item: AssessmentRecord): boolean {
    if (!item.submission_deadline) return false;
    const deadlineMs = Date.parse(item.submission_deadline);
    return Number.isFinite(deadlineMs) && deadlineMs < Date.now();
  }

  effectiveWorkflowState(item: AssessmentRecord): string {
    const batchStatus = item.result_batch?.status;
    if (batchStatus && batchStatus !== 'draft') {
      return batchStatus;
    }
    return item.status;
  }

  workflowLabel(item: AssessmentRecord): string {
    const state = this.effectiveWorkflowState(item);
    switch (state) {
      case 'draft': return 'Draft';
      case 'open': return 'Open';
      case 'submitted': return 'Submitted for review';
      case 'rejected': return 'Returned for revision';
      case 'approved': return 'Approved';
      case 'published': return 'Published';
      case 'closed': return 'Closed';
      default: return state;
    }
  }

  workflowTone(item: AssessmentRecord): string {
    const state = this.effectiveWorkflowState(item);
    if (state === 'published' || state === 'approved') return 'ok';
    if (state === 'submitted' || state === 'open') return 'info';
    if (state === 'rejected') return 'danger';
    return 'neutral';
  }

  formatScope(item: AssessmentRecord): string {
    const parts: string[] = [];
    if (item.school_class?.grade) parts.push(item.school_class.grade);
    const classSection = [item.school_class?.name, item.section?.name].filter(Boolean).join(' / ');
    if (classSection) parts.push(classSection);
    if (item.subject?.name) parts.push(item.subject.name);
    return parts.join(' · ') || 'Assessment';
  }

  formatStudentName(student: AssessmentMark['student']): string {
    return [student.first_name, student.middle_name, student.last_name].filter(Boolean).join(' ');
  }

  formatEventLabel(event: string): string {
    const labels: Record<string, string> = {
      assessment_created: 'Assessment draft created',
      assessment_updated: 'Draft assessment updated',
      assessment_archived: 'Draft assessment archived',
      assessment_activated: 'Opened for mark entry',
      assessment_closed: 'Assessment closed',
      results_revision_started: 'Revision started after return',
      results_submitted: 'Submitted for Director review',
      results_approved: 'Approved by Director',
      results_rejected: 'Returned by Director',
      results_published: 'Published to students & parents',
      mark_correction_requested: 'Mark correction requested',
      mark_correction_approved: 'Mark correction approved',
      mark_correction_rejected: 'Mark correction rejected',
    };
    return labels[event] ?? event.replace(/_/g, ' ');
  }

  progressPercent(graded: number, total: number): number {
    if (total <= 0) return 0;
    return Math.max(0, Math.min(100, Math.round((graded / total) * 100)));
  }

  private guardUnsavedChanges(onProceed: () => void): void {
    if (!this.hasUnsavedMarkChanges()) {
      onProceed();
      return;
    }
    this.activeDialog.set({
      eyebrow: 'Unsaved marks',
      title: 'Discard unsaved mark changes?',
      message: 'You have unsaved student marks or absent statuses. Save draft marks first, or discard them to continue.',
      confirmLabel: 'Discard changes',
      tone: 'danger',
    });
    this.pendingDialogAction = () => {
      this.closeDialog();
      onProceed();
    };
  }

  private validateDraftForm(): string | null {
    if (!this.draft.title.trim()) {
      return 'Enter an assessment title.';
    }
    if (!this.draft.type.trim()) {
      return 'Choose an assessment type.';
    }
    const maxMarks = Number(this.draft.maximum_marks);
    if (!Number.isFinite(maxMarks) || maxMarks <= 0) {
      return 'Maximum marks must be greater than zero.';
    }
    if (!this.draft.assessment_date) {
      return 'Choose an assessment date.';
    }
    if (this.availableFormTerms().length > 0 && this.draft.term_id === null) {
      return 'Choose a term for this assessment.';
    }
    return null;
  }

  private emptyDraft() {
    return {
      title: '',
      type: 'Quiz',
      maximum_marks: 100,
      assessment_date: this.localToday(),
      term_id: null as number | null,
    };
  }

  private resetDraftForm(): void {
    this.draft = {
      title: '',
      type: 'Quiz',
      maximum_marks: 100,
      assessment_date: this.localToday(),
      term_id: this.selectedAssignment()?.terms[0]?.id ?? null,
    };
  }

  private localToday(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  private isMarkEntered(value: number | string | null | undefined): boolean {
    return value !== null && value !== undefined && String(value).trim() !== '';
  }

  private normalizeMarkInput(value: number | string | null | undefined): string {
    if (!this.isMarkEntered(value)) return '';
    const num = Number(value);
    return Number.isFinite(num) ? num.toFixed(2) : String(value).trim();
  }

  private downloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  private loadAssessments(): void {
    this.api.assessments().subscribe({
      next: (response) => { this.assessments.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.failTarget('list', error),
    });
  }

  private loadAssessmentsQuietly(): void {
    this.api.assessments().subscribe({
      next: (response) => this.assessments.set(response.data),
      error: () => { /* keep existing list */ },
    });
  }

  private runFor<T>(
    target: 'create' | 'list' | 'marks' | 'review',
    request: import('rxjs').Observable<T>,
    message: string,
    after: () => void,
    onError?: () => void,
  ): void {
    this.busy.set(true);
    this.setFeedback(target, null, null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.setFeedback(target, null, message);
        after();
      },
      error: (error: unknown) => {
        onError?.();
        this.failTarget(target, error);
      },
    });
  }

  private setFeedback(target: 'create' | 'list' | 'marks' | 'review' | 'results' | 'export', err: string | null, ok: string | null): void {
    this.error.set(err);
    this.notice.set(ok);
    if (target === 'create') { this.createError.set(err); this.createNotice.set(ok); }
    else if (target === 'list') { this.listError.set(err); this.listNotice.set(ok); }
    else if (target === 'marks') { this.marksError.set(err); this.marksNotice.set(ok); }
    else if (target === 'review') { this.reviewError.set(err); this.reviewNotice.set(ok); }
    else if (target === 'results') { this.resultsError.set(err); }
    else if (target === 'export') { this.exportError.set(err); this.exportNotice.set(ok); }
  }

  private failTarget(target: 'create' | 'list' | 'marks' | 'review' | 'results' | 'export', error: unknown): void {
    this.busy.set(false);
    const response = error as HttpErrorResponse;
    if (typeof Blob !== 'undefined' && response?.error instanceof Blob) {
      void this.readBlobText(response.error)
        .then((raw) => {
          try {
            const parsed = JSON.parse(raw) as { errors?: Record<string, string[]>; message?: string };
            const errors = parsed.errors;
            const msg = errors ? Object.values(errors).flat().join(' ') : parsed.message ?? 'The request could not be completed.';
            this.setFeedback(target, msg, null);
          } catch {
            this.setFeedback(target, 'The request could not be completed.', null);
          }
        })
        .catch(() => {
          this.setFeedback(target, 'The request could not be completed.', null);
        });
      return;
    }
    this.setFeedback(target, this.extractErrorMessage(error, 'The request could not be completed.'), null);
  }

  private fail(error: unknown): void {
    this.failTarget(this.isDirector() ? 'review' : this.isTeacher() ? 'list' : 'results', error);
  }

  private readBlobText(blob: Blob): Promise<string> {
    if (typeof (blob as { text?: unknown }).text === 'function') {
      return blob.text();
    }
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
      reader.onerror = () => reject(reader.error);
      reader.readAsText(blob);
    });
  }

  private extractErrorMessage(error: unknown, fallback: string): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? fallback;
  }

  private key(item: AssessmentAssignment): string {
    return `${item.section_id}:${item.subject_id}`;
  }

  private hasRole(role: string): boolean {
    return this.user()?.roles.includes(role) ?? false;
  }

  subjectTone(subject: string | null | undefined): SubjectTone {
    return subjectToneFor(subject);
  }

  gradeTone(grade: string | null | undefined, percentage: number | null | undefined): 'a' | 'b' | 'c' | 'low' | 'neutral' {
    const normalized = (grade ?? '').trim().toUpperCase();
    if (normalized.startsWith('A')) return 'a';
    if (normalized.startsWith('B')) return 'b';
    if (normalized.startsWith('C')) return 'c';
    if (normalized.startsWith('D') || normalized.startsWith('F') || normalized.startsWith('E')) return 'low';
    if (percentage !== null && percentage !== undefined) {
      if (percentage >= 90) return 'a';
      if (percentage >= 80) return 'b';
      if (percentage >= 70) return 'c';
      return 'low';
    }
    return 'neutral';
  }

  clampPercent(percentage: number | null | undefined): number {
    if (percentage === null || percentage === undefined || !Number.isFinite(percentage)) return 0;
    return Math.max(0, Math.min(100, percentage));
  }

  asNumber(value: unknown): number | null {
    if (typeof value === 'number' && Number.isFinite(value)) return value;
    if (typeof value === 'string' && value.trim() !== '') {
      const parsed = Number(value);
      return Number.isFinite(parsed) ? parsed : null;
    }
    return null;
  }

  hasNumericTotal(overall: Record<string, unknown>): boolean {
    const max = this.asNumber(overall['maximum_marks']);
    return max !== null && max > 0;
  }

  hasConfiguredGrade(result: StudentResults): boolean {
    return result.grading_scale !== null || result.subject_results.some((item) => Boolean(item.grade));
  }

  readonlyCounts(assessment: AssessmentRecord): { entered: number; absent: number; missing: number; total: number } {
    if (assessment.progress) {
      const total = assessment.progress.total ?? 0;
      const entered = assessment.progress.entered
        ?? (assessment.marks?.filter((mark) => !mark.is_absent && mark.marks_obtained !== null).length ?? assessment.progress.graded ?? 0);
      const absent = assessment.progress.absent
        ?? (assessment.marks?.filter((mark) => mark.is_absent).length ?? 0);
      const missing = assessment.progress.missing ?? Math.max(0, total - entered - absent);
      return { entered, absent, missing, total };
    }
    const marks = assessment.marks ?? [];
    const absent = marks.filter((mark) => mark.is_absent).length;
    const entered = marks.filter((mark) => !mark.is_absent && mark.marks_obtained !== null).length;
    return { entered, absent, missing: 0, total: marks.length };
  }

  calculatePercent(earned: number | string | null | undefined, max: number | string | null | undefined): number | null {
    if (!this.isMarkEntered(earned) || !this.isMarkEntered(max)) return null;
    const earnedNum = Number(earned);
    const maxNum = Number(max);
    if (!Number.isFinite(earnedNum) || !Number.isFinite(maxNum) || earnedNum < 0 || maxNum <= 0) return null;

    const earnedHundredths = BigInt(Math.round(earnedNum * 100));
    const maxHundredths = BigInt(Math.round(maxNum * 100));
    if (maxHundredths <= 0n) return null;

    const roundedBasisPoints = (earnedHundredths * 10000n * 2n + maxHundredths) / (2n * maxHundredths);
    return Number(roundedBasisPoints) / 100;
  }

  formatPercent(percentage: number | null | undefined): string {
    if (percentage === null || percentage === undefined || !Number.isFinite(percentage)) return '—';
    return `${percentage.toFixed(2)}%`;
  }

  entryRowPercent(entry: EditableRosterEntry, maximumMarks: string): string {
    if (entry.absentInput || !this.isMarkEntered(entry.markInput)) return '—';
    return this.formatPercent(this.calculatePercent(entry.markInput, maximumMarks));
  }

  formatMarkPercent(
    serverPercentage: number | null | undefined,
    earned: number | string | null | undefined,
    maximumMarks: string,
    isAbsent: boolean | undefined,
  ): string {
    if (isAbsent) return '—';
    if (serverPercentage !== null && serverPercentage !== undefined && Number.isFinite(serverPercentage)) {
      return this.formatPercent(serverPercentage);
    }
    return this.formatPercent(this.calculatePercent(earned, maximumMarks));
  }

  formatRowPercent(
    earned: number | string | null | undefined,
    maximumMarks: string,
    isAbsent: boolean | undefined,
  ): string {
    if (isAbsent) return '—';
    return this.formatPercent(this.calculatePercent(earned, maximumMarks));
  }
}
