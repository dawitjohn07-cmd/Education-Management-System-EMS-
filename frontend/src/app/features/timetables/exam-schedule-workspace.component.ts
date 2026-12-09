import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { SubjectTone, subjectToneFor } from '../../shared/subject-tone';
import { AcademicOptions, StudentApiService } from '../students/student-api.service';
import { ExamScheduleApiService, ExamSchedulePayload, ExamScheduleView } from './exam-schedule-api.service';
import { TimetableApiService } from './timetable-api.service';

@Component({
  selector: 'app-exam-schedule-workspace',
  standalone: true,
  imports: [FormsModule, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header>
        <div>
          <p class="eyebrow">{{ isLearnerView() ? 'Upcoming exams' : 'School operations' }}</p>
          <h1>Exam schedule</h1>
        </div>
        <button type="button" class="secondary" (click)="refresh()" [disabled]="busy() || optionsLoading()">Refresh</button>
      </header>

      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>

      @if (canManage() || canReview()) {
        <section class="panel filters">
          @if (isRecordOfficer() || schools().length === 1) {
            <p class="school-scope-label">Assigned school: <strong>{{ assignedSchool()?.name ?? 'Not assigned' }}</strong></p>
          } @else {
            <label>School
              <select name="school" [ngModel]="schoolId" (ngModelChange)="schoolChanged($event)">
                <option [ngValue]="null">Choose school</option>
                @for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }
              </select>
            </label>
          }

          @if (canManage()) {
            @if (optionsLoading()) {
              <p class="loading wide" role="status">Loading school academic years, classes, subjects, and teachers…</p>
            } @else if (optionsError(); as optError) {
              <div class="wide">
                <div class="notice error" role="alert">{{ optError }}</div>
                <p><button type="button" class="secondary" (click)="loadOptions()">Retry loading options</button></p>
              </div>
            } @else if (options(); as setup) {
              <form class="form-grid wide" (ngSubmit)="save(setup)">
                <h2 class="wide">{{ editingId() ? 'Edit exam schedule' : 'Create exam schedule' }}</h2>
                @if (formError()) { <div class="notice error wide" role="alert">{{ formError() }}</div> }
                @if (formNotice()) { <div class="notice success wide" role="status">{{ formNotice() }}</div> }

                <label>Academic year
                  <select name="year" [ngModel]="draft.academic_year_id" (ngModelChange)="yearChanged($event)" [disabled]="!academicYears().length" required>
                    <option [ngValue]="null">Choose year</option>
                    @for (year of academicYears(); track year.id) {
                      <option [ngValue]="year.id">{{ year.name }}{{ year.is_current ? ' (current)' : '' }}</option>
                    }
                  </select>
                </label>

                <label>Term
                  <select name="term" [ngModel]="draft.term_id" (ngModelChange)="termChanged($event)" [disabled]="!draft.academic_year_id">
                    <option [ngValue]="null">Whole year</option>
                    @for (term of draftTerms(); track term.id) { <option [ngValue]="term.id">{{ term.name }}</option> }
                  </select>
                </label>

                <label>Class / section / subject
                  <select name="classSubject" [ngModel]="draft.class_subject_id" (ngModelChange)="classSubjectChanged($event)" [disabled]="!draft.academic_year_id || !filteredClassSubjects().length" required>
                    <option [ngValue]="null">Choose class and subject</option>
                    @for (item of filteredClassSubjects(); track item.id) {
                      <option [ngValue]="item.id">{{ classLabel(setup, item.section.school_class_id) }} / {{ item.section.name }} · {{ item.subject.name }}</option>
                    }
                  </select>
                </label>

                <label>Assigned teacher
                  <select name="teacher" [ngModel]="draft.teacher_id" (ngModelChange)="teacherChanged($event)" [disabled]="!draft.class_subject_id || !activeTeacherAssignments().length" required>
                    <option [ngValue]="null">Choose teacher</option>
                    @for (assignment of activeTeacherAssignments(); track assignment.id) {
                      <option [ngValue]="assignment.teacher_id">{{ assignment.teacher.first_name }} {{ assignment.teacher.last_name }}</option>
                    }
                  </select>
                </label>

                <label>Exam title<input name="title" [(ngModel)]="draft.title" maxlength="180" required></label>
                <label>Exam date<input name="exam_date" type="date" [(ngModel)]="draft.exam_date" required></label>
                <label>Starts at<input name="starts_at" type="time" [(ngModel)]="draft.starts_at" required></label>
                <label>Ends at<input name="ends_at" type="time" [(ngModel)]="draft.ends_at" required></label>
                <label>Room<input name="room" [(ngModel)]="draft.room" maxlength="100"></label>

                @if (!academicYears().length) {
                  <p class="empty wide">No academic years are configured for your assigned school yet.</p>
                } @else if (draft.academic_year_id !== null && !filteredClassSubjects().length) {
                  <p class="empty wide">No class, section, and subject assignments exist for the selected academic year. Assign subjects to sections on the Classes page first.</p>
                } @else if (draft.class_subject_id !== null && !activeTeacherAssignments().length) {
                  <p class="empty wide">No active teacher is assigned to the selected class subject yet. Assign a teacher on the Classes page first.</p>
                }

                <div class="wide form-actions">
                  <button type="submit" [disabled]="busy() || !canSubmitDraft()">{{ editingId() ? 'Save changes' : 'Save draft' }}</button>
                  @if (editingId()) { <button type="button" class="secondary" (click)="cancelEdit()">Cancel</button> }
                </div>
              </form>
            } @else {
              <p class="empty wide">No active school assignment is available to load exam schedule options.</p>
            }
          }
        </section>
      }

      <section class="panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">{{ isLearnerView() ? 'Approved exam timetable' : 'Authorized schedule' }}</p>
            <h2>{{ isLearnerView() ? 'Scheduled exams' : 'Authorized exams' }} <small>{{ entries().length }}</small></h2>
          </div>
        </div>

        @if (listError()) { <div class="notice error" role="alert">{{ listError() }}</div> }
        @if (listNotice()) { <div class="notice success" role="status">{{ listNotice() }}</div> }
        @if (busy()) { <p role="status">Loading exam schedule…</p> }

        @if (isLearnerView()) {
          @if (subjectLegend().length) {
            <div class="exam-legend" aria-label="Subject color legend">
              @for (item of subjectLegend(); track item.subject) {
                <span class="exam-legend-chip" [attr.data-subject-tone]="item.tone">
                  <span class="exam-legend-dot" aria-hidden="true"></span>
                  <span>{{ item.subject }}</span>
                </span>
              }
            </div>
          }

          @if (!entries().length && !busy()) {
            <p class="empty">No approved exams are scheduled for your classes yet.</p>
          } @else if (entries().length) {
            <div class="table-wrap exam-desktop-learner">
              <table class="exam-table-learner">
                <thead>
                  <tr>
                    <th>Exam</th>
                    <th>Date &amp; time</th>
                    <th>Class / section</th>
                    <th>Subject</th>
                    <th>Teacher</th>
                    <th>Room</th>
                  </tr>
                </thead>
                <tbody>
                  @for (entry of entries(); track entry.id) {
                    @let tone = subjectTone(entry.subject);
                    <tr class="exam-row" [attr.data-subject-tone]="tone">
                      <td>
                        <span class="exam-row-title">{{ entry.title }}</span>
                        <span class="exam-row-sub">{{ entry.term ?? entry.academic_year }}</span>
                      </td>
                      <td>
                        <div class="exam-datetime">
                          <span class="exam-date">{{ entry.exam_date }}</span>
                          <span class="exam-time">{{ entry.starts_at }}–{{ entry.ends_at }}</span>
                        </div>
                      </td>
                      <td>{{ entry.grade }} · {{ entry.school_class }} / {{ entry.section }}</td>
                      <td>
                        <span class="exam-subject-pill" [attr.data-subject-tone]="tone">
                          <span class="exam-legend-dot" aria-hidden="true"></span>
                          <span>{{ entry.subject }}</span>
                        </span>
                      </td>
                      <td>{{ entry.teacher?.name ?? '—' }}</td>
                      <td>
                        @if (entry.room) { <span class="exam-room-chip">{{ entry.room }}</span> } @else { <span>—</span> }
                      </td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>

            <div class="exam-mobile-list" aria-label="Upcoming exam cards">
              @for (entry of entries(); track entry.id) {
                @let tone = subjectTone(entry.subject);
                <article class="exam-mobile-card" [attr.data-subject-tone]="tone">
                  <div class="exam-mobile-top">
                    <div>
                      <span class="exam-row-title">{{ entry.title }}</span>
                      <span class="exam-row-sub">{{ entry.term ?? entry.academic_year }}</span>
                    </div>
                    <span class="exam-subject-pill" [attr.data-subject-tone]="tone">
                      <span class="exam-legend-dot" aria-hidden="true"></span>
                      <span>{{ entry.subject }}</span>
                    </span>
                  </div>
                  <dl class="exam-mobile-meta">
                    <div><dt>Date</dt><dd>{{ entry.exam_date }}</dd></div>
                    <div><dt>Time</dt><dd>{{ entry.starts_at }}–{{ entry.ends_at }}</dd></div>
                    <div><dt>Class / section</dt><dd>{{ entry.grade }} · {{ entry.school_class }} / {{ entry.section }}</dd></div>
                    <div><dt>Teacher</dt><dd>{{ entry.teacher?.name ?? '—' }}</dd></div>
                    <div><dt>Room</dt><dd>{{ entry.room ?? '—' }}</dd></div>
                  </dl>
                </article>
              }
            </div>
          }
        } @else {
          @if (!entries().length && !busy()) {
            <p class="empty">No exams are available for your authorized classes or schools.</p>
          }
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Exam</th>
                  <th>Date / time</th>
                  <th>Grade / class / section</th>
                  <th>Subject</th>
                  <th>Teacher</th>
                  <th>Room</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                @for (entry of entries(); track entry.id) {
                  <tr>
                    <td>{{ entry.title }}<small>{{ entry.term ?? entry.academic_year }}</small></td>
                    <td>{{ entry.exam_date }} · {{ entry.starts_at }}–{{ entry.ends_at }}</td>
                    <td>{{ entry.grade }} / {{ entry.school_class }} / {{ entry.section }}</td>
                    <td>
                      <span class="exam-subject-pill" [attr.data-subject-tone]="subjectTone(entry.subject)">
                        <span class="exam-legend-dot" aria-hidden="true"></span>
                        <span>{{ entry.subject }}</span>
                      </span>
                    </td>
                    <td>{{ entry.teacher?.name ?? '—' }}</td>
                    <td>{{ entry.room ?? '—' }}</td>
                    <td>
                      <span class="badge" [attr.data-tone]="entry.status === 'approved' ? 'ok' : entry.status === 'rejected' ? 'bad' : entry.status === 'pending' ? 'warn' : ''">{{ entry.status }}</span>
                      @if (entry.review_note) { <small>{{ entry.review_note }}</small> }
                    </td>
                    <td>
                      @if (canManage() && ['draft', 'rejected'].includes(entry.status)) {
                        <div class="table-actions">
                          <button type="button" class="secondary" (click)="edit(entry)">Edit</button>
                          <button type="button" (click)="submit(entry)">Submit</button>
                        </div>
                      } @else if (canReview() && entry.status === 'pending') {
                        <div class="table-actions">
                          <button type="button" (click)="openReviewDialog(entry, 'approved')">Approve</button>
                          <button type="button" class="danger" (click)="openReviewDialog(entry, 'rejected')">Reject</button>
                        </div>
                      } @else {
                        <span>—</span>
                      }
                    </td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
        }
      </section>
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './exam-schedule-workspace.component.scss'],
})
export class ExamScheduleWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly studentsApi = inject(StudentApiService);
  private readonly timetableApi = inject(TimetableApiService);
  private readonly api = inject(ExamScheduleApiService);
  private readonly user = computed(() => this.auth.currentUser());

  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly assignedSchool = computed(() => this.schools()[0] ?? null);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canManage = computed(() => this.isRecordOfficer());
  readonly canReview = computed(() => this.isDirector());
  readonly isLearnerView = computed(() => (this.isStudent() || this.isParent()) && !this.canManage() && !this.canReview());

  readonly entries = signal<ExamScheduleView[]>([]);
  readonly options = signal<AcademicOptions | null>(null);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly busy = signal(false);
  readonly formError = signal<string | null>(null);
  readonly formNotice = signal<string | null>(null);
  readonly listError = signal<string | null>(null);
  readonly listNotice = signal<string | null>(null);
  readonly editingId = signal<number | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;
  private readonly draftRevision = signal(0);

  schoolId: number | null = this.schools()[0]?.id ?? null;
  draft = this.emptyDraft();

  readonly academicYears = computed(() => this.options()?.academic_years ?? []);
  readonly selectedYear = computed(() => {
    this.draftRevision();
    const yearId = this.draft.academic_year_id;
    if (yearId === null) return undefined;
    return this.academicYears().find((year) => Number(year.id) === Number(yearId));
  });
  readonly draftTerms = computed(() => this.selectedYear()?.terms ?? []);
  readonly filteredClassSubjects = computed<AcademicOptions['class_subjects']>(() => {
    this.draftRevision();
    const setup = this.options();
    const yearId = this.draft.academic_year_id;
    if (!setup || yearId === null) return [];
    const classes = setup.classes ?? [];
    return (setup.class_subjects ?? []).filter((item) =>
      classes.some((schoolClass) => Number(schoolClass.id) === Number(item.section?.school_class_id) && Number(schoolClass.academic_year_id) === Number(yearId)),
    );
  });
  readonly selectedClassSubject = computed(() => {
    this.draftRevision();
    const setup = this.options();
    const id = this.draft.class_subject_id;
    if (!setup || id === null) return undefined;
    return this.filteredClassSubjects().find((item) => Number(item.id) === Number(id))
      ?? (setup.class_subjects ?? []).find((item) => Number(item.id) === Number(id));
  });
  readonly activeTeacherAssignments = computed(() => {
    this.draftRevision();
    return (this.selectedClassSubject()?.teacher_assignments ?? []).filter((assignment) => assignment.teacher?.status === 'active');
  });
  readonly subjectLegend = computed<Array<{ subject: string; tone: SubjectTone }>>(() => {
    const unique = [...new Set(this.entries().map((entry) => entry.subject).filter(Boolean))]
      .sort((a, b) => a.localeCompare(b));
    return unique.map((subject) => ({ subject, tone: subjectToneFor(subject) }));
  });

  constructor() {
    if (this.canManage()) {
      this.schoolChanged(this.schoolId);
    } else {
      this.load();
    }
  }

  refresh(): void {
    this.load();
    if (this.canManage()) {
      this.loadOptions();
    }
  }

  load(): void {
    this.busy.set(true);
    this.listError.set(null);
    this.api.index({ school_id: this.canManage() || this.canReview() ? this.schoolId ?? undefined : undefined }).subscribe({
      next: (response) => {
        this.entries.set(response.data);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.listError.set(this.extractErrorMessage(error, 'The exam schedule could not be loaded.'));
      },
    });
  }

  schoolChanged(nextSchoolId: number | null = this.schoolId): void {
    this.schoolId = nextSchoolId;
    this.options.set(null);
    this.optionsError.set(null);
    this.formError.set(null);
    this.formNotice.set(null);
    this.draft = this.emptyDraft();
    this.draftRevision.update((value) => value + 1);
    if (this.canManage()) {
      this.loadOptions();
    }
    if (!this.canManage() && !this.schoolId) {
      this.entries.set([]);
      return;
    }
    this.load();
  }

  loadOptions(): void {
    if (!this.canManage()) return;
    const isOfficer = this.isRecordOfficer();
    if (!isOfficer && !this.schoolId) {
      this.options.set(null);
      return;
    }

    this.optionsLoading.set(true);
    this.optionsError.set(null);
    const request = isOfficer
      ? this.timetableApi.options(undefined)
      : this.studentsApi.academicOptions(this.schoolId as number);

    request.subscribe({
      next: ({ data }) => {
        this.options.set(data);
        this.schoolId = data.school?.id ?? this.schoolId;
        this.optionsLoading.set(false);
        this.applyLoadedOptions(data);
      },
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.extractErrorMessage(error, 'Exam schedule options could not be loaded.'));
      },
    });
  }

  save(setup: AcademicOptions): void {
    const classSubject = this.selectedClassSubject();
    const assignment = this.activeTeacherAssignments().find((item) => Number(item.teacher_id) === Number(this.draft.teacher_id));
    const resolvedSchoolId = this.schoolId ?? setup.school?.id ?? null;
    if (!resolvedSchoolId || !this.draft.academic_year_id || !classSubject || !assignment || !this.draft.exam_date || !this.draft.title.trim()) {
      this.formError.set('Complete the academic year, class/subject, assigned teacher, title, date, and times.');
      return;
    }
    const schoolClass = setup.classes.find((item) => Number(item.id) === Number(classSubject.section.school_class_id));
    if (!schoolClass) {
      this.formError.set('The selected section does not match a configured class for this school.');
      return;
    }
    const payload: ExamSchedulePayload = {
      school_id: resolvedSchoolId,
      academic_year_id: this.draft.academic_year_id,
      term_id: this.draft.term_id,
      school_class_id: schoolClass.id,
      section_id: classSubject.section_id,
      subject_id: classSubject.subject_id,
      teacher_id: assignment.teacher_id,
      title: this.draft.title.trim(),
      exam_date: this.draft.exam_date,
      starts_at: this.draft.starts_at,
      ends_at: this.draft.ends_at,
      room: this.draft.room.trim() || null,
    };
    this.busy.set(true);
    this.formError.set(null);
    this.formNotice.set(null);
    const id = this.editingId();
    (id ? this.api.update(id, payload) : this.api.create(payload)).subscribe({
      next: () => {
        this.busy.set(false);
        this.formNotice.set(id ? 'Exam schedule updated.' : 'Exam schedule draft created.');
        this.cancelEdit(false);
        this.load();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.formError.set(this.extractErrorMessage(error, 'The exam schedule could not be saved.'));
      },
    });
  }

  submit(entry: ExamScheduleView): void {
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm submission',
      title: 'Submit exam schedule for review?',
      message: `Submit “${entry.title}” (${entry.exam_date} · ${entry.starts_at}–${entry.ends_at}) for Director approval?`,
      confirmLabel: 'Submit for review',
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.listError.set(null);
      this.listNotice.set(null);
      this.api.submit(entry.id).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.listNotice.set('Exam schedule submitted for Director review.');
          this.load();
        },
        error: (error: unknown) => {
          const message = this.extractErrorMessage(error, 'The exam schedule could not be submitted.');
          this.busy.set(false);
          this.dialogError.set(message);
          this.listError.set(message);
        },
      });
    };
  }

  openReviewDialog(entry: ExamScheduleView, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject exam schedule' : 'Approve exam schedule',
      title: `${isReject ? 'Reject' : 'Approve'} “${entry.title}”?`,
      message: isReject
        ? 'Provide a clear reason so the Record Officer can revise and resubmit the schedule.'
        : 'Once approved, this exam schedule will become visible to assigned teachers, students, and linked parents.',
      confirmLabel: isReject ? 'Reject schedule' : 'Approve schedule',
      tone: isReject ? 'danger' : 'primary',
      showNote: true,
      noteLabel: isReject ? 'Reason for rejection' : 'Review note (optional)',
      notePlaceholder: isReject ? 'Explain what needs to be changed' : 'Optional comment for the Record Officer',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (note) => {
      this.busy.set(true);
      this.dialogError.set(null);
      this.listError.set(null);
      this.listNotice.set(null);
      this.api.review(entry.id, decision, note).subscribe({
        next: () => {
          this.busy.set(false);
          this.closeDialog();
          this.listNotice.set(`Exam schedule ${decision}.`);
          this.load();
        },
        error: (error: unknown) => {
          const message = this.extractErrorMessage(error, 'The exam schedule review could not be saved.');
          this.busy.set(false);
          this.dialogError.set(message);
          this.listError.set(message);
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

  edit(entry: ExamScheduleView): void {
    this.editingId.set(entry.id);
    this.formError.set(null);
    this.formNotice.set(null);
    this.draft = {
      academic_year_id: entry.academic_year_id,
      term_id: entry.term_id,
      class_subject_id: this.options()?.class_subjects.find((item) => Number(item.section_id) === Number(entry.section_id) && Number(item.subject_id) === Number(entry.subject_id))?.id ?? null,
      teacher_id: entry.teacher_id,
      title: entry.title,
      exam_date: entry.exam_date,
      starts_at: entry.starts_at,
      ends_at: entry.ends_at,
      room: entry.room ?? '',
    };
    this.draftRevision.update((value) => value + 1);
  }

  cancelEdit(clearMessages = true): void {
    this.editingId.set(null);
    if (clearMessages) {
      this.formError.set(null);
      this.formNotice.set(null);
    }
    this.draft = this.emptyDraft();
    const setup = this.options();
    if (setup) this.applyLoadedOptions(setup);
    else this.draftRevision.update((value) => value + 1);
  }

  yearChanged(yearId: number | null = this.draft.academic_year_id): void {
    this.draft.academic_year_id = yearId;
    this.draft.term_id = null;
    this.draftRevision.update((value) => value + 1);
    const eligible = this.filteredClassSubjects();
    if (!eligible.some((item) => Number(item.id) === Number(this.draft.class_subject_id))) {
      this.draft.class_subject_id = eligible[0]?.id ?? null;
      this.draftRevision.update((value) => value + 1);
      this.draft.teacher_id = this.activeTeacherAssignments()[0]?.teacher_id ?? null;
    } else if (!this.activeTeacherAssignments().some((item) => Number(item.teacher_id) === Number(this.draft.teacher_id))) {
      this.draft.teacher_id = this.activeTeacherAssignments()[0]?.teacher_id ?? null;
    }
    this.draftRevision.update((value) => value + 1);
  }

  termChanged(termId: number | null): void {
    this.draft.term_id = termId;
    this.draftRevision.update((value) => value + 1);
  }

  classSubjectChanged(classSubjectId: number | null = this.draft.class_subject_id): void {
    this.draft.class_subject_id = classSubjectId;
    this.draftRevision.update((value) => value + 1);
    this.draft.teacher_id = this.activeTeacherAssignments()[0]?.teacher_id ?? null;
    this.draftRevision.update((value) => value + 1);
  }

  teacherChanged(teacherId: number | null): void {
    this.draft.teacher_id = teacherId;
    this.draftRevision.update((value) => value + 1);
  }

  canSubmitDraft(): boolean {
    this.draftRevision();
    return this.options() !== null
      && this.draft.academic_year_id !== null
      && this.draft.class_subject_id !== null
      && this.draft.teacher_id !== null;
  }

  classLabel(setup: AcademicOptions, id: number): string {
    const item = setup.classes.find((schoolClass) => Number(schoolClass.id) === Number(id));
    return item ? `${item.grade_level.name} · ${item.name}` : 'Class';
  }

  subjectTone(subject: string): SubjectTone {
    return subjectToneFor(subject);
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

  private emptyDraft(): { academic_year_id: number | null; term_id: number | null; class_subject_id: number | null; teacher_id: number | null; title: string; exam_date: string; starts_at: string; ends_at: string; room: string } {
    return { academic_year_id: null, term_id: null, class_subject_id: null, teacher_id: null, title: '', exam_date: '', starts_at: '08:00', ends_at: '09:00', room: '' };
  }

  private hasRole(role: string): boolean {
    return this.user()?.roles.includes(role) ?? false;
  }

  private extractErrorMessage(error: unknown, fallback: string): string {
    const response = error as HttpErrorResponse;
    const errors = response?.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response?.error?.message ?? fallback;
  }
}
