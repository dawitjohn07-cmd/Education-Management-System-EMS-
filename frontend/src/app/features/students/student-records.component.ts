import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { forkJoin } from 'rxjs';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { StudentApiService } from './student-api.service';
import {
  StudentDocumentView,
  StudentIdCardView,
  StudentRecordOption,
  StudentRecordsApiService,
} from './student-records-api.service';

@Component({
  selector: 'app-student-records',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">Student administration</p><h1>Documents and ID cards</h1></div><button type="button" class="secondary" (click)="refresh()" [disabled]="busy()">Refresh</button></header>
      @if (error()) { <div class="notice error" role="alert">{{ error() }}</div> }
      @if (notice()) { <div class="notice success" role="status">{{ notice() }}</div> }
      @if (busy()) { <p role="status">Loading student records…</p> }

      @if (isSchoolStaff()) {
        <section class="panel filters">
          <label>School<select name="school" [(ngModel)]="selectedSchoolId" (ngModelChange)="schoolChanged()" required>
            <option [ngValue]="null">Choose a school</option>
            @for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }
          </select></label>
          @if (selectedSchoolId) {
            <form class="form-grid" (ngSubmit)="loadStudents()">
              <label>Find a learner<input name="studentSearch" [(ngModel)]="studentSearch" maxlength="120" placeholder="Name or registration number"></label>
              <div class="filter-action"><button type="submit" class="secondary" [disabled]="busy()">Find students</button></div>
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
        <section class="panel">
          <div class="panel-heading"><div><p class="eyebrow">{{ student.registration_number }}</p><h2>Student documents</h2></div><span>{{ documents().length }} record(s)</span></div>
          @if (canUpload()) {
            <form class="form-grid" (ngSubmit)="uploadDocument(documentFile)">
              <label>Document type<select name="documentType" [(ngModel)]="documentType" required>
                <option value="birth_certificate">Birth certificate</option><option value="previous_transcript">Previous transcript</option>
                <option value="medical_record">Medical record</option><option value="identity_document">Identity document</option><option value="other">Other</option>
              </select></label>
              <label>File (PDF, JPG, or PNG; up to 10 MB)<input #documentFile name="documentFile" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" (change)="selectFile($event)" required></label>
              @if (selectedFile()) { <p class="help wide">Selected: {{ selectedFile()?.name }}</p> }
              <div class="wide"><button type="submit" [disabled]="busy() || !selectedFile()">Upload document</button></div>
            </form>
          }
          @if (!documents().length && !busy()) { <p class="empty">No documents are available for this student.</p> }
          @if (documents().length) {
            <div class="table-wrap"><table><thead><tr><th>Type</th><th>File</th><th>Status</th><th>Review note</th><th>Added</th><th>Actions</th></tr></thead><tbody>
              @for (document of documents(); track document.id) {
              <tr><td>{{ document.document_type.replaceAll('_', ' ') }}</td><td>{{ document.original_name }}</td><td><span class="status">{{ document.status }}</span></td><td>{{ document.review_note || '—' }}</td><td>{{ document.created_at | date:'mediumDate' }}</td>
                  <td class="record-actions"><button type="button" class="secondary" (click)="download(document)" [disabled]="busy()">Download</button>
                    @if (canReview() && document.status === 'pending') { <button type="button" (click)="review(document, 'verified')" [disabled]="busy()">Verify</button><button type="button" class="danger" (click)="review(document, 'rejected')" [disabled]="busy()">Reject</button> }
                  </td>
                </tr>
              }
            </tbody></table></div>
          }
        </section>

        <section class="panel">
          <div class="panel-heading"><div><p class="eyebrow">Issued by the school</p><h2>Student ID card</h2></div></div>
          @if (idCard(); as card) {
            <article class="id-card"><p class="eyebrow">{{ card.student.school || 'Education Management System' }}</p><h3>{{ card.student.first_name }} {{ card.student.middle_name || '' }} {{ card.student.last_name }}</h3>
              <p>{{ card.student.registration_number }}</p><p>Card number: <strong>{{ card.card_number }}</strong></p>
              <p>Issued {{ card.issued_on | date:'mediumDate' }}@if (card.expires_on) { · Expires {{ card.expires_on | date:'mediumDate' }} }</p>
            </article>
          } @else if (!busy()) { <p class="empty">No current ID card has been issued.</p> }
          @if (canIssue()) {
            <form class="form-grid issue-form" (ngSubmit)="issueIdCard()">
              <p class="help wide">Issuing a replacement automatically revokes the existing active card.</p>
              <label>Issue date<input name="issuedOn" type="date" [(ngModel)]="issuedOn" required></label>
              <label>Expiry date (optional)<input name="expiresOn" type="date" [(ngModel)]="expiresOn"></label>
              <div class="wide"><button type="submit" [disabled]="busy()">{{ idCard() ? 'Issue replacement card' : 'Issue ID card' }}</button></div>
            </form>
          }
        </section>
      }
    </main>
  `,
  styleUrl: './student-operations.component.scss',
})
export class StudentRecordsComponent {
  private readonly auth = inject(AuthService);
  private readonly assessmentApi = inject(AssessmentApiService);
  private readonly studentApi = inject(StudentApiService);
  private readonly recordsApi = inject(StudentRecordsApiService);

  readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly isSchoolStaff = computed(() => this.isRecordOfficer() || this.isDirector());
  readonly canUpload = computed(() => this.isRecordOfficer());
  readonly canIssue = computed(() => this.isRecordOfficer());
  readonly canReview = computed(() => this.isDirector());
  readonly students = signal<StudentRecordOption[]>([]);
  readonly studentTotal = signal(0);
  readonly documents = signal<StudentDocumentView[]>([]);
  readonly idCard = signal<StudentIdCardView | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly selectedFile = signal<File | null>(null);

  selectedSchoolId: number | null = null;
  selectedStudentId: number | null = null;
  studentSearch = '';
  documentType: StudentDocumentView['document_type'] = 'birth_certificate';
  issuedOn = this.localDateString(new Date());
  expiresOn = '';

  constructor() {
    if (this.isSchoolStaff()) {
      this.selectedSchoolId = this.schools()[0]?.id ?? null;
      this.loadStudents();
    } else if (this.isParent()) {
      this.busy.set(true);
      this.assessmentApi.children().subscribe({
        next: (response) => {
          this.students.set(response.data);
          this.busy.set(false);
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
    this.loadStudents();
  }

  loadStudents(): void {
    const schoolId = this.selectedSchoolId;
    if (!schoolId || !this.isSchoolStaff()) return;
    this.busy.set(true);
    this.error.set(null);
    this.studentApi.list({ school_id: schoolId, search: this.studentSearch || undefined, per_page: 100 }).subscribe({
      next: (response) => {
        this.students.set(response.data);
        this.studentTotal.set(response.meta.total);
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
    this.error.set(null);
    forkJoin({
      documents: this.recordsApi.documents(studentId),
      idCard: this.recordsApi.currentIdCard(studentId),
    }).subscribe({
      next: (response) => {
        this.documents.set(response.documents.data);
        this.idCard.set(response.idCard.data);
        this.busy.set(false);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  refresh(): void {
    if (this.isSchoolStaff()) {
      this.loadStudents();
      return;
    }
    if (this.selectedStudentId) this.loadRecords();
  }

  selectFile(event: Event): void {
    const input = event.target;
    this.selectedFile.set(input instanceof HTMLInputElement ? input.files?.[0] ?? null : null);
    this.error.set(null);
  }

  uploadDocument(fileInput?: HTMLInputElement): void {
    const studentId = this.selectedStudentId;
    const file = this.selectedFile();
    if (!studentId || !file) {
      this.error.set('Choose a student and a document file first.');
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      this.error.set('The file must be 10 MB or smaller.');
      return;
    }
    const extension = file.name.split('.').pop()?.toLocaleLowerCase();
    if (!extension || !['pdf', 'jpg', 'jpeg', 'png'].includes(extension)) {
      this.error.set('Choose a PDF, JPG, or PNG file.');
      return;
    }

    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.recordsApi.uploadDocument(studentId, this.documentType, file).subscribe({
      next: () => {
        this.busy.set(false);
        this.selectedFile.set(null);
        if (fileInput) fileInput.value = '';
        this.notice.set('Document uploaded and sent for review.');
        this.loadRecords();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  download(document: StudentDocumentView): void {
    this.busy.set(true);
    this.error.set(null);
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
      error: (error: unknown) => this.fail(error),
    });
  }

  review(document: StudentDocumentView, decision: 'verified' | 'rejected'): void {
    let reviewNote: string | null = null;
    if (decision === 'rejected') {
      const note = window.prompt('Enter a reason for rejecting this document:');
      if (!note?.trim()) return;
      reviewNote = note.trim();
    }

    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.recordsApi.reviewDocument(document.id, decision, reviewNote).subscribe({
      next: () => {
        this.busy.set(false);
        this.notice.set(decision === 'verified' ? 'Document verified.' : 'Document rejected.');
        this.loadRecords();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  issueIdCard(): void {
    const studentId = this.selectedStudentId;
    if (!studentId || !this.issuedOn) {
      this.error.set('Choose a student and issue date.');
      return;
    }
    if (this.idCard() && !window.confirm('This will revoke the active card and issue a replacement. Continue?')) return;

    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.recordsApi.issueIdCard(studentId, this.issuedOn, this.expiresOn || null).subscribe({
      next: () => {
        this.busy.set(false);
        this.notice.set('Student ID card issued.');
        this.loadRecords();
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  private clearRecords(): void {
    this.documents.set([]);
    this.idCard.set(null);
    this.selectedFile.set(null);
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
