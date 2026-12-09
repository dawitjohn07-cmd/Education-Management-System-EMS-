import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AcademicOptions, MobilityRequestView, StudentApiService, StudentView, TransferAcademicOptions } from './student-api.service';

@Component({
  selector: 'app-student-mobility',
  standalone: true,
  imports: [FormsModule, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Student records</p><h1>Promotions and transfers</h1></div><button type="button" class="secondary" (click)="refresh()">Refresh</button></header>
      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy()"
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>
      @if (busy()) { <p role="status">Loading student mobility records…</p> }

      @if (isRecordOfficer()) {
        <section class="panel filters"><p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p>
          @if (options(); as setup) { <label>Student<select name="student" [(ngModel)]="studentId" (ngModelChange)="selectedStudentChanged()"><option [ngValue]="null">Choose student</option>@for (student of students(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</option> }</select></label>
            <label>Current enrollment<select name="sourceEnrollment" [(ngModel)]="sourceEnrollmentId"><option [ngValue]="null">Choose active enrollment</option>@for (enrollment of selectedStudent()?.enrollments ?? []; track enrollment.id) { @if (enrollment.status === 'active') { <option [ngValue]="enrollment.id">{{ enrollment.academic_year }} · {{ enrollment.class || enrollment.school_class }}</option> } }</select></label> }
        </section>

        @if (options(); as setup) {
          <section class="panel"><h2>Promote student</h2>
            @if (promoteError()) { <p class="notice error" role="alert">{{ promoteError() }}</p> }
            @if (promoteNotice()) { <p class="notice success" role="status">{{ promoteNotice() }}</p> }
            <form class="form-grid" (ngSubmit)="promote()">
            <label>Next academic year<select name="promotionYear" [(ngModel)]="promotion.academic_year_id" (ngModelChange)="promotionClassChanged(setup)" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label>
            <label>Next grade<select name="promotionClass" [(ngModel)]="promotion.school_class_id" (ngModelChange)="promotionClassChanged(setup)" required><option [ngValue]="null">Choose grade</option>@for (schoolClass of promotionClasses(setup); track schoolClass.id) { <option [ngValue]="schoolClass.id">{{ schoolClass.grade_level.name }}</option> }</select></label>
            <label>Section<select name="promotionSection" [(ngModel)]="promotion.section_id" required><option [ngValue]="null">Choose section</option>@for (section of classById(setup, promotion.school_class_id)?.sections ?? []; track section.id) { <option [ngValue]="section.id">{{ section.name }}</option> }</select></label>
            <label>Effective on<input type="date" name="promotionDate" [(ngModel)]="promotion.effective_on" required></label>
            <label class="wide">Reason (optional)<textarea name="promotionReason" rows="2" [(ngModel)]="promotion.reason"></textarea></label>
            <button type="submit" [disabled]="busy() || !studentId || !sourceEnrollmentId">Promote student</button>
          </form></section>

          <section class="panel"><h2>Request a transfer</h2>
            @if (transferError()) { <p class="notice error" role="alert">{{ transferError() }}</p> }
            @if (transferNotice()) { <p class="notice success" role="status">{{ transferNotice() }}</p> }
            <form class="form-grid" (ngSubmit)="transfer()">
            <label>Destination school<select name="destinationSchool" [(ngModel)]="transferDraft.to_school_id" (ngModelChange)="loadDestinationOptions()" required><option [ngValue]="null">Choose school</option>@for (school of transferSchools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label>
            @if (destinationOptions(); as destination) {
              <label>Academic year<select name="transferYear" [(ngModel)]="transferDraft.academic_year_id" (ngModelChange)="transferDraft.school_class_id = null; transferDraft.section_id = null" required><option [ngValue]="null">Choose year</option>@for (year of destination.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label>
              <label>Grade<select name="transferClass" [(ngModel)]="transferDraft.school_class_id" (ngModelChange)="transferDraft.section_id = null" required><option [ngValue]="null">Choose grade</option>@for (schoolClass of destination.classes; track schoolClass.id) { @if (schoolClass.academic_year_id === transferDraft.academic_year_id) { <option [ngValue]="schoolClass.id">{{ schoolClass.grade_level.name }}</option> } }</select></label>
              <label>Section<select name="transferSection" [(ngModel)]="transferDraft.section_id" required><option [ngValue]="null">Choose section</option>@for (section of classById(destination, transferDraft.school_class_id)?.sections ?? []; track section.id) { <option [ngValue]="section.id">{{ section.name }}</option> }</select></label>
            }
            <label>Effective on<input type="date" name="transferDate" [(ngModel)]="transferDraft.effective_on" required></label>
            <label class="wide">Reason<textarea name="transferReason" rows="2" [(ngModel)]="transferDraft.reason" required></textarea></label>
            <button type="submit" [disabled]="busy() || !studentId || !sourceEnrollmentId || !destinationOptions()">Request transfer approval</button>
          </form></section>
        }
      }

      <section class="panel"><h2>Mobility history <small>{{ requests().length }}</small></h2>
        @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
        @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
        @if (!requests().length && !busy()) { <p class="empty">No promotions or transfers were found.</p> }
        <div class="table-wrap"><table><thead><tr><th>Student</th><th>Type</th><th>From school</th><th>To school</th><th>Effective</th><th>Status</th><th>Action</th></tr></thead><tbody>
          @for (item of requests(); track item.id) { <tr><td>{{ item.student.registration_number }} · {{ item.student.first_name }} {{ item.student.last_name }}</td><td><span class="badge" data-tone="info">{{ item.type }}</span></td><td>{{ item.from_school.name }}</td><td>{{ item.to_school.name }}</td><td>{{ item.effective_on || '—' }}</td><td><span class="badge" [attr.data-tone]="item.status === 'approved' ? 'ok' : item.status === 'rejected' ? 'bad' : 'warn'">{{ item.status }}</span>@if (item.review_note) { <small>{{ item.review_note }}</small> }</td><td>
            @if (canReviewTransfer(item)) { <div class="table-actions"><button type="button" (click)="review(item, 'approved')">Approve</button><button type="button" class="danger" (click)="review(item, 'rejected')">Reject</button></div> } @else { <span>—</span> }
          </td></tr> }
        </tbody></table></div>
      </section>
    </main>
  `,
  styleUrl: './student-operations.component.scss',
})
export class StudentMobilityComponent {
  private readonly api = inject(StudentApiService);
  private readonly auth = inject(AuthService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly transferSchools = signal<Array<{ id: number; name: string }>>([]);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly options = signal<AcademicOptions | null>(null);
  readonly destinationOptions = signal<TransferAcademicOptions | null>(null);
  readonly students = signal<StudentView[]>([]);
  readonly requests = signal<MobilityRequestView[]>([]);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly promoteError = signal<string | null>(null);
  readonly promoteNotice = signal<string | null>(null);
  readonly transferError = signal<string | null>(null);
  readonly transferNotice = signal<string | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;
  schoolId: number | null = this.schools()[0]?.id ?? null;
  studentId: number | null = null;
  sourceEnrollmentId: number | null = null;
  promotion = { academic_year_id: null as number | null, school_class_id: null as number | null, section_id: null as number | null, effective_on: new Date().toISOString().slice(0, 10), reason: '' };
  transferDraft = { to_school_id: null as number | null, academic_year_id: null as number | null, school_class_id: null as number | null, section_id: null as number | null, effective_on: new Date().toISOString().slice(0, 10), reason: '' };

  constructor() {
    this.refresh();
    if (this.isRecordOfficer()) {
      this.loadSchool();
      this.api.transferDestinations().subscribe({
        next: (response) => this.transferSchools.set(response.data),
        error: (error: unknown) => this.fail(error),
      });
    }
  }

  assignedSchoolName(): string {
    return this.schools()[0]?.name ?? 'Not assigned';
  }

  refresh(): void {
    this.busy.set(true);
    this.api.mobility().subscribe({
      next: (response) => { this.requests.set(response.data); this.busy.set(false); },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadSchool(): void {
    if (!this.schoolId) return;
    this.options.set(null);
    this.api.academicOptions(this.schoolId).subscribe({
      next: (response) => this.options.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
    const filters = this.isRecordOfficer()
      ? { per_page: 100 }
      : { school_id: this.schoolId, per_page: 100 };
    this.api.list(filters).subscribe({
      next: (response) => { this.students.set(response.data); this.studentId = null; this.sourceEnrollmentId = null; },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadDestinationOptions(): void {
    this.destinationOptions.set(null);
    this.transferDraft.academic_year_id = null;
    this.transferDraft.school_class_id = null;
    this.transferDraft.section_id = null;
    if (!this.transferDraft.to_school_id) return;
    this.api.transferAcademicOptions(this.transferDraft.to_school_id).subscribe({
      next: (response) => this.destinationOptions.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
  }

  selectedStudent(): StudentView | undefined { return this.students().find((student) => student.id === this.studentId); }

  selectedStudentChanged(): void {
    this.sourceEnrollmentId = this.selectedStudent()?.enrollments.find((enrollment) => enrollment.status === 'active')?.id ?? null;
  }

  promotionClasses(setup: AcademicOptions): AcademicOptions['classes'] {
    const source = this.selectedStudent()?.enrollments.find((enrollment) => enrollment.id === this.sourceEnrollmentId);
    const currentSequence = setup.classes.find((schoolClass) => schoolClass.id === source?.school_class_id)?.grade_level.sequence ?? 0;
    return setup.classes.filter((schoolClass) => schoolClass.academic_year_id === this.promotion.academic_year_id && schoolClass.grade_level.sequence > currentSequence);
  }

  classById(setup: Pick<AcademicOptions, 'classes'> | TransferAcademicOptions, classId: number | null): AcademicOptions['classes'][number] | undefined {
    return setup.classes.find((schoolClass) => schoolClass.id === classId);
  }

  promotionClassChanged(setup: AcademicOptions): void {
    if (!this.promotionClasses(setup).some((schoolClass) => schoolClass.id === this.promotion.school_class_id)) {
      this.promotion.school_class_id = null;
    }
    this.promotion.section_id = this.classById(setup, this.promotion.school_class_id)?.sections[0]?.id ?? null;
  }

  promote(): void {
    const studentId = this.studentId;
    if (!studentId || !this.sourceEnrollmentId || !this.promotion.academic_year_id || !this.promotion.school_class_id || !this.promotion.section_id) return;
    this.runTarget('promote', this.api.promote(studentId, { from_enrollment_id: this.sourceEnrollmentId, ...this.promotion }), 'Student promoted and history recorded.');
  }

  transfer(): void {
    const studentId = this.studentId;
    if (!studentId || !this.sourceEnrollmentId || !this.transferDraft.to_school_id || !this.transferDraft.academic_year_id || !this.transferDraft.school_class_id || !this.transferDraft.section_id) return;
    this.runTarget('transfer', this.api.requestTransfer(studentId, { from_enrollment_id: this.sourceEnrollmentId, ...this.transferDraft }), 'Transfer request submitted for director approval.');
  }

  canReviewTransfer(item: MobilityRequestView): boolean {
    return this.isDirector()
      && item.type === 'transfer'
      && item.status === 'pending'
      && this.schools().some((school) => school.id === item.from_school_id);
  }

  review(item: MobilityRequestView, decision: 'approved' | 'rejected'): void {
    const isReject = decision === 'rejected';
    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: isReject ? 'Reject transfer' : 'Approve transfer',
      title: `${isReject ? 'Reject' : 'Approve'} transfer for ${item.student.first_name} ${item.student.last_name}?`,
      message: isReject
        ? 'Enter a clear reason for rejecting this transfer request.'
        : `Confirm transfer from ${item.from_school.name} to ${item.to_school.name}.`,
      confirmLabel: isReject ? 'Reject transfer' : 'Approve transfer',
      tone: isReject ? 'danger' : 'primary',
      showNote: true,
      noteLabel: isReject ? 'Reason for rejection' : 'Review note (optional)',
      notePlaceholder: isReject ? 'Explain why the transfer is rejected' : 'Optional review note',
      noteRequired: isReject,
    });
    this.pendingDialogAction = (note) => {
      this.runTarget('history', this.api.reviewTransfer(item.id, decision, note), `Transfer ${decision}.`, () => this.closeDialog());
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

  private runTarget<T>(target: 'promote' | 'transfer' | 'history', request: import('rxjs').Observable<T>, success: string, after?: () => void): void {
    this.busy.set(true);
    this.dialogError.set(null);
    this.setTargetFeedback(target, null, null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.setTargetFeedback(target, null, success);
        after?.();
        this.refresh();
        this.loadSchool();
      },
      error: (error: unknown) => {
        const message = this.extractError(error);
        this.busy.set(false);
        if (this.activeDialog() !== null) {
          this.dialogError.set(message);
        }
        this.setTargetFeedback(target, message, null);
      },
    });
  }

  private setTargetFeedback(target: 'promote' | 'transfer' | 'history', err: string | null, ok: string | null): void {
    if (target === 'promote') { this.promoteError.set(err); this.promoteNotice.set(ok); }
    else if (target === 'transfer') { this.transferError.set(err); this.transferNotice.set(ok); }
    else { this.error.set(err); this.notice.set(ok); }
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.extractError(error));
  }

  private extractError(error: unknown): string {
    const response = error as HttpErrorResponse;
    const errors = response.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'The request could not be completed.';
  }
}
