import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { SubjectTone, subjectToneFor } from '../../shared/subject-tone';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AcademicOptions } from '../students/student-api.service';
import { TimetableApiService, TimetablePayload, TimetableView } from './timetable-api.service';

const WEEKDAYS = [
  { value: 1, label: 'Monday' },
  { value: 2, label: 'Tuesday' },
  { value: 3, label: 'Wednesday' },
  { value: 4, label: 'Thursday' },
  { value: 5, label: 'Friday' },
  { value: 6, label: 'Saturday' },
];

interface PlannerTimeSlot {
  key: string;
  starts_at: string;
  ends_at: string;
}

@Component({
  selector: 'app-timetable-workspace',
  standalone: true,
  imports: [FormsModule, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header>
        <div>
          <p class="eyebrow">School operations</p>
          <h1>Timetable</h1>
          @if (isRecordOfficer() || (isDirector() && schools().length === 1)) {
            <p class="school-scope-label">Assigned school: <strong>{{ assignedSchool()?.name ?? 'Not assigned' }}</strong></p>
          }
        </div>
        <button type="button" class="secondary" (click)="refresh()">Refresh</button>
      </header>

      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>

      @if (isRecordOfficer()) {
        <section class="panel" id="timetable-entry-form">
            <h2>{{ editingId() ? 'Edit timetable entry' : 'Add timetable entry' }}</h2>
            @if (visibleFormError(); as bannerError) { <div class="notice error" role="alert">{{ bannerError }}</div> }
            @if (formNotice()) { <div class="notice success" role="status">{{ formNotice() }}</div> }
            @if (optionsLoading()) {
              <p class="loading" role="status">Loading school academic years, classes, subjects, and teachers…</p>
            } @else if (optionsError(); as optError) {
              <div class="notice error" role="alert">{{ optError }}</div>
              <p><button type="button" class="secondary" (click)="loadOptions()">Retry loading options</button></p>
            } @else if (options(); as setup) {
              <form class="form-grid" (ngSubmit)="save()">
                <label>Academic year
                  <select name="year" [ngModel]="draft.academic_year_id" (ngModelChange)="yearChanged($event)" [disabled]="!academicYears().length" required>
                    <option [ngValue]="null">Choose year</option>
                    @for (year of academicYears(); track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }
                  </select>
                </label>
                <label>Term
                  <select name="term" [ngModel]="draft.term_id" (ngModelChange)="termChanged($event)" [disabled]="!draft.academic_year_id">
                    <option [ngValue]="null">Whole year</option>
                    @for (term of draftTerms(); track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }
                  </select>
                  @if (termFieldError(); as termError) {
                    <small class="field-error" role="alert">{{ termError }}</small>
                  }
                </label>
                <label>Class and section
                  <select name="section" [ngModel]="draft.section_id" (ngModelChange)="sectionChanged($event)" [disabled]="!draft.academic_year_id || !availableSections().length" required>
                    <option [ngValue]="null">Choose class and section</option>
                    @for (sec of availableSections(); track sec.id) { <option [ngValue]="sec.id">{{ sec.label }}</option> }
                  </select>
                  @if (sectionFieldError(); as sectionError) {
                    <small class="field-error" role="alert">{{ sectionError }}</small>
                  }
                </label>
                <label>Subject
                  <select name="classSubject" [ngModel]="draft.class_subject_id" (ngModelChange)="classSubjectChanged($event)" [disabled]="!draft.section_id || !filteredClassSubjects().length" required>
                    <option [ngValue]="null">{{ draft.section_id ? 'Choose subject' : 'Select class and section first' }}</option>
                    @for (item of filteredClassSubjects(); track item.id) { <option [ngValue]="item.id">{{ item.subject.name }}</option> }
                  </select>
                  @if (subjectFieldError(); as subjectError) {
                    <small class="field-error" role="alert">{{ subjectError }}</small>
                  }
                </label>
                <label>Assigned teacher
                  <select name="teacherAssignment" [ngModel]="draft.teacher_assignment_id" (ngModelChange)="teacherAssignmentChanged($event)" [disabled]="!draft.class_subject_id || !activeTeacherAssignments().length" required>
                    <option [ngValue]="null">Choose teacher</option>
                    @for (assignment of activeTeacherAssignments(); track assignment.id) {
                      <option [ngValue]="assignment.id">
                        {{ assignment.teacher.first_name }} {{ assignment.teacher.last_name }} · {{ assignment.teacher.employee_number }}@if (teacherConflictFor(assignment.teacher_id); as busySlot) { (Busy {{ busySlot.starts_at }}–{{ busySlot.ends_at }} · {{ classSectionLabel(busySlot) }}) }
                      </option>
                    }
                  </select>
                  @if (teacherFieldError(); as teacherError) {
                    <small class="field-error" role="alert">{{ teacherError }}</small>
                  }
                </label>
                <label>Weekday
                  <select name="weekday" [ngModel]="draft.weekday" (ngModelChange)="weekdayChanged($event)" required>
                    @for (day of weekdays; track day.value) { <option [ngValue]="day.value">{{ day.label }}</option> }
                  </select>
                </label>
                <label>Period number<input type="number" name="period" min="1" max="20" [ngModel]="draft.period_number" (ngModelChange)="periodChanged($event)" required></label>
                <label>Starts at
                  <input type="time" name="starts_at" [ngModel]="draft.starts_at" (ngModelChange)="startsAtChanged($event)" required>
                  @if (timeFieldError(); as timeError) {
                    <small class="field-error" role="alert">{{ timeError }}</small>
                  }
                </label>
                <label>Ends at<input type="time" name="ends_at" [ngModel]="draft.ends_at" (ngModelChange)="endsAtChanged($event)" required></label>
                @if (!academicYears().length) {
                  <p class="empty wide">No academic years are configured for your assigned school yet.</p>
                } @else if (draft.academic_year_id !== null && !availableSections().length) {
                  <p class="empty wide">No classes or sections are configured for the selected academic year. Add classes and sections on the Classes page first.</p>
                } @else if (draft.section_id !== null && !filteredClassSubjects().length) {
                  <p class="empty wide">No subjects are assigned to the selected class and section yet. Assign subjects on the Classes page first.</p>
                } @else if (draft.class_subject_id !== null && !activeTeacherAssignments().length) {
                  <p class="empty wide">No active teacher is assigned to the selected subject in this section yet. Assign a teacher on the Classes page first.</p>
                }
                <div class="wide form-actions">
                  <button type="submit" [disabled]="busy() || !canSubmitDraft()">{{ editingId() ? 'Save changes' : 'Save draft' }}</button>
                  @if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit()">Cancel</button> }
                </div>
              </form>
            } @else {
              <p class="empty">No active school assignment is available to load timetable options.</p>
            }
          </section>
      }

      @if (isWeeklyPlannerView()) {
        <section class="panel" aria-labelledby="weekly-planner-heading">
          <div class="planner-header">
            <div>
              <p class="eyebrow">Approved class schedule</p>
              <h2 id="weekly-planner-heading">Weekly planner <small>{{ plannerEntries().length }}</small></h2>
              @if (plannerScopeSummary(); as scopeText) {
                <p class="school-scope-label">Active schedule scope: <strong>{{ scopeText }}</strong></p>
              }
            </div>
            <p class="help">Monday–Saturday approved classes · Times are shown along the right side.</p>
          </div>

          @if (isParent()) {
            <label class="planner-child-select">Linked child
              <select name="plannerChild" [ngModel]="selectedChildId()" (ngModelChange)="childChanged($event)" [disabled]="childrenLoading() || !children().length">
                @if (!children().length) { <option [ngValue]="null">No linked children</option> }
                @for (child of children(); track child.id) { <option [ngValue]="child.id">{{ child.first_name }} {{ child.last_name }} · {{ child.registration_number }}</option> }
              </select>
            </label>
            @if (childrenLoading()) { <p role="status">Loading linked children…</p> }
            @if (!childrenLoading() && !children().length) { <p class="empty">No student is linked to your parent account yet.</p> }
          }

          @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
          @if (busy()) { <p role="status">Loading timetable…</p> }

          @if (plannerSubjects().length) {
            <div class="planner-legend" aria-label="Subject color legend">
              @for (item of plannerSubjects(); track item.subject) {
                <span class="legend-chip" [attr.data-subject-tone]="item.tone">
                  <span class="legend-dot" aria-hidden="true"></span>
                  <span>{{ item.subject }}</span>
                </span>
              }
            </div>
          }

          @if (!plannerEntries().length && !busy() && (!isParent() || children().length)) {
            <p class="empty">No approved timetable entries are available for {{ isParent() ? 'the selected child’s' : 'your' }} current active enrollment yet.</p>
          } @else if (plannerTimeSlots().length) {
            <div class="planner-scroll">
              <div class="planner-grid" role="table" aria-label="Weekly timetable grid">
                @for (day of weekdays; track day.value) {
                  <div class="planner-day-head" role="columnheader">{{ day.label }}</div>
                }
                <div class="planner-time-head" role="columnheader">Time</div>

                @for (slot of plannerTimeSlots(); track slot.key) {
                  @for (day of weekdays; track day.value) {
                    @let cellEntries = entriesForCell(day.value, slot.key);
                    <div class="planner-cell" [class.is-empty]="!cellEntries.length" role="cell">
                      @for (entry of cellEntries; track entry.id) {
                        <article class="planner-card" [attr.data-subject-tone]="subjectTone(entry.subject)">
                          <strong class="planner-card-subject">{{ entry.subject }}</strong>
                          <span class="planner-card-time">{{ entry.starts_at }}–{{ entry.ends_at }}</span>
                          @if (entry.term) {
                            <span class="planner-card-teacher">{{ entry.term }}</span>
                          }
                          @if (entry.teacher?.name) {
                            <span class="planner-card-teacher">{{ entry.teacher.name }}</span>
                          }
                        </article>
                      }
                    </div>
                  }
                  <div class="planner-time-cell" role="rowheader">
                    <span class="planner-time-start">{{ slot.starts_at }}</span>
                    <span class="planner-time-end">{{ slot.ends_at }}</span>
                  </div>
                }
              </div>
            </div>

            <div class="planner-mobile" aria-label="Weekly timetable agenda">
              @for (day of weekdays; track day.value) {
                @let dayEntries = entriesForDay(day.value);
                <section class="planner-mobile-day">
                  <h3>{{ day.label }}</h3>
                  @if (!dayEntries.length) {
                    <p class="help">No scheduled classes.</p>
                  } @else {
                    <div class="planner-mobile-list">
                      @for (entry of dayEntries; track entry.id) {
                        <article class="planner-card planner-mobile-card" [attr.data-subject-tone]="subjectTone(entry.subject)">
                          <div class="planner-mobile-card-main">
                            <strong class="planner-card-subject">{{ entry.subject }}</strong>
                            @if (entry.term) {
                              <span class="planner-card-teacher">{{ entry.term }}</span>
                            }
                            @if (entry.teacher?.name) {
                              <span class="planner-card-teacher">{{ entry.teacher.name }}</span>
                            }
                          </div>
                          <span class="planner-mobile-card-time">{{ entry.starts_at }}–{{ entry.ends_at }}</span>
                        </article>
                      }
                    </div>
                  }
                </section>
              }
            </div>
          }
        </section>
      } @else {
        <section class="panel" id="authorized-schedule-panel">
          <div class="panel-heading schedule-panel-header">
            <div>
              <p class="eyebrow">Authorized schedule</p>
              <h2>Weekly entries <small>{{ entries().length }}</small></h2>
            </div>
            @if (isManager()) {
              <div class="schedule-filters" role="group" aria-label="Filter weekly entries">
                @if (isDirector() && !isRecordOfficer() && schools().length > 1) {
                  <label>School
                    <select name="school" [ngModel]="schoolId" (ngModelChange)="schoolChanged($event)">
                      <option [ngValue]="null">Choose school</option>
                      @for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }
                    </select>
                  </label>
                }
                <label>Academic year
                  <select name="filterYear" [(ngModel)]="academicYearId" (ngModelChange)="load()" [disabled]="optionsLoading() || !academicYears().length">
                    <option [ngValue]="null">All years</option>
                    @for (year of academicYears(); track year.id) { <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option> }
                  </select>
                </label>
                <label>Weekday
                  <select name="filterDay" [(ngModel)]="weekdayFilter" (ngModelChange)="load()">
                    <option [ngValue]="null">All days</option>
                    @for (day of weekdays; track day.value) { <option [ngValue]="day.value">{{ day.label }}</option> }
                  </select>
                </label>
              </div>
            }
          </div>
          @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
          @if (notice()) { <div class="notice success" role="status">{{ notice() }}</div> }
          @if (busy()) { <p role="status">Loading timetable…</p> }
          @if (isManager()) { <p class="help">Draft and pending entries are visible only to Record Officers and Directors. Entries appear to Teachers, Students, and Parents after Director approval.</p> }
          @if (!entries().length && !busy()) { <p class="empty">No timetable entries are available for this view.</p> }
          <div class="table-wrap"><table><thead><tr><th>Day / Period</th><th>Time</th><th>Year / Term</th><th>Grade / Class</th><th>Section</th><th>Subject</th><th>Teacher</th><th>Status</th><th>Actions</th></tr></thead><tbody>
            @for (entry of entries(); track entry.id) { <tr><td>{{ dayName(entry.weekday) }} · {{ entry.period_number }}</td><td>{{ entry.starts_at }}–{{ entry.ends_at }}</td><td>{{ entry.academic_year }} / {{ entry.term ?? 'Whole year' }}</td><td>{{ entry.grade }} / {{ entry.school_class }}</td><td>{{ entry.section }}</td><td>{{ entry.subject }}</td><td>{{ entry.teacher.name }}</td><td><span class="badge" [attr.data-tone]="entry.status === 'approved' ? 'ok' : entry.status === 'rejected' ? 'bad' : entry.status === 'pending' ? 'warn' : ''">{{ entry.status }}</span>@if (entry.review_note) { <small>{{ entry.review_note }}</small> }</td><td>
              @if (isRecordOfficer() && ['draft', 'rejected'].includes(entry.status)) { <div class="table-actions"><button type="button" class="secondary" (click)="edit(entry)">Edit</button><button type="button" (click)="submit(entry)">Submit</button></div> }
              @else if (isDirector() && entry.status === 'pending') { <div class="table-actions"><button type="button" (click)="review(entry, 'approved')">Approve</button><button type="button" class="danger" (click)="review(entry, 'rejected')">Reject</button></div> }
              @else { <span>—</span> }
            </td></tr> }
          </tbody></table></div>
        </section>
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './timetable-workspace.component.scss'],
})
export class TimetableWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly api = inject(TimetableApiService);
  private readonly assessmentApi = inject(AssessmentApiService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly assignedSchool = computed(() => this.schools()[0] ?? null);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly isManager = computed(() => this.isRecordOfficer() || this.isDirector());
  readonly isWeeklyPlannerView = computed(() => (this.isStudent() || this.isParent()) && !this.isManager());
  readonly entries = signal<TimetableView[]>([]);
  private readonly allKnownEntries = signal<TimetableView[]>([]);
  private loadedUnfilteredConflictPool = false;
  readonly plannerEntries = computed(() => this.entries().filter((entry) => entry.weekday >= 1 && entry.weekday <= 6));
  readonly plannerTimeSlots = computed<PlannerTimeSlot[]>(() => {
    const byKey = new Map<string, PlannerTimeSlot>();
    for (const entry of this.plannerEntries()) {
      const key = `${entry.starts_at}-${entry.ends_at}`;
      if (!byKey.has(key)) {
        byKey.set(key, { key, starts_at: entry.starts_at, ends_at: entry.ends_at });
      }
    }
    return [...byKey.values()].sort((a, b) => a.starts_at.localeCompare(b.starts_at) || a.ends_at.localeCompare(b.ends_at));
  });
  readonly plannerSubjects = computed<Array<{ subject: string; tone: SubjectTone }>>(() => {
    const unique = [...new Set(this.plannerEntries().map((entry) => entry.subject).filter(Boolean))]
      .sort((a, b) => a.localeCompare(b));
    return unique.map((subject) => ({
      subject,
      tone: subjectToneFor(subject),
    }));
  });
  readonly plannerScopeSummary = computed<string | null>(() => {
    const labels = [...new Set(
      this.plannerEntries()
        .map((entry) => [entry.academic_year, this.classSectionLabel(entry)].filter(Boolean).join(' · '))
        .filter(Boolean),
    )];
    return labels.length ? labels.join(' | ') : null;
  });
  readonly options = signal<AcademicOptions | null>(null);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly editingId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly formError = signal<string | null>(null);
  readonly fieldErrors = signal<Record<string, string>>({});
  readonly formNotice = signal<string | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
  readonly children = signal<Array<{ id: number; registration_number: string; first_name: string; last_name: string }>>([]);
  readonly childrenLoading = signal(false);
  readonly selectedChildId = signal<number | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;
  private readonly draftRevision = signal(0);
  readonly weekdays = WEEKDAYS;
  schoolId: number | null = this.schools()[0]?.id ?? null;
  academicYearId: number | null = null;
  weekdayFilter: number | null = null;
  draft = this.emptyDraft();

  readonly academicYears = computed(() => this.options()?.academic_years ?? []);
  readonly selectedYear = computed(() => {
    this.draftRevision();
    const yearId = this.draft.academic_year_id;
    if (yearId === null) return undefined;
    return this.academicYears().find((year) => Number(year.id) === Number(yearId));
  });
  readonly draftTerms = computed(() => this.selectedYear()?.terms ?? []);
  readonly availableSections = computed<Array<{ id: number; school_class_id: number; label: string }>>(() => {
    this.draftRevision();
    const setup = this.options();
    const yearId = this.draft.academic_year_id;
    if (!setup || yearId === null) return [];
    const classes = [...(setup.classes ?? [])]
      .filter((schoolClass) => Number(schoolClass.academic_year_id) === Number(yearId))
      .sort((a, b) => (a.grade_level?.sequence ?? 0) - (b.grade_level?.sequence ?? 0) || a.name.localeCompare(b.name));
    const list: Array<{ id: number; school_class_id: number; label: string }> = [];
    for (const schoolClass of classes) {
      const base = [schoolClass.grade_level?.name, schoolClass.name].filter(Boolean).join(' · ');
      const sections = [...(schoolClass.sections ?? [])].sort((a, b) => a.name.localeCompare(b.name));
      for (const section of sections) {
        const studentCountSuffix = typeof section.active_students_count === 'number'
          ? ` (${section.active_students_count} active ${section.active_students_count === 1 ? 'student' : 'students'})`
          : '';
        const label = [base, section.name ? `Section ${section.name}${studentCountSuffix}` : null].filter(Boolean).join(' · ');
        list.push({ id: Number(section.id), school_class_id: Number(schoolClass.id), label });
      }
    }
    return list;
  });
  readonly filteredClassSubjects = computed<AcademicOptions['class_subjects']>(() => {
    this.draftRevision();
    const setup = this.options();
    const sectionId = this.draft.section_id;
    if (!setup || this.draft.academic_year_id === null || sectionId === null) return [];
    return [...(setup.class_subjects ?? [])]
      .filter((item) => Number(item.section_id) === Number(sectionId))
      .sort((a, b) => (a.subject?.name ?? '').localeCompare(b.subject?.name ?? ''));
  });
  readonly selectedSubject = computed(() => {
    this.draftRevision();
    const setup = this.options();
    const classSubjectId = this.draft.class_subject_id;
    if (!setup || classSubjectId === null) return undefined;
    return this.filteredClassSubjects().find((item) => Number(item.id) === Number(classSubjectId))
      ?? (setup.class_subjects ?? []).find((item) => Number(item.id) === Number(classSubjectId));
  });
  readonly activeTeacherAssignments = computed(() => {
    this.draftRevision();
    return (this.selectedSubject()?.teacher_assignments ?? []).filter((assignment) => assignment.teacher?.status === 'active');
  });
  readonly timeOrderError = computed<string | null>(() => {
    this.draftRevision();
    const startMin = this.parseMinutes(this.draft.starts_at);
    const endMin = this.parseMinutes(this.draft.ends_at);
    if (startMin === null || endMin === null) {
      return null;
    }
    return endMin <= startMin ? 'End time must be after start time.' : null;
  });
  readonly sectionConflictEntry = computed<TimetableView | null>(() => {
    this.draftRevision();
    if (!this.hasCompleteConflictSelection()) {
      return null;
    }

    const sectionId = Number(this.draft.section_id);
    for (const entry of this.conflictPool()) {
      if (Number(entry.section_id) === sectionId && this.matchesConflictScope(entry)) {
        return entry;
      }
    }

    return null;
  });
  readonly sectionConflictMessage = computed<string | null>(() => {
    this.draftRevision();
    const entry = this.sectionConflictEntry();
    if (!entry) {
      return null;
    }

    const sectionLabel = this.classSectionLabel(entry) || 'this section';
    const teacherContext = entry.teacher?.name ? ` with ${entry.teacher.name}` : '';
    return `Cannot save: ${sectionLabel} already has ${entry.subject}${teacherContext} scheduled on ${this.dayName(this.draft.weekday)} (${this.formatClockTime(entry.starts_at)}–${this.formatClockTime(entry.ends_at)}).`;
  });
  readonly teacherConflictMessage = computed<string | null>(() => {
    this.draftRevision();
    if (!this.hasCompleteConflictSelection()) {
      return null;
    }
    const selectedTeacherAssignment = this.activeTeacherAssignments().find((a) => Number(a.id) === Number(this.draft.teacher_assignment_id));
    if (!selectedTeacherAssignment) {
      return null;
    }
    const conflict = this.teacherConflictFor(selectedTeacherAssignment.teacher_id);
    if (!conflict) {
      return null;
    }
    const sectionConflict = this.sectionConflictEntry();
    if (sectionConflict && Number(sectionConflict.id) === Number(conflict.id)) {
      return null;
    }
    const classSection = this.classSectionLabel(conflict);
    const classContext = classSection ? ` (${classSection})` : '';
    return `Cannot save: ${conflict.teacher.name} is already scheduled to teach ${conflict.subject}${classContext} on ${this.dayName(this.draft.weekday)} (${this.formatClockTime(conflict.starts_at)}–${this.formatClockTime(conflict.ends_at)}).`;
  });
  readonly draftConflict = computed<string | null>(() => this.sectionConflictMessage() ?? this.teacherConflictMessage());
  readonly termFieldError = computed<string | null>(() => this.fieldErrors()['term_id'] ?? null);
  readonly sectionFieldError = computed<string | null>(() => this.fieldErrors()['section_id'] ?? null);
  readonly subjectFieldError = computed<string | null>(() => this.fieldErrors()['class_subject_id'] ?? null);
  readonly teacherFieldError = computed<string | null>(() => this.teacherConflictMessage() ?? this.fieldErrors()['teacher_assignment_id'] ?? null);
  readonly timeFieldError = computed<string | null>(() => {
    const orderError = this.timeOrderError();
    if (orderError) return orderError;
    const localTime = this.sectionConflictMessage();
    if (localTime) return localTime;
    const serverStart = this.fieldErrors()['starts_at'] ?? this.fieldErrors()['ends_at'] ?? null;
    if (serverStart && serverStart !== this.teacherFieldError()) {
      return serverStart;
    }
    return null;
  });
  readonly visibleFormError = computed<string | null>(() => {
    const err = this.formError();
    if (!err) return null;
    const inlineShown = [
      this.termFieldError(),
      this.sectionFieldError(),
      this.subjectFieldError(),
      this.teacherFieldError(),
      this.timeFieldError(),
    ].filter((msg): msg is string => Boolean(msg));
    return inlineShown.includes(err) ? null : err;
  });

  teacherConflictFor(teacherId: number): TimetableView | null {
    this.draftRevision();
    if (!this.hasReadyConflictInputs()) {
      return null;
    }

    for (const entry of this.conflictPool()) {
      if (Number(entry.teacher?.id) === Number(teacherId) && this.matchesConflictScope(entry)) {
        return entry;
      }
    }

    return null;
  }

  private hasReadyConflictInputs(): boolean {
    const startMin = this.parseMinutes(this.draft.starts_at);
    const endMin = this.parseMinutes(this.draft.ends_at);
    const weekday = Number(this.draft.weekday);

    return this.draft.academic_year_id !== null
      && this.draft.section_id !== null
      && this.draft.class_subject_id !== null
      && Number.isInteger(weekday)
      && weekday >= 1
      && weekday <= 6
      && startMin !== null
      && endMin !== null
      && endMin > startMin;
  }

  private hasCompleteConflictSelection(): boolean {
    return this.hasReadyConflictInputs() && this.draft.teacher_assignment_id !== null;
  }

  private matchesConflictScope(entry: TimetableView): boolean {
    const draftStart = this.parseMinutes(this.draft.starts_at);
    const draftEnd = this.parseMinutes(this.draft.ends_at);
    const entryStart = this.parseMinutes(entry.starts_at);
    const entryEnd = this.parseMinutes(entry.ends_at);
    if (draftStart === null || draftEnd === null || entryStart === null || entryEnd === null) {
      return false;
    }

    const currentId = this.editingId();
    if (currentId !== null && Number(entry.id) === Number(currentId)) return false;

    // Only draft, pending, and approved entries reserve time slots; rejected entries do not.
    if (entry.status !== 'draft' && entry.status !== 'pending' && entry.status !== 'approved') return false;

    const activeSchoolId = this.isRecordOfficer() ? (this.assignedSchool()?.id ?? null) : (this.schoolId ?? null);
    if (activeSchoolId !== null && entry.school_id !== undefined && Number(entry.school_id) !== Number(activeSchoolId)) {
      return false;
    }

    if (Number(entry.academic_year_id) !== Number(this.draft.academic_year_id)) return false;
    if (Number(entry.weekday) !== Number(this.draft.weekday)) return false;

    const draftTermId = this.draft.term_id;
    const termsOverlap = draftTermId === null || entry.term_id === null || Number(entry.term_id) === Number(draftTermId);
    if (!termsOverlap) return false;

    return entryStart < draftEnd && entryEnd > draftStart;
  }

  private parseMinutes(value: string | null | undefined): number | null {
    if (!value) return null;
    const match = /^(\d{1,2}):(\d{2})(?::\d{2})?$/.exec(value.trim());
    if (!match) return null;
    const hours = Number(match[1]);
    const minutes = Number(match[2]);
    if (!Number.isInteger(hours) || !Number.isInteger(minutes) || hours < 0 || hours > 23 || minutes < 0 || minutes > 59) {
      return null;
    }
    return hours * 60 + minutes;
  }

  private formatClockTime(value: string | null | undefined): string {
    const mins = this.parseMinutes(value);
    if (mins === null) return String(value ?? '');
    const hh = String(Math.floor(mins / 60)).padStart(2, '0');
    const mm = String(mins % 60).padStart(2, '0');
    return `${hh}:${mm}`;
  }

  private conflictPool(): TimetableView[] {
    return this.allKnownEntries().length ? this.allKnownEntries() : this.entries();
  }

  constructor() {
    if (this.isRecordOfficer() || (this.isDirector() && this.schools().length === 1)) {
      this.schoolChanged();
    } else if (this.isParent() && !this.isManager()) {
      this.loadChildren();
    } else {
      this.load();
    }
  }

  refresh(): void {
    if (this.isParent() && !this.isManager()) {
      this.loadChildren();
      return;
    }
    this.load();
    if (this.isManager() && (this.academicYearId !== null || this.weekdayFilter !== null)) {
      this.refreshConflictPool();
    }
    if (this.isRecordOfficer() || (this.isDirector() && this.schoolId !== null)) {
      this.loadOptions();
    }
  }

  loadChildren(): void {
    this.childrenLoading.set(true);
    this.error.set(null);
    this.assessmentApi.children().subscribe({
      next: (response) => {
        this.children.set(response.data);
        this.childrenLoading.set(false);
        const current = this.selectedChildId();
        const keep = current !== null && response.data.some((child) => child.id === current);
        this.selectedChildId.set(keep ? current : (response.data[0]?.id ?? null));
        if (this.selectedChildId() !== null) {
          this.load();
        } else {
          this.entries.set([]);
        }
      },
      error: (error: unknown) => {
        this.childrenLoading.set(false);
        this.fail(error);
      },
    });
  }

  childChanged(childId: number | null): void {
    this.selectedChildId.set(childId);
    if (childId === null) {
      this.entries.set([]);
      return;
    }
    this.load();
  }

  load(): void {
    this.busy.set(true);
    this.error.set(null);
    const hasFilter = this.academicYearId !== null || this.weekdayFilter !== null;
    this.api.index({
      school_id: this.isRecordOfficer() ? undefined : (this.isDirector() ? this.schoolId ?? undefined : undefined),
      academic_year_id: this.academicYearId ?? undefined,
      weekday: this.weekdayFilter ?? undefined,
      student_id: this.isParent() && !this.isManager() ? this.selectedChildId() ?? undefined : undefined,
      per_page: 100,
    }).subscribe({
      next: (response) => {
        this.entries.set(response.data);
        if (!hasFilter) {
          this.allKnownEntries.set(response.data);
          this.loadedUnfilteredConflictPool = true;
        } else {
          if (response.data.length) {
            this.mergeKnownEntries(response.data);
          }
          if (this.isManager() && !this.loadedUnfilteredConflictPool) {
            this.refreshConflictPool();
          }
        }
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  private refreshConflictPool(): void {
    this.api.index({
      school_id: this.isRecordOfficer() ? undefined : (this.isDirector() ? this.schoolId ?? undefined : undefined),
      per_page: 100,
    }).subscribe({
      next: (response) => {
        this.allKnownEntries.set(response.data);
        this.loadedUnfilteredConflictPool = true;
      },
      error: () => { /* keep existing cached conflict pool */ },
    });
  }

  schoolChanged(nextSchoolId: number | null = this.schoolId): void {
    this.schoolId = nextSchoolId;
    this.loadedUnfilteredConflictPool = false;
    this.options.set(null);
    this.optionsError.set(null);
    this.formError.set(null);
    this.formNotice.set(null);
    this.academicYearId = null;
    this.draft = this.emptyDraft();
    this.draftRevision.update((value) => value + 1);
    this.loadOptions();
    this.load();
  }

  loadOptions(): void {
    const isOfficer = this.isRecordOfficer();
    if (!isOfficer && !this.schoolId) {
      this.options.set(null);
      return;
    }

    this.optionsLoading.set(true);
    this.optionsError.set(null);
    this.api.options(isOfficer ? undefined : this.schoolId).subscribe({
      next: (response) => {
        this.options.set(response.data);
        this.optionsLoading.set(false);
        this.applyLoadedOptions(response.data);
      },
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.extractErrorMessage(error, 'Timetable school options could not be loaded.'));
      },
    });
  }

  save(): void {
    const subject = this.selectedSubject();
    if (!this.draft.academic_year_id || !this.draft.section_id || !subject || !this.draft.teacher_assignment_id) {
      this.formError.set('Choose an academic year, class and section, subject, and assigned teacher.');
      return;
    }
    if (!this.isRecordOfficer() && !this.schoolId) return;

    const localConflict = this.draftConflict();
    if (localConflict) {
      this.formError.set(localConflict);
      return;
    }

    const payload: TimetablePayload = {
      ...(this.isRecordOfficer() ? {} : { school_id: this.schoolId as number }),
      academic_year_id: this.draft.academic_year_id,
      term_id: this.draft.term_id,
      section_id: Number(this.draft.section_id),
      class_subject_id: subject.id,
      teacher_assignment_id: this.draft.teacher_assignment_id,
      weekday: this.draft.weekday,
      period_number: this.draft.period_number,
      starts_at: this.draft.starts_at,
      ends_at: this.draft.ends_at,
    };
    const id = this.editingId();
    this.busy.set(true);
    this.formError.set(null);
    this.fieldErrors.set({});
    this.formNotice.set(null);
    const request = id ? this.api.update(id, payload) : this.api.create(payload);
    request.subscribe({
      next: (response) => {
        this.busy.set(false);
        if (response?.data?.id) {
          this.mergeKnownEntries([response.data]);
        }
        this.formNotice.set(
          id
            ? 'Timetable entry updated.'
            : 'Timetable draft created. Submit it from Weekly entries and have a Director approve it before teachers, students, and parents can see it.',
        );
        this.cancelEdit(false);
        this.load();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.fieldErrors.set(this.extractFieldErrors(error));
        this.formError.set(this.extractErrorMessage(error, 'The timetable entry could not be saved.'));
      },
    });
  }

  edit(entry: TimetableView): void {
    this.editingId.set(entry.id);
    this.formError.set(null);
    this.fieldErrors.set({});
    this.formNotice.set(entry.weekday === 7 ? 'Sunday is no longer selectable; choose Monday–Saturday before saving.' : null);
    this.draft = {
      academic_year_id: entry.academic_year_id,
      term_id: entry.term_id,
      section_id: entry.section_id,
      class_subject_id: entry.class_subject_id,
      teacher_assignment_id: entry.teacher_assignment_id,
      weekday: entry.weekday >= 1 && entry.weekday <= 6 ? entry.weekday : 1,
      period_number: entry.period_number,
      starts_at: entry.starts_at,
      ends_at: entry.ends_at,
    };
    this.draftRevision.update((value) => value + 1);
  }

  cancelEdit(clearMessages = true): void {
    this.editingId.set(null);
    if (clearMessages) {
      this.formError.set(null);
      this.fieldErrors.set({});
      this.formNotice.set(null);
    }
    this.draft = this.emptyDraft();
    const setup = this.options();
    if (setup) this.applyLoadedOptions(setup);
    else this.draftRevision.update((value) => value + 1);
  }

  submit(entry: TimetableView): void {
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm submission',
      title: 'Submit timetable entry for review?',
      message: `Submit ${entry.subject} (${this.dayName(entry.weekday)} ${entry.starts_at}–${entry.ends_at}) for Director approval?`,
      confirmLabel: 'Submit for review',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.error.set(null);
      this.notice.set(null);
      this.api.submit(entry.id).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.notice.set('Timetable submitted for review.');
          this.load();
        },
        error: (error: unknown) => {
          this.busy.set(false);
          const response = error as HttpErrorResponse;
          const errors = response?.error?.errors as Record<string, string[]> | undefined;
          const message = errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? 'The timetable request could not be completed.';
          this.dialogError.set(message);
          this.error.set(message);
        },
      });
    };
  }

  review(entry: TimetableView, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject timetable entry' : 'Approve timetable entry',
      title: `${isReject ? 'Reject' : 'Approve'} ${entry.subject}?`,
      message: isReject
        ? 'Provide a reason so the Record Officer can adjust this slot.'
        : 'Once approved, this slot will become visible to assigned teachers, students, and linked parents.',
      confirmLabel: isReject ? 'Reject entry' : 'Approve entry',
      tone: isReject ? 'danger' : 'primary',
      showNote: true,
      noteLabel: isReject ? 'Reason for rejection' : 'Review note (optional)',
      notePlaceholder: isReject ? 'Explain why this timetable slot is rejected' : 'Optional review note',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (note) => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.error.set(null);
      this.notice.set(null);
      this.api.review(entry.id, decision, note).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.notice.set(`Timetable ${decision}.`);
          this.load();
        },
        error: (error: unknown) => {
          this.busy.set(false);
          const response = error as HttpErrorResponse;
          const errors = response?.error?.errors as Record<string, string[]> | undefined;
          const message = errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? 'The timetable request could not be completed.';
          this.dialogError.set(message);
          this.error.set(message);
        },
      });
    };
  }

  confirmDialogAction(note: string | null): void {
    const action = this.pendingDialogAction;
    if (action) action(note);
  }

  closeDialog(): void {
    this.activeDialog.set(null);
    this.dialogError.set(null);
    this.pendingDialogAction = null;
  }

  classLabel(setup: AcademicOptions, classId: number): string {
    const schoolClass = setup.classes.find((item) => Number(item.id) === Number(classId));
    return schoolClass ? `${schoolClass.grade_level.name} · ${schoolClass.name}` : 'Class';
  }

  sectionChanged(sectionId: number | null = this.draft.section_id): void {
    this.draft.section_id = sectionId;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
    const validSubjects = this.filteredClassSubjects();
    if (!validSubjects.some((item) => Number(item.id) === Number(this.draft.class_subject_id))) {
      this.draft.class_subject_id = null;
      this.draft.teacher_assignment_id = null;
    }
    this.draftRevision.update((value) => value + 1);
  }

  classSubjectChanged(classSubjectId: number | null = this.draft.class_subject_id): void {
    this.draft.class_subject_id = classSubjectId;
    if (classSubjectId !== null) {
      const matched = (this.options()?.class_subjects ?? []).find((item) => Number(item.id) === Number(classSubjectId));
      if (matched) {
        this.draft.section_id = Number(matched.section_id);
      }
    }
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
    const active = this.activeTeacherAssignments();
    const preferred = active.find((assignment) => this.teacherConflictFor(assignment.teacher_id) === null) ?? active[0] ?? null;
    this.draft.teacher_assignment_id = preferred?.id ?? null;
    this.draftRevision.update((value) => value + 1);
  }

  teacherAssignmentChanged(teacherAssignmentId: number | null): void {
    this.draft.teacher_assignment_id = teacherAssignmentId;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  yearChanged(yearId: number | null = this.draft.academic_year_id): void {
    this.draft.academic_year_id = yearId;
    this.draft.term_id = null;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
    if (!this.availableSections().some((section) => Number(section.id) === Number(this.draft.section_id))) {
      this.draft.section_id = null;
      this.draft.class_subject_id = null;
      this.draft.teacher_assignment_id = null;
    } else if (!this.filteredClassSubjects().some((item) => Number(item.id) === Number(this.draft.class_subject_id))) {
      this.draft.class_subject_id = null;
      this.draft.teacher_assignment_id = null;
    } else if (!this.activeTeacherAssignments().some((item) => Number(item.id) === Number(this.draft.teacher_assignment_id))) {
      const active = this.activeTeacherAssignments();
      const preferred = active.find((assignment) => this.teacherConflictFor(assignment.teacher_id) === null) ?? active[0] ?? null;
      this.draft.teacher_assignment_id = preferred?.id ?? null;
    }
    this.draftRevision.update((value) => value + 1);
  }

  termChanged(termId: number | null): void {
    this.draft.term_id = termId;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  weekdayChanged(weekday: number): void {
    this.draft.weekday = Number(weekday);
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  periodChanged(periodNumber: number): void {
    this.draft.period_number = Number(periodNumber);
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  startsAtChanged(startsAt: string): void {
    this.draft.starts_at = startsAt;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  endsAtChanged(endsAt: string): void {
    this.draft.ends_at = endsAt;
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  touchDraft(): void {
    this.clearFormErrors();
    this.draftRevision.update((value) => value + 1);
  }

  private clearFormErrors(): void {
    this.formError.set(null);
    this.fieldErrors.set({});
  }

  private mergeKnownEntries(incoming: TimetableView[]): void {
    const byId = new Map<number, TimetableView>(this.allKnownEntries().map((item) => [Number(item.id), item]));
    for (const item of incoming) {
      byId.set(Number(item.id), item);
    }
    this.allKnownEntries.set([...byId.values()]);
  }

  canSubmitDraft(): boolean {
    this.draftRevision();
    return this.options() !== null
      && this.hasCompleteConflictSelection()
      && this.timeOrderError() === null
      && this.draftConflict() === null;
  }

  dayName(day: number): string {
    return this.weekdays.find((item) => item.value === day)?.label ?? (day === 7 ? 'Sunday' : '');
  }

  subjectTone(subject: string): SubjectTone {
    return subjectToneFor(subject);
  }

  entriesForCell(weekday: number, slotKey: string): TimetableView[] {
    return this.plannerEntries()
      .filter((entry) => entry.weekday === weekday && `${entry.starts_at}-${entry.ends_at}` === slotKey)
      .sort((a, b) => a.period_number - b.period_number || a.subject.localeCompare(b.subject));
  }

  entriesForDay(weekday: number): TimetableView[] {
    return this.plannerEntries()
      .filter((entry) => entry.weekday === weekday)
      .sort((a, b) => a.starts_at.localeCompare(b.starts_at) || a.period_number - b.period_number);
  }

  classSectionLabel(entry: TimetableView): string {
    return [
      entry.grade,
      entry.school_class,
      entry.section ? `Section ${entry.section}` : null,
    ].filter(Boolean).join(' · ');
  }

  private applyLoadedOptions(setup: AcademicOptions): void {
    if (!this.editingId()) {
      const years = setup.academic_years ?? [];
      if (this.draft.academic_year_id === null || !years.some((year) => Number(year.id) === Number(this.draft.academic_year_id))) {
        const preferred = years.find((year) => year.is_current && year.status === 'active')
          ?? years.find((year) => year.is_current)
          ?? years[0]
          ?? null;
        this.draft.academic_year_id = preferred?.id ?? null;
      }
      this.yearChanged(this.draft.academic_year_id);
      return;
    }
    this.draftRevision.update((value) => value + 1);
  }

  private emptyDraft(): { academic_year_id: number | null; term_id: number | null; section_id: number | null; class_subject_id: number | null; teacher_assignment_id: number | null; weekday: number; period_number: number; starts_at: string; ends_at: string } {
    return { academic_year_id: null, term_id: null, section_id: null, class_subject_id: null, teacher_assignment_id: null, weekday: 1, period_number: 1, starts_at: '08:00', ends_at: '08:45' };
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.extractErrorMessage(error, 'The timetable request could not be completed.'));
  }

  private extractErrorMessage(error: unknown, fallback: string): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    if (errors) {
      const uniqueMessages = [...new Set(Object.values(errors).flat().filter(Boolean))];
      if (uniqueMessages.length) return uniqueMessages.join(' ');
    }
    return response?.error?.message ?? fallback;
  }

  private extractFieldErrors(error: unknown): Record<string, string> {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    if (!errors) return {};
    const mapped: Record<string, string> = {};
    for (const [field, messages] of Object.entries(errors)) {
      if (messages?.length) {
        mapped[field] = messages.join(' ');
      }
    }
    return mapped;
  }
}
