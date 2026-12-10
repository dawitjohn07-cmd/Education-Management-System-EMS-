import { DatePipe } from '@angular/common';
import { HttpErrorResponse, HttpEventType } from '@angular/common/http';
import { ChangeDetectorRef, Component, computed, DestroyRef, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { forkJoin } from 'rxjs';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmDialogComponent, ConfirmDialogState } from '../../shared/confirm-dialog.component';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { StudentApiService } from './student-api.service';
import {
  StudentDocumentCategoryOption,
  StudentDocumentView,
  StudentIdCardView,
  StudentRecordOption,
  StudentRecordsApiService,
} from './student-records-api.service';

const STUDENT_DOCUMENT_CATEGORY_OPTIONS: StudentDocumentCategoryOption[] = [
  { code: 'birth_certificate', label: 'Birth Certificate' },
  { code: 'medical_record', label: 'Medical Record' },
  { code: 'previous_transcript', label: 'Previous Transcript' },
];

const STAFF_ONLY_CATEGORY_OPTIONS: StudentDocumentCategoryOption[] = [
  { code: 'identity_document', label: 'Identity Document' },
  { code: 'other', label: 'Other' },
];

@Component({
  selector: 'app-student-records',
  standalone: true,
  imports: [FormsModule, DatePipe, ConfirmDialogComponent],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Student administration</p><h1>Documents and ID cards</h1></div><button type="button" class="secondary" (click)="refresh()" [disabled]="busy() || bulkIssueLoading()">Refresh</button></header>
      <app-confirm-dialog
        [dialog]="activeDialog()"
        [busy]="busy() || bulkIssueLoading()"
        [error]="dialogError()"
        (confirmed)="confirmDialogAction($event)"
        (cancelled)="closeDialog()"
        (noteChanged)="dialogError.set(null)">
      </app-confirm-dialog>
      @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
      @if (busy()) { <p role="status">Loading student records…</p> }

      @if (isSchoolStaff()) {
        <section class="panel filters">
          @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label>School<select name="school" [(ngModel)]="selectedSchoolId" (ngModelChange)="schoolChanged()" [disabled]="busy() || bulkIssueLoading()" required>
            <option [ngValue]="null">Choose a school</option>
            @for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }
          </select></label> }
          @if (selectedSchoolId) {
            <form class="form-grid" (ngSubmit)="loadStudents()">
              <label>Find a learner<input name="studentSearch" [(ngModel)]="studentSearch" [disabled]="bulkIssueLoading()" maxlength="120" placeholder="Name or registration number"></label>
              <div class="filter-action"><button type="submit" class="secondary" [disabled]="busy() || bulkIssueLoading()">Find students</button></div>
            </form>
            @if (!students().length && !busy()) { <p class="empty">No students match this school and search.</p> }
            @if (students().length) {
              <label>Student<select name="selectedStudent" [(ngModel)]="selectedStudentId" (ngModelChange)="loadRecords()">
                <option [ngValue]="null">Choose a student</option>
                @for (student of students(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</option> }
              </select></label>
              @if (studentTotal() > students().length) { <p class="help">Showing {{ students().length }} of {{ studentTotal() }} matches. Narrow the search to find another student.</p> }
            }
          } @else if (!busy()) {
            <p class="empty">No active school membership is available for this account.</p>
          }
        </section>
        @if (isRecordOfficer() && selectedSchoolId !== null) {
          <section class="panel" id="bulk-id-issue-panel">
            <div class="panel-heading"><div><p class="eyebrow">Record Officer · {{ selectedBulkStudentIds().length }} selected</p><h2>Issue ID cards in bulk</h2></div></div>
            @if (bulkIssueError()) { <div class="notice error" role="alert">{{ bulkIssueError() }}</div> }
            @if (bulkIssueNotice()) { <div class="notice success" role="status">{{ bulkIssueNotice() }}</div> }
            <p class="help">Choose up to 100 students from the current school search results. Existing active cards for selected students will be revoked and replaced.</p>
            @if (students().length) {
              <form class="form-grid" (ngSubmit)="issueBulkIdCards()">
                <fieldset class="wide bulk-student-selection">
                  <legend>Students in the current search results</legend>
                  @for (student of students(); track student.id) {
                    <label class="bulk-student-option"><input type="checkbox" [checked]="selectedBulkStudentIds().includes(student.id)" [disabled]="bulkIssueLoading()" (change)="toggleBulkStudent(student.id, $event)"><span>{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</span></label>
                  }
                  @if (studentTotal() > students().length) { <p class="help">Search to narrow the list; bulk issuance can select only the displayed first 100 matches.</p> }
                </fieldset>
                <label>Issue date<input name="bulkIssuedOn" type="date" [(ngModel)]="issuedOn" required></label>
                <label>Expiry date (optional)<input name="bulkExpiresOn" type="date" [(ngModel)]="expiresOn"></label>
                <div class="wide"><button type="submit" [disabled]="busy() || bulkIssueLoading() || !selectedBulkStudentIds().length || !issuedOn">{{ bulkIssueLoading() ? 'Issuing cards…' : 'Issue selected cards' }}</button></div>
              </form>
            } @else if (!busy()) {
              <p class="empty">Search for students before issuing cards.</p>
            }
          </section>
          <section class="panel bulk-id-card-print">
            <div class="panel-heading"><div><p class="eyebrow">Current issued cards</p><h2>Bulk ID card printing</h2></div><button type="button" class="secondary" (click)="printBulkCards()" [disabled]="bulkCardLoading() || !bulkCards().length">Print this page</button></div>
            @if (bulkCardLoading()) { <p role="status">Loading active ID cards…</p> }
            @if (!bulkCards().length && !bulkCardLoading()) { <p class="empty">No active, unexpired ID cards are available for this school.</p> }
            @if (bulkCards().length) {
              <div class="bulk-id-card-grid">@for (card of bulkCards(); track card.id) {
                <div class="bulk-id-card-item" [class.is-print-target]="printingCardId() === card.id">
                  <article class="school-id-card" aria-label="Student ID card">
                    <header class="id-card-header">
                      <div class="id-card-school">
                        <span class="id-card-emblem" aria-hidden="true">{{ schoolMonogram(card) }}</span>
                        <div class="id-card-school-copy">
                          <span class="id-card-school-name">{{ card.student.school || 'Education Management System' }}</span>
                          <span class="id-card-subtitle">Student Identity Card</span>
                        </div>
                      </div>
                      <span class="id-card-status" [attr.data-state]="validityState(card)">{{ validityLabel(card) }}</span>
                    </header>
                    <div class="id-card-body">
                      <div class="id-card-photo" [class.has-photo]="photoUrlFor(card.student.id) !== null" role="img" [attr.aria-label]="photoUrlFor(card.student.id) ? ('Photo of ' + fullName(card)) : ('Photo placeholder for ' + fullName(card))">
                        @if (photoUrlFor(card.student.id); as photoUrl) {
                          <img class="id-card-photo-img" [src]="photoUrl" [alt]="'Photo of ' + fullName(card)">
                        } @else {
                          <span class="id-card-photo-initials" aria-hidden="true">{{ studentInitials(card) }}</span>
                          <span class="id-card-photo-caption" aria-hidden="true">Photo</span>
                        }
                      </div>
                      <div class="id-card-identity">
                        <h3 class="id-card-name">{{ fullName(card) }}</h3>
                        <div class="id-card-placement">
                          @if (gradeSection(card); as placement) { <span class="id-card-pill">{{ placement }}</span> }
                          @if (card.student.academic_year) { <span class="id-card-pill year">{{ card.student.academic_year }}</span> }
                        </div>
                      </div>
                    </div>
                    <dl class="id-card-details">
                      <div><dt>Registration No.</dt><dd>{{ card.student.registration_number }}</dd></div>
                      <div><dt>Card Number</dt><dd class="id-card-code">{{ card.card_number }}</dd></div>
                      <div><dt>Issued</dt><dd>{{ card.issued_on | date:'mediumDate' }}</dd></div>
                      <div><dt>Expires</dt><dd>{{ card.expires_on ? (card.expires_on | date:'mediumDate') : 'No expiry' }}</dd></div>
                    </dl>
                    <footer class="id-card-footer">
                      <span>School Student ID</span>
                      @if (card.issued_by?.name) { <span>Issued by {{ card.issued_by.name }}</span> }
                    </footer>
                  </article>
                  <div class="id-card-item-actions">
                    <button
                      type="button"
                      class="secondary id-card-print-btn"
                      [attr.aria-label]="'Print ID card for ' + fullName(card)"
                      (click)="printSingleCard(card)"
                      [disabled]="bulkCardLoading()">
                      Print
                    </button>
                  </div>
                </div>
              }</div>
              <p class="help">Page {{ bulkCardPage() }} of {{ bulkCardLastPage() }} · {{ bulkCardTotal() }} active cards. Only issued cards are printed; this action does not issue or replace cards.</p>
              @if (bulkCardLastPage() > 1) { <div class="wide form-actions"><button type="button" class="secondary" (click)="loadBulkCards(bulkCardPage() - 1)" [disabled]="bulkCardPage() <= 1 || bulkCardLoading()">Previous</button><button type="button" class="secondary" (click)="loadBulkCards(bulkCardPage() + 1)" [disabled]="bulkCardPage() >= bulkCardLastPage() || bulkCardLoading()">Next</button></div> }
            }
          </section>
        }
      } @else if (isParent()) {
        <section class="panel">
          <label>Linked child<select name="linkedChild" [(ngModel)]="selectedStudentId" (ngModelChange)="loadRecords()">
            <option [ngValue]="null">Choose a child</option>
            @for (student of students(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</option> }
          </select></label>
          @if (!students().length && !busy()) { <p class="empty">No linked student accounts were found.</p> }
        </section>
      } @else if (isStudent()) {
        @if (students()[0]; as student) { <section class="panel"><p class="student-name">{{ student.first_name }} {{ student.last_name }} · {{ student.registration_number }}</p></section> }
      }

      @if (selectedStudent(); as student) {
        <section class="panel" id="student-documents-panel">
          <div class="panel-heading docs-panel-heading">
            <div><p class="eyebrow">{{ student.registration_number }}</p><h2>Student documents</h2></div>
            <span class="doc-count-pill">{{ documents().length }} {{ documents().length === 1 ? 'record' : 'records' }}</span>
          </div>
          @if (docError() || docNotice()) {
            <div class="doc-feedback-area">
              @if (docError()) { <div class="notice error" role="alert">{{ docError() }}</div> }
              @if (docNotice()) { <div class="notice success" role="status">{{ docNotice() }}</div> }
            </div>
          }
          @if (canUpload()) {
            <form class="doc-upload-card" (ngSubmit)="uploadDocument(documentFile)" aria-label="Upload student document">
              <div class="doc-upload-fields">
                <label class="doc-field">
                  <span>Record category</span>
                  <select name="documentType" [(ngModel)]="documentType" [disabled]="docUploading() || busy() || !eligibleCategories().length" required>
                    <option value="">Choose record category</option>
                    @for (category of eligibleCategories(); track category.code) {
                      <option [value]="category.code">{{ category.label }}</option>
                    }
                  </select>
                </label>
                <label class="doc-field">
                  <span>File (PDF, JPG, or PNG; up to 10 MB)</span>
                  <input #documentFile name="documentFile" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" [disabled]="docUploading() || busy() || !eligibleCategories().length" (change)="selectFile($event)" required>
                  @if (selectedFile()) { <span class="doc-selected-file">Selected: {{ selectedFile()?.name }}</span> }
                </label>
              </div>
              <div class="doc-upload-footer">
                <div class="doc-upload-hints">
                  @if (docUploading()) {
                    <p class="doc-progress-text" role="status">Uploading document… {{ docProgress() !== null ? docProgress() + '%' : '' }}</p>
                  } @else if (!recordsLoading() && !eligibleCategories().length) {
                    <p class="doc-helper-note" role="status">All eligible document categories already have a pending or verified submission. If a document is rejected, its category becomes available again for a corrected upload.</p>
                  } @else {
                    <p class="doc-helper-note">Select a record category and attach a PDF, JPG, or PNG file up to 10 MB.</p>
                  }
                </div>
                <button type="submit" [disabled]="docUploading() || busy() || !eligibleCategories().length || !documentType || !selectedFile()">{{ docUploading() ? 'Uploading…' : 'Upload document' }}</button>
              </div>
            </form>
          }
          @if (recordsLoading()) { <p class="doc-loading-state" role="status">Loading student documents…</p> }
          @else if (!documents().length && !docError()) { <p class="empty doc-empty-state">No documents have been uploaded yet.</p> }
          @if (documents().length) {
            <div class="table-wrap doc-table-wrap">
              <table class="doc-table">
                <thead>
                  <tr><th>Category</th><th>File</th><th>Status</th><th>Review note</th><th>Uploaded</th><th>Actions</th></tr>
                </thead>
                <tbody>
                  @for (document of documents(); track document.id) {
                    <tr>
                      <td data-label="Category" class="doc-col-category">{{ categoryLabel(document) }}</td>
                      <td data-label="File" class="doc-col-file">{{ document.original_name }}</td>
                      <td data-label="Status" class="doc-col-status"><span class="status" [attr.data-tone]="document.status === 'verified' ? 'ok' : document.status === 'rejected' ? 'bad' : 'warn'">{{ documentStatusLabel(document.status) }}</span></td>
                      <td data-label="Review note" class="doc-col-note">{{ document.review_note || '—' }}</td>
                      <td data-label="Uploaded" class="doc-col-date">{{ document.created_at | date:'mediumDate' }}</td>
                      <td data-label="Actions" class="doc-col-actions">
                        <div class="table-actions">
                          <button type="button" class="secondary" (click)="download(document)" [disabled]="busy() || docUploading()">Download</button>
                          @if (canReview() && document.status === 'pending') {
                            <button type="button" (click)="review(document, 'verified')" [disabled]="busy() || docUploading()">Verify</button>
                            <button type="button" class="danger" (click)="review(document, 'rejected')" [disabled]="busy() || docUploading()">Reject</button>
                          }
                        </div>
                      </td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>
          }
        </section>

        <section class="panel" id="student-id-card-panel">
          <div class="panel-heading"><div><p class="eyebrow">Issued by the school</p><h2>Student ID card</h2></div></div>
          @if (idCardError()) { <div class="notice error" role="alert">{{ idCardError() }}</div> }
          @if (idCardNotice()) { <div class="notice success" role="status">{{ idCardNotice() }}</div> }
          @if (photoUploading()) { <p class="help photo-progress" role="status">Uploading photo… {{ photoProgress() !== null ? photoProgress() + '%' : '' }}</p> }
          @if (idCard(); as card) {
            <article class="school-id-card" aria-label="Student ID card">
              <header class="id-card-header">
                <div class="id-card-school">
                  <span class="id-card-emblem" aria-hidden="true">{{ schoolMonogram(card) }}</span>
                  <div class="id-card-school-copy">
                    <span class="id-card-school-name">{{ card.student.school || 'Education Management System' }}</span>
                    <span class="id-card-subtitle">Student Identity Card</span>
                  </div>
                </div>
                <span class="id-card-status" [attr.data-state]="validityState(card)">{{ validityLabel(card) }}</span>
              </header>
              <div class="id-card-body">
                <div class="id-card-photo-slot">
                  <div
                    class="id-card-photo"
                    [class.has-photo]="photoUrlFor(card.student.id) !== null"
                    [class.interactive]="canUploadOwnPhoto(card)"
                    role="img"
                    [attr.aria-label]="photoUrlFor(card.student.id) ? ('Photo of ' + fullName(card)) : ('Photo placeholder for ' + fullName(card))"
                    (click)="openPhotoChooser(card, $event)">
                    @if (photoUrlFor(card.student.id); as photoUrl) {
                      <img class="id-card-photo-img" [src]="photoUrl" [alt]="'Photo of ' + fullName(card)">
                    } @else {
                      <span class="id-card-photo-initials" aria-hidden="true">{{ studentInitials(card) }}</span>
                      <span class="id-card-photo-caption" aria-hidden="true">Photo</span>
                    }
                    @if (canUploadOwnPhoto(card)) {
                      <input
                        #studentPhotoInput
                        class="id-card-photo-input"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        [disabled]="photoUploading()"
                        (change)="onStudentPhotoSelected(card, $event, studentPhotoInput)"
                        aria-label="Upload student photo file">
                    }
                  </div>
                  @if (canUploadOwnPhoto(card)) {
                    <button
                      type="button"
                      class="id-card-photo-trigger"
                      [class.is-uploading]="photoUploading()"
                      [disabled]="busy() || photoUploading()"
                      (click)="openPhotoChooser(card, $event)"
                      [attr.aria-label]="photoUploading() ? 'Uploading student photo' : (card.student.has_photo ? 'Replace student photo' : 'Upload student photo')"
                      [attr.title]="card.student.has_photo ? 'Replace student photo (JPG, PNG, or WEBP up to 5 MB)' : 'Upload student photo (JPG, PNG, or WEBP up to 5 MB)'">
                      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                        <circle cx="12" cy="13" r="4"></circle>
                      </svg>
                    </button>
                  }
                </div>
                <div class="id-card-identity">
                  <h3 class="id-card-name">{{ fullName(card) }}</h3>
                  <div class="id-card-placement">
                    @if (gradeSection(card); as placement) { <span class="id-card-pill">{{ placement }}</span> }
                    @if (card.student.academic_year) { <span class="id-card-pill year">{{ card.student.academic_year }}</span> }
                  </div>
                </div>
              </div>
              <dl class="id-card-details">
                <div><dt>Registration No.</dt><dd>{{ card.student.registration_number }}</dd></div>
                <div><dt>Card Number</dt><dd class="id-card-code">{{ card.card_number }}</dd></div>
                <div><dt>Issued</dt><dd>{{ card.issued_on | date:'mediumDate' }}</dd></div>
                <div><dt>Expires</dt><dd>{{ card.expires_on ? (card.expires_on | date:'mediumDate') : 'No expiry' }}</dd></div>
              </dl>
              <footer class="id-card-footer">
                <span>School Student ID</span>
                @if (card.issued_by?.name) { <span>Issued by {{ card.issued_by.name }}</span> }
              </footer>
            </article>
            @if (isRecordOfficer()) {
              <div class="id-card-item-actions single-card-actions">
                <button
                  type="button"
                  class="secondary id-card-print-btn"
                  [attr.aria-label]="'Print ID card for ' + fullName(card)"
                  (click)="printSelectedStudentCard()"
                  [disabled]="busy() || bulkIssueLoading()">
                  Print
                </button>
              </div>
            }
          } @else if (!busy()) { <p class="empty">No current ID card has been issued.</p> }
          @if (canIssue()) {
            <form class="form-grid issue-form" (ngSubmit)="issueIdCard()">
              <p class="help wide">Issuing a replacement automatically revokes the existing active card.</p>
              <label>Issue date<input name="issuedOn" type="date" [(ngModel)]="issuedOn" required></label>
              <label>Expiry date (optional)<input name="expiresOn" type="date" [(ngModel)]="expiresOn"></label>
              <div class="wide"><button type="submit" [disabled]="busy() || bulkIssueLoading()">{{ idCard() ? 'Issue replacement card' : 'Issue ID card' }}</button></div>
            </form>
          }
        </section>
      }
    </main>
  `,
  styleUrls: ['./student-operations.component.scss', './student-records.component.scss'],
})
export class StudentRecordsComponent {
  private readonly auth = inject(AuthService);
  private readonly assessmentApi = inject(AssessmentApiService);
  private readonly studentApi = inject(StudentApiService);
  private readonly recordsApi = inject(StudentRecordsApiService);
  private readonly cdr = inject(ChangeDetectorRef);
  private readonly destroyRef = inject(DestroyRef);

  readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly isSchoolStaff = computed(() => this.isRecordOfficer() || this.isDirector());
  readonly serverCanUpload = signal<boolean | null>(null);
  readonly serverEligibleCategories = signal<StudentDocumentCategoryOption[] | null>(null);
  readonly canUpload = computed(() => {
    const serverAllowed = this.serverCanUpload();
    if (serverAllowed !== null) return serverAllowed;
    if (this.isRecordOfficer()) return true;
    return this.isStudent() && this.selectedStudentId !== null && this.students()[0]?.id === this.selectedStudentId;
  });
  readonly canIssue = computed(() => this.isRecordOfficer());
  readonly canReview = computed(() => this.isDirector());
  readonly students = signal<StudentRecordOption[]>([]);
  readonly studentTotal = signal(0);
  readonly documents = signal<StudentDocumentView[]>([]);
  readonly eligibleCategories = computed<StudentDocumentCategoryOption[]>(() => {
    const serverCategories = this.serverEligibleCategories();
    if (serverCategories !== null) return serverCategories;
    const base = this.isRecordOfficer()
      ? [...STUDENT_DOCUMENT_CATEGORY_OPTIONS, ...STAFF_ONLY_CATEGORY_OPTIONS]
      : [...STUDENT_DOCUMENT_CATEGORY_OPTIONS];
    const blocked = new Set(
      this.documents()
        .filter((doc) => doc.status === 'pending' || doc.status === 'verified')
        .map((doc) => doc.document_type),
    );
    return base.filter((category) => (category.code === 'other' && this.isRecordOfficer()) || !blocked.has(category.code));
  });
  readonly recordsLoading = signal(false);
  readonly docUploading = signal(false);
  readonly docProgress = signal<number | null>(null);
  readonly idCard = signal<StudentIdCardView | null>(null);
  readonly bulkCards = signal<StudentIdCardView[]>([]);
  readonly bulkCardPage = signal(1);
  readonly bulkCardLastPage = signal(1);
  readonly bulkCardTotal = signal(0);
  readonly bulkCardLoading = signal(false);
  readonly printingCardId = signal<number | null>(null);
  readonly printingSelectedCard = signal(false);
  readonly selectedBulkStudentIds = signal<number[]>([]);
  readonly bulkIssueLoading = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly docError = signal<string | null>(null);
  readonly docNotice = signal<string | null>(null);
  readonly idCardError = signal<string | null>(null);
  readonly idCardNotice = signal<string | null>(null);
  readonly photoUploading = signal(false);
  readonly photoProgress = signal<number | null>(null);
  readonly photoUrls = signal<Record<number, string>>({});
  readonly bulkIssueError = signal<string | null>(null);
  readonly bulkIssueNotice = signal<string | null>(null);
  readonly activeDialog = signal<ConfirmDialogState | null>(null);
  readonly dialogError = signal<string | null>(null);
  private pendingDialogAction: ((note: string | null) => void) | null = null;
  readonly selectedFile = signal<File | null>(null);

  selectedSchoolId: number | null = null;
  selectedStudentId: number | null = null;
  studentSearch = '';
  documentType = '';
  issuedOn = this.localDateString(new Date());
  expiresOn = '';

  constructor() {
    this.destroyRef.onDestroy(() => {
      this.clearPrintState();
      this.revokeAllPhotos();
    });
    if (this.isSchoolStaff()) {
      this.selectedSchoolId = this.schools()[0]?.id ?? null;
      this.loadStudents();
      if (this.isRecordOfficer() && this.selectedSchoolId !== null) this.loadBulkCards(1);
    } else if (this.isParent()) {
      this.busy.set(true);
      this.assessmentApi.children().subscribe({
        next: (response) => {
          this.students.set(response.data);
          if (this.selectedStudentId === null && response.data.length > 0) {
            this.selectedStudentId = response.data[0].id;
            this.loadRecords();
          } else {
            this.busy.set(false);
          }
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isStudent()) {
      this.busy.set(true);
      this.assessmentApi.myResults().subscribe({
        next: (response) => {
          const student = response.data.student;
          this.students.set([student]);
          this.selectedStudentId = student.id;
          this.loadRecords();
        },
        error: (error: unknown) => this.fail(error),
      });
    }
  }

  selectedStudent(): StudentRecordOption | undefined {
    return this.students().find((student) => student.id === this.selectedStudentId);
  }

  schoolChanged(): void {
    this.students.set([]);
    this.studentTotal.set(0);
    this.selectedStudentId = null;
    this.clearRecords();
    this.selectedBulkStudentIds.set([]);
    this.loadStudents();
    this.bulkCards.set([]);
    this.bulkCardTotal.set(0);
    if (this.isRecordOfficer() && this.selectedSchoolId !== null) this.loadBulkCards(1);
  }

  loadStudents(): void {
    const schoolId = this.selectedSchoolId;
    if (!schoolId || !this.isSchoolStaff()) return;
    this.busy.set(true);
    this.error.set(null);
    const filters = this.isRecordOfficer()
      ? { search: this.studentSearch || undefined, per_page: 100 }
      : { school_id: schoolId, search: this.studentSearch || undefined, per_page: 100 };
    this.studentApi.list(filters).subscribe({
      next: (response) => {
        this.students.set(response.data);
        this.studentTotal.set(response.meta.total);
        const visibleStudentIds = new Set(response.data.map((student) => student.id));
        this.selectedBulkStudentIds.update((selectedIds) => selectedIds.filter((id) => visibleStudentIds.has(id)));
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  loadRecords(): void {
    const studentId = this.selectedStudentId;
    this.clearRecords();
    if (!studentId) return;
    this.busy.set(true);
    this.recordsLoading.set(true);
    this.error.set(null);
    forkJoin({
      documents: this.recordsApi.documents(studentId),
      idCard: this.recordsApi.currentIdCard(studentId),
    }).subscribe({
      next: (response) => {
        this.documents.set(response.documents.data);
        this.serverCanUpload.set(response.documents.can_upload ?? null);
        this.serverEligibleCategories.set(response.documents.eligible_categories ?? null);
        this.syncSelectedDocumentType();
        const card = response.idCard.data;
        this.idCard.set(card);
        if (card?.student.has_photo) {
          this.loadStudentPhoto(card.student.id);
        }
        this.recordsLoading.set(false);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        this.recordsLoading.set(false);
        this.fail(error);
      },
    });
  }

  refresh(): void {
    if (this.isSchoolStaff()) {
      this.loadStudents();
      if (this.isRecordOfficer() && this.selectedSchoolId !== null) this.loadBulkCards(this.bulkCardPage());
      return;
    }
    if (this.selectedStudentId) this.loadRecords();
  }

  selectFile(event: Event): void {
    const input = event.target;
    const file = input instanceof HTMLInputElement ? input.files?.[0] ?? null : null;
    this.selectedFile.set(file);
    this.docError.set(null);
    this.error.set(null);
    if (file) {
      const fileError = this.validateDocumentFile(file);
      if (fileError) {
        this.docError.set(fileError);
      }
    }
  }

  uploadDocument(fileInput?: HTMLInputElement): void {
    if (this.docUploading()) return;
    const studentId = this.selectedStudentId;
    const category = this.documentType;
    const file = this.selectedFile();
    if (!studentId) {
      this.docError.set('Choose a student first.');
      return;
    }
    if (!category || !this.eligibleCategories().some((item) => item.code === category)) {
      this.docError.set('Choose an eligible record category.');
      return;
    }
    if (!file) {
      this.docError.set('Choose a PDF, JPG, or PNG file to upload.');
      return;
    }
    const fileError = this.validateDocumentFile(file);
    if (fileError) {
      this.docError.set(fileError);
      return;
    }

    this.docUploading.set(true);
    this.docProgress.set(0);
    this.docError.set(null);
    this.docNotice.set(null);

    if (typeof this.recordsApi.uploadDocumentWithProgress === 'function') {
      this.recordsApi.uploadDocumentWithProgress(studentId, category, file).subscribe({
        next: (httpEvent) => {
          if (httpEvent.type === HttpEventType.UploadProgress) {
            if (httpEvent.total && httpEvent.total > 0) {
              this.docProgress.set(Math.min(100, Math.round((100 * httpEvent.loaded) / httpEvent.total)));
            }
            return;
          }
          if (httpEvent.type === HttpEventType.Response) {
            this.finishDocumentUpload(fileInput);
          }
        },
        error: (error: unknown) => {
          this.docUploading.set(false);
          this.docProgress.set(null);
          this.docError.set(this.errorMessage(error));
        },
      });
      return;
    }

    this.recordsApi.uploadDocument(studentId, category, file).subscribe({
      next: () => this.finishDocumentUpload(fileInput),
      error: (error: unknown) => {
        this.docUploading.set(false);
        this.docProgress.set(null);
        this.docError.set(this.errorMessage(error));
      },
    });
  }

  private finishDocumentUpload(fileInput?: HTMLInputElement): void {
    this.docUploading.set(false);
    this.docProgress.set(null);
    this.selectedFile.set(null);
    if (fileInput) fileInput.value = '';
    this.docNotice.set('Document uploaded and sent for review.');
    this.notice.set('Document uploaded and sent for review.');
    this.loadRecords();
  }

  private validateDocumentFile(file: File): string | null {
    if (file.size <= 0) {
      return 'The selected file is empty.';
    }
    if (file.size > 10 * 1024 * 1024) {
      return 'The file must be 10 MB or smaller.';
    }
    const extension = file.name.split('.').pop()?.toLocaleLowerCase() ?? '';
    const allowedExtensions = new Set(['pdf', 'jpg', 'jpeg', 'png']);
    const allowedMimeTypes = new Set(['application/pdf', 'image/jpeg', 'image/png']);
    if (!allowedExtensions.has(extension) || (file.type && !allowedMimeTypes.has(file.type))) {
      return 'Choose a PDF, JPG, or PNG file.';
    }
    return null;
  }

  private syncSelectedDocumentType(): void {
    const eligible = this.eligibleCategories();
    if (!eligible.some((item) => item.code === this.documentType)) {
      this.documentType = eligible[0]?.code ?? '';
    }
  }

  categoryLabel(document: StudentDocumentView): string {
    if (document.category_label) return document.category_label;
    const match = [...STUDENT_DOCUMENT_CATEGORY_OPTIONS, ...STAFF_ONLY_CATEGORY_OPTIONS]
      .find((item) => item.code === document.document_type);
    if (match) return match.label;
    return document.document_type
      .split('_')
      .filter(Boolean)
      .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
      .join(' ');
  }

  documentStatusLabel(status: StudentDocumentView['status']): string {
    if (status === 'verified') return 'Verified';
    if (status === 'rejected') return 'Rejected';
    return 'Pending';
  }

  download(document: StudentDocumentView): void {
    this.busy.set(true);
    this.docError.set(null);
    this.recordsApi.downloadDocument(document.id).subscribe({
      next: (file) => {
        const objectUrl = URL.createObjectURL(file);
        const link = window.document.createElement('a');
        link.href = objectUrl;
        link.download = document.original_name;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.docError.set(this.errorMessage(error));
      },
    });
  }

  review(document: StudentDocumentView, decision: 'verified' | 'rejected'): void {
    if (decision === 'rejected') {
      this.dialogError.set(null);
      this.activeDialog.set({
        eyebrow: 'Reject student document',
        title: `Reject ${document.original_name}?`,
        message: 'Enter a clear reason so a corrected copy can be uploaded.',
        confirmLabel: 'Reject document',
        tone: 'danger',
        showNote: true,
        noteLabel: 'Reason for rejection',
        notePlaceholder: 'Explain why this document is rejected',
        noteRequired: true,
      });
      this.pendingDialogAction = (note) => this.performDocumentReview(document, decision, note);
      return;
    }

    this.performDocumentReview(document, decision, null);
  }

  private performDocumentReview(document: StudentDocumentView, decision: 'verified' | 'rejected', reviewNote: string | null): void {
    this.busy.set(true);
    this.dialogError.set(null);
    this.docError.set(null);
    this.docNotice.set(null);
    this.recordsApi.reviewDocument(document.id, decision, reviewNote).subscribe({
      next: () => {
        this.busy.set(false);
        this.closeDialog();
        const message = decision === 'verified' ? 'Document verified.' : 'Document rejected.';
        this.docNotice.set(message);
        this.notice.set(message);
        this.loadRecords();
      },
      error: (error: unknown) => {
        const message = this.errorMessage(error);
        this.busy.set(false);
        if (this.activeDialog() !== null) {
          this.dialogError.set(message);
        } else {
          this.docError.set(message);
        }
      },
    });
  }

  issueIdCard(): void {
    const studentId = this.selectedStudentId;
    if (!studentId || !this.issuedOn) {
      this.idCardError.set('Choose a student and issue date.');
      return;
    }
    if (this.expiresOn && this.expiresOn <= this.issuedOn) {
      this.idCardError.set('The expiry date must be after the issue date.');
      return;
    }
    if (this.idCard()) {
      this.dialogError.set(null);
      this.activeDialog.set({
        eyebrow: 'Replace active ID card',
        title: 'Revoke active card and issue a replacement?',
        message: 'Issuing a replacement card will automatically revoke the student’s current active ID card.',
        confirmLabel: 'Issue replacement card',
        tone: 'primary',
      });
      this.pendingDialogAction = () => this.performIssueIdCard(studentId);
      return;
    }

    this.performIssueIdCard(studentId);
  }

  private performIssueIdCard(studentId: number): void {
    this.busy.set(true);
    this.dialogError.set(null);
    this.idCardError.set(null);
    this.idCardNotice.set(null);
    this.recordsApi.issueIdCard(studentId, this.issuedOn, this.expiresOn || null).subscribe({
      next: () => {
        this.busy.set(false);
        this.closeDialog();
        this.idCardNotice.set('Student ID card issued.');
        this.notice.set('Student ID card issued.');
        this.loadRecords();
        if (this.isRecordOfficer() && this.selectedSchoolId !== null) this.loadBulkCards(1);
      },
      error: (error: unknown) => {
        const message = this.errorMessage(error);
        this.busy.set(false);
        if (this.activeDialog() !== null) {
          this.dialogError.set(message);
        } else {
          this.idCardError.set(message);
        }
      },
    });
  }

  toggleBulkStudent(studentId: number, event: Event): void {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;

    this.selectedBulkStudentIds.update((selectedIds) => {
      if (!target.checked) return selectedIds.filter((id) => id !== studentId);
      return selectedIds.includes(studentId) ? selectedIds : [...selectedIds, studentId];
    });
  }

  issueBulkIdCards(): void {
    const schoolId = this.selectedSchoolId;
    const studentIds = this.selectedBulkStudentIds();
    if (!schoolId || studentIds.length === 0 || !this.issuedOn) {
      this.bulkIssueError.set('Choose one or more students and an issue date.');
      return;
    }
    if (this.expiresOn && this.expiresOn <= this.issuedOn) {
      this.bulkIssueError.set('The expiry date must be after the issue date.');
      return;
    }

    this.dialogError.set(null);
    this.activeDialog.set({
      eyebrow: 'Confirm bulk issuance',
      title: `Issue ${studentIds.length} student ID card(s)?`,
      message: 'Any existing active ID cards for the selected students will be revoked and replaced.',
      confirmLabel: `Issue ${studentIds.length} card(s)`,
      tone: 'primary',
    });
    this.pendingDialogAction = () => {
      this.bulkIssueLoading.set(true);
      this.dialogError.set(null);
      this.bulkIssueError.set(null);
      this.bulkIssueNotice.set(null);
      this.recordsApi.issueBulkIdCards(schoolId, studentIds, this.issuedOn, this.expiresOn || null).subscribe({
        next: (response) => {
          this.bulkIssueLoading.set(false);
          this.closeDialog();
          this.selectedBulkStudentIds.set([]);
          const message = `${response.data.length} ID card(s) issued successfully.`;
          this.bulkIssueNotice.set(message);
          this.notice.set(message);
          this.loadBulkCards(1);
          if (this.selectedStudentId !== null && studentIds.includes(this.selectedStudentId)) this.loadRecords();
        },
        error: (error: unknown) => {
          const message = this.errorMessage(error);
          this.bulkIssueLoading.set(false);
          this.dialogError.set(message);
          this.bulkIssueError.set(message);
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

  loadBulkCards(page: number): void {
    const schoolId = this.selectedSchoolId;
    if (!schoolId || !this.isRecordOfficer()) return;
    this.bulkCardLoading.set(true);
    this.recordsApi.bulkIdCards(schoolId, page).subscribe({
      next: (response) => {
        this.bulkCards.set(response.data);
        this.bulkCardPage.set(response.meta.current_page);
        this.bulkCardLastPage.set(response.meta.last_page);
        this.bulkCardTotal.set(response.meta.total);
        this.bulkCardLoading.set(false);
        for (const card of response.data) {
          if (card.student.has_photo) {
            this.loadStudentPhoto(card.student.id);
          }
        }
      },
      error: (error: unknown) => {
        this.bulkCardLoading.set(false);
        this.error.set(this.errorMessage(error));
      },
    });
  }

  printBulkCards(): void {
    if (this.bulkCards().length === 0) return;
    this.printingCardId.set(null);
    this.printingSelectedCard.set(false);
    this.cdr.detectChanges();
    this.triggerPrint(['ems-id-card-printing']);
  }

  printSingleCard(card: StudentIdCardView): void {
    this.printingSelectedCard.set(false);
    this.printingCardId.set(card.id);
    this.cdr.detectChanges();
    this.triggerPrint(['ems-id-card-printing', 'ems-id-card-single']);
  }

  printSelectedStudentCard(): void {
    if (!this.idCard() || !this.isRecordOfficer()) return;
    this.printingCardId.set(null);
    this.printingSelectedCard.set(true);
    this.cdr.detectChanges();
    this.triggerPrint(['ems-id-card-printing', 'ems-id-card-selected']);
  }

  private triggerPrint(classes: string[]): void {
    this.clearPrintClasses();
    window.document.body.classList.add(...classes);
    window.addEventListener('afterprint', () => this.clearPrintState(), { once: true });
    window.print();
  }

  private clearPrintClasses(): void {
    window.document.body.classList.remove('ems-id-card-printing', 'ems-id-card-single', 'ems-id-card-selected');
  }

  private clearPrintState(): void {
    this.clearPrintClasses();
    this.printingCardId.set(null);
    this.printingSelectedCard.set(false);
  }

  fullName(card: StudentIdCardView): string {
    return [card.student.first_name, card.student.middle_name, card.student.last_name]
      .filter((part): part is string => Boolean(part && part.trim()))
      .join(' ');
  }

  studentInitials(card: StudentIdCardView): string {
    const parts = [card.student.first_name, card.student.last_name].filter(Boolean);
    return parts.map((part) => part.trim().charAt(0).toUpperCase()).join('') || 'ST';
  }

  schoolMonogram(card: StudentIdCardView): string {
    const school = (card.student.school ?? 'EMS').trim();
    const words = school.split(/\s+/).filter(Boolean);
    if (words.length >= 2) {
      return `${words[0].charAt(0)}${words[1].charAt(0)}`.toUpperCase();
    }
    return school.slice(0, 2).toUpperCase();
  }

  gradeSection(card: StudentIdCardView): string | null {
    const gradeOrClass = (card.student.grade || card.student.school_class || '').trim();
    const rawSection = (card.student.section || '').trim();
    const formattedSection = rawSection
      ? (/^section\b/i.test(rawSection) ? rawSection : `Section ${rawSection}`)
      : '';
    if (gradeOrClass && formattedSection) {
      return `${gradeOrClass} · ${formattedSection}`;
    }
    return gradeOrClass || formattedSection || null;
  }

  validityState(card: StudentIdCardView): 'active' | 'expired' | 'revoked' {
    if (card.status === 'revoked') return 'revoked';
    if (card.status === 'expired') return 'expired';
    if (card.expires_on && card.expires_on < this.localDateString(new Date())) return 'expired';
    return 'active';
  }

  validityLabel(card: StudentIdCardView): string {
    const state = this.validityState(card);
    if (state === 'revoked') return 'Revoked';
    if (state === 'expired') return 'Expired';
    return 'Active';
  }

  private clearRecords(): void {
    this.documents.set([]);
    this.serverCanUpload.set(null);
    this.serverEligibleCategories.set(null);
    this.documentType = '';
    this.recordsLoading.set(false);
    this.docUploading.set(false);
    this.docProgress.set(null);
    this.idCard.set(null);
    this.selectedFile.set(null);
    this.photoUploading.set(false);
    this.photoProgress.set(null);
    this.revokeAllPhotos();
  }

  canUploadOwnPhoto(card: StudentIdCardView): boolean {
    if (!this.isStudent()) return false;
    const loadedStudentId = this.students()[0]?.id ?? this.selectedStudentId;
    return loadedStudentId !== null && card.student.id === loadedStudentId;
  }

  photoUrlFor(studentId: number): string | null {
    return this.photoUrls()[studentId] ?? null;
  }

  openPhotoChooser(card: StudentIdCardView, event: Event): void {
    if (!this.canUploadOwnPhoto(card) || this.busy() || this.photoUploading()) return;
    const target = event.currentTarget;
    const slot = target instanceof HTMLElement ? target.closest('.id-card-photo-slot') : null;
    slot?.querySelector<HTMLInputElement>('.id-card-photo-input')?.click();
  }

  onStudentPhotoSelected(card: StudentIdCardView, event: Event, input?: HTMLInputElement): void {
    if (!this.canUploadOwnPhoto(card)) return;
    const target = event.target;
    const file = target instanceof HTMLInputElement ? target.files?.[0] ?? null : null;
    if (!file) return;

    this.idCardError.set(null);
    this.idCardNotice.set(null);

    const extension = file.name.split('.').pop()?.toLocaleLowerCase() ?? '';
    const allowedMimeTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
    const allowedExtensions = new Set(['jpg', 'jpeg', 'png', 'webp']);
    if (!allowedExtensions.has(extension) || (file.type && !allowedMimeTypes.has(file.type))) {
      this.idCardError.set('Choose a JPG, PNG, or WEBP photo.');
      if (input) input.value = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      this.idCardError.set('The photo must be 5 MB or smaller.');
      if (input) input.value = '';
      return;
    }

    this.photoUploading.set(true);
    this.photoProgress.set(0);
    this.recordsApi.uploadStudentPhoto(card.student.id, file).subscribe({
      next: (httpEvent) => {
        if (httpEvent.type === HttpEventType.UploadProgress) {
          if (httpEvent.total && httpEvent.total > 0) {
            this.photoProgress.set(Math.min(100, Math.round((100 * httpEvent.loaded) / httpEvent.total)));
          }
          return;
        }
        if (httpEvent.type === HttpEventType.Response) {
          this.photoUploading.set(false);
          this.photoProgress.set(null);
          if (input) input.value = '';
          this.setPhotoObjectUrl(card.student.id, URL.createObjectURL(file));
          this.idCard.update((current) => current && current.student.id === card.student.id
            ? {
                ...current,
                student: {
                  ...current.student,
                  has_photo: true,
                  photo_updated_at: httpEvent.body?.data?.photo_updated_at ?? current.student.photo_updated_at ?? null,
                },
              }
            : current);
          const message = httpEvent.body?.message ?? 'Student photo updated.';
          this.idCardNotice.set(message);
          this.notice.set(message);
          this.loadStudentPhoto(card.student.id);
        }
      },
      error: (error: unknown) => {
        this.photoUploading.set(false);
        this.photoProgress.set(null);
        if (input) input.value = '';
        this.idCardError.set(this.errorMessage(error));
      },
    });
  }

  private loadStudentPhoto(studentId: number): void {
    this.recordsApi.studentPhoto(studentId).subscribe({
      next: (blob) => {
        this.setPhotoObjectUrl(studentId, URL.createObjectURL(blob));
      },
      error: () => {
        // Keep initials placeholder if photo cannot be loaded
      },
    });
  }

  private setPhotoObjectUrl(studentId: number, objectUrl: string): void {
    const previous = this.photoUrls()[studentId];
    if (previous && previous !== objectUrl) {
      URL.revokeObjectURL(previous);
    }
    this.photoUrls.update((urls) => ({ ...urls, [studentId]: objectUrl }));
  }

  private revokeAllPhotos(): void {
    for (const url of Object.values(this.photoUrls())) {
      URL.revokeObjectURL(url);
    }
    this.photoUrls.set({});
  }

  private hasRole(role: string): boolean {
    return this.user()?.roles.includes(role) ?? false;
  }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.errorMessage(error));
  }

  private errorMessage(error: unknown): string {
    if (!(error instanceof HttpErrorResponse)) return 'The student records request could not be completed.';
    if (typeof error.error === 'object' && error.error !== null) {
      const body = error.error as Record<string, unknown>;
      const validationErrors = body['errors'];
      if (typeof validationErrors === 'object' && validationErrors !== null) {
        const messages = Object.values(validationErrors).flatMap((value) => Array.isArray(value)
          ? value.filter((message): message is string => typeof message === 'string')
          : []);
        if (messages.length) return messages.join(' ');
      }
      if (typeof body['message'] === 'string') return body['message'];
    }
    return 'The student records request could not be completed.';
  }

  private localDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
  }
}
