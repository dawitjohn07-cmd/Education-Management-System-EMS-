import { HttpErrorResponse } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { StudentApiService, StudentView } from '../students/student-api.service';
import { CommunicationApiService, CommunicationRecipient, EmsAnnouncement, EmsMessage } from './communication-api.service';

@Component({
  selector: 'app-communication-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School community</p><h1>Messages</h1><p class="page-description">Send direct messages and read school announcements for your authorized classes and schools.</p></div><button type="button" class="secondary" (click)="refresh()">Refresh</button></header>
      @if (busy()) { <p role="status">Loading messages…</p> }

      @if (canPublish()) {
        <section class="panel"><h2>Publish school announcement</h2>
          @if (announcementError()) { <p class="notice error" role="alert">{{ announcementError() }}</p> }
          @if (announcementNotice()) { <p class="notice success" role="status">{{ announcementNotice() }}</p> }
          <form class="form-grid" (ngSubmit)="publish()">
          @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ schools()[0]?.name ?? 'Not assigned' }}</strong></p> } @else { <label>School<select name="school" [(ngModel)]="announcement.school_id" required><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          <label>Title<input name="title" maxlength="180" [(ngModel)]="announcement.title" required></label>
          <label class="wide">Message<textarea name="announcement_body" rows="3" maxlength="10000" [(ngModel)]="announcement.body" required></textarea></label>
          <fieldset class="wide"><legend>Audience</legend>@for (role of audienceOptions; track role) { <label class="check"><input type="checkbox" [checked]="announcement.audience_roles.includes(role)" (change)="toggleAudience(role, $event)">{{ role.replace('_', ' ') }}</label> }</fieldset>
          <button type="submit" [disabled]="busy()">Publish announcement</button>
        </form></section>
      }

      @if (canMessage()) {
        <section class="panel"><h2>Send a message</h2>
          @if (messageError()) { <p class="notice error" role="alert">{{ messageError() }}</p> }
          @if (messageNotice()) { <p class="notice success" role="status">{{ messageNotice() }}</p> }
          <div class="form-grid">
          @if (isTeacher()) {
            <label>Assigned class and subject<select name="teachingAssignment" [(ngModel)]="selectedAssignmentKey" (ngModelChange)="loadTeacherRoster()"><option value="">Choose class</option>@for (item of assignments(); track key(item)) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label>
            <label>Student<select name="teacherStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (student of roster(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</option> }</select></label>
          } @else if (isDirector()) {
            <label>Student<select name="directorStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (student of directorStudents(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}@if (schoolNameForStudent(student); as schoolName) { — {{ schoolName }} }</option> }</select></label>
          } @else {
            <label>{{ isParent() ? 'Linked child' : 'Student profile' }}<select name="linkedStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (child of linkedStudents(); track child.id) { <option [ngValue]="child.id">{{ child.registration_number }} · {{ child.first_name }} {{ child.last_name }}@if (schoolNameForStudent(child); as schoolName) { — {{ schoolName }} }</option> }</select></label>
          }
          @if ((isParent() || isStudent()) && selectedStudentContext(); as context) {
            <p class="school-scope-label wide" data-testid="compose-student-school-context">
              {{ isParent() ? 'Child' : 'Student' }}: <strong>{{ context.studentLabel }}</strong>@if (context.schoolName) { · School: <strong>{{ context.schoolName }}</strong> }
            </p>
          }
          <label>Recipient<select name="recipient" [(ngModel)]="recipientId" [disabled]="!recipients().length" required><option [ngValue]="null">Choose {{ (isTeacher() || isDirector()) ? 'student or parent' : 'director or teacher' }}</option>@for (recipient of recipients(); track recipient.id) { <option [ngValue]="recipient.id">{{ recipient.name }} · {{ roleLabel(recipient.role) }}@if (recipient.school_name) { ({{ recipient.school_name }}) }</option> }</select></label>
          <label class="wide">Message<textarea name="messageBody" rows="3" maxlength="5000" [(ngModel)]="messageBody" required></textarea></label>
          <button type="button" [disabled]="busy() || !studentId || !recipientId || !messageBody.trim()" (click)="sendMessage()">Send message</button>
        </div></section>
      }

      <section class="panel"><h2>Announcements <small>{{ announcements().length }}</small></h2>
        @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
        @if (!announcements().length && !busy()) { <p class="empty">No announcements are available for your role and school.</p> }
        @for (item of announcements(); track item.id) { <article class="panel"><p class="eyebrow">{{ item.school.name }} · {{ item.audience_roles.join(', ') }}</p><h3>{{ item.title }}</h3><p>{{ item.body }}</p><p class="help">{{ item.author.name }} · {{ item.published_at | date:'medium' }}</p></article> }
      </section>

      <section class="panel"><h2>Messages <small>{{ messages().length }}</small></h2>
        @if (!messages().length && !busy()) { <p class="empty">No messages yet.</p> }
        @for (item of messages(); track item.id) { <article class="panel"><p class="eyebrow">@if (item.school?.name) { {{ item.school?.name }} · }{{ item.student.first_name }} {{ item.student.last_name }} · {{ item.created_at | date:'medium' }}</p><p><strong>{{ item.sender.name }}</strong> → {{ item.recipient.name }}</p><p>{{ item.body }}</p>
          <div class="actions">
            @if (item.recipient.id === userId() && !item.read_at) { <button type="button" class="secondary" (click)="markRead(item)">Mark as read</button> } @else if (item.read_at) { <span class="help">Read</span> }
            @if (canReplyTo(item)) { <button type="button" class="secondary" (click)="startReply(item)">Reply</button> }
          </div>
          @if (replyingMessageId() === item.id) {
            <div class="form-grid" style="margin-top: 0.75rem;">
              <p class="school-scope-label wide">Replying to <strong>{{ replyRecipientName(item) }}</strong> about {{ item.student.first_name }} {{ item.student.last_name }}@if (item.school?.name) { ({{ item.school?.name }}) }</p>
              @if (replyError()) { <p class="notice error wide" role="alert">{{ replyError() }}</p> }
              <label class="wide">Reply message<textarea name="replyBody" rows="3" maxlength="5000" [(ngModel)]="replyBody" required></textarea></label>
              <div class="actions wide">
                <button type="button" [disabled]="busy() || !replyBody.trim()" (click)="sendReply(item)">Send reply</button>
                <button type="button" class="secondary" (click)="cancelReply()">Cancel</button>
              </div>
            </div>
          }
        </article> }
      </section>
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class CommunicationWorkspaceComponent {
  private readonly auth = inject(AuthService);
  private readonly assessmentApi = inject(AssessmentApiService);
  private readonly studentApi = inject(StudentApiService);
  private readonly api = inject(CommunicationApiService);
  private readonly user = computed(() => this.auth.currentUser());
  readonly userId = computed(() => this.user()?.id ?? null);
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isTeacher = computed(() => this.hasRole('teacher'));
  readonly isDirector = computed(() => this.hasRole('director'));
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly isStudent = computed(() => this.hasRole('student'));
  readonly isParent = computed(() => this.hasRole('parent'));
  readonly canPublish = computed(() => this.hasRole('director') || this.hasRole('record_officer'));
  readonly canMessage = computed(() => this.isTeacher() || this.isDirector() || this.isStudent() || this.isParent());
  readonly audienceOptions = ['teacher', 'student', 'parent'];
  readonly announcements = signal<EmsAnnouncement[]>([]);
  readonly messages = signal<EmsMessage[]>([]);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly roster = signal<StudentView[]>([]);
  readonly directorStudents = signal<StudentView[]>([]);
  readonly linkedStudents = signal<Array<{ id: number; school_id?: number; registration_number: string; first_name: string; last_name: string; status?: string; school?: { id: number; name: string } | null }>>([]);
  readonly recipients = signal<CommunicationRecipient[]>([]);
  readonly selectedStudentId = signal<number | null>(null);
  readonly selectedStudentSchoolName = signal<string | null>(null);
  readonly replyingMessageId = signal<number | null>(null);
  readonly replyError = signal<string | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly announcementError = signal<string | null>(null);
  readonly announcementNotice = signal<string | null>(null);
  readonly messageError = signal<string | null>(null);
  readonly messageNotice = signal<string | null>(null);
  readonly selectedStudentContext = computed(() => {
    const id = this.selectedStudentId();
    if (!id) return null;
    const student = this.linkedStudents().find((item) => item.id === id);
    if (!student) return null;
    const schoolName = this.selectedStudentSchoolName() ?? this.schoolNameForStudent(student);
    return {
      studentLabel: `${student.registration_number} · ${student.first_name} ${student.last_name}`,
      schoolName,
    };
  });
  selectedAssignmentKey = '';
  studentId: number | null = null;
  recipientId: number | null = null;
  messageBody = '';
  replyBody = '';
  announcement = { school_id: null as number | null, title: '', body: '', audience_roles: ['student', 'parent'] };

  constructor() {
    this.refresh();
    if (this.isTeacher()) {
      this.assessmentApi.options().subscribe({
        next: (response) => this.assignments.set(response.data.assignments),
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isDirector()) {
      if (typeof this.studentApi.list === 'function') {
        this.studentApi.list({ status: 'active', per_page: 100 }).subscribe({
          next: (response) => this.directorStudents.set(response.data),
          error: (error: unknown) => this.fail(error),
        });
      }
    } else if (this.isStudent()) {
      this.assessmentApi.myResults().subscribe({
        next: (response) => {
          const student = response.data.student;
          this.linkedStudents.set([student]);
          this.studentId = student.id;
          this.loadRecipients();
        },
        error: (error: unknown) => this.fail(error),
      });
    } else if (this.isParent()) {
      this.assessmentApi.children().subscribe({
        next: (response) => this.linkedStudents.set(response.data.filter((child) => (child.status ?? 'active') === 'active')),
        error: (error: unknown) => this.fail(error),
      });
    }
    this.announcement.school_id = this.schools()[0]?.id ?? null;
  }

  refresh(): void {
    this.api.announcements().subscribe({
      next: (response) => this.announcements.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
    this.api.messages(this.userId()).subscribe({
      next: (response) => this.messages.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
  }

  key(assignment: AssessmentAssignment): string { return `${assignment.section_id}:${assignment.subject_id}`; }

  loadTeacherRoster(): void {
    const assignment = this.assignments().find((item) => this.key(item) === this.selectedAssignmentKey);
    this.roster.set([]);
    this.studentId = null;
    this.selectedStudentId.set(null);
    this.selectedStudentSchoolName.set(null);
    this.recipients.set([]);
    this.recipientId = null;
    if (!assignment) return;
    const filters = this.isRecordOfficer()
      ? { section_id: assignment.section_id, per_page: 100 }
      : { school_id: assignment.school_id, section_id: assignment.section_id, per_page: 100 };
    this.studentApi.list(filters).subscribe({
      next: (response) => this.roster.set(response.data),
      error: (error: unknown) => this.fail(error),
    });
  }

  loadRecipients(): void {
    this.recipients.set([]);
    this.recipientId = null;
    this.selectedStudentId.set(this.studentId);
    this.selectedStudentSchoolName.set(null);
    if (!this.studentId) return;
    this.api.recipients(this.studentId).subscribe({
      next: (response) => {
        this.recipients.set(response.data);
        const inferredSchool = response.student?.school_name
          ?? response.data.find((item) => Boolean(item.school_name))?.school_name
          ?? null;
        this.selectedStudentSchoolName.set(inferredSchool);
      },
      error: (error: unknown) => {
        const msg = this.extractError(error);
        this.busy.set(false);
        this.messageError.set(msg);
      },
    });
  }

  publish(): void {
    const schoolId = this.announcement.school_id;
    if (schoolId === null || this.announcement.audience_roles.length === 0) return;
    const payload = {
      school_id: schoolId,
      title: this.announcement.title,
      body: this.announcement.body,
      audience_roles: this.announcement.audience_roles,
    };
    this.busy.set(true);
    this.announcementError.set(null);
    this.announcementNotice.set(null);
    this.api.publishAnnouncement(payload).subscribe({
      next: () => {
        this.busy.set(false);
        this.announcementNotice.set('Announcement published.');
        this.notice.set('Announcement published.');
        this.announcement.title = '';
        this.announcement.body = '';
        this.refresh();
      },
      error: (error: unknown) => {
        const msg = this.extractError(error);
        this.busy.set(false);
        this.announcementError.set(msg);
        this.error.set(msg);
      },
    });
  }

  toggleAudience(role: string, event: Event): void {
    const checked = (event.target as HTMLInputElement).checked;
    this.announcement.audience_roles = checked
      ? [...new Set([...this.announcement.audience_roles, role])]
      : this.announcement.audience_roles.filter((item) => item !== role);
  }

  sendMessage(): void {
    if (!this.studentId || !this.recipientId || !this.messageBody.trim()) return;
    this.busy.set(true);
    this.messageError.set(null);
    this.messageNotice.set(null);
    this.api.sendMessage(this.studentId, this.recipientId, this.messageBody.trim()).subscribe({
      next: () => {
        this.busy.set(false);
        this.messageNotice.set('Message sent.');
        this.notice.set('Message sent.');
        this.messageBody = '';
        this.refresh();
      },
      error: (error: unknown) => {
        const msg = this.extractError(error);
        this.busy.set(false);
        this.messageError.set(msg);
        this.error.set(msg);
      },
    });
  }

  markRead(item: EmsMessage): void {
    this.api.markRead(item.id).subscribe({
      next: () => { this.messages.update((items) => items.map((message) => message.id === item.id ? { ...message, read_at: new Date().toISOString() } : message)); },
      error: (error: unknown) => this.fail(error),
    });
  }

  canReplyTo(item: EmsMessage): boolean {
    return this.canMessage() && this.replyTargetId(item) !== null;
  }

  replyRecipientName(item: EmsMessage): string {
    return item.sender.id === this.userId() ? item.recipient.name : item.sender.name;
  }

  startReply(item: EmsMessage): void {
    this.replyingMessageId.set(item.id);
    this.replyBody = '';
    this.replyError.set(null);
  }

  cancelReply(): void {
    this.replyingMessageId.set(null);
    this.replyBody = '';
    this.replyError.set(null);
  }

  sendReply(item: EmsMessage): void {
    const recipientId = this.replyTargetId(item);
    const body = this.replyBody.trim();
    if (!recipientId || !body) return;
    this.busy.set(true);
    this.replyError.set(null);
    this.messageNotice.set(null);
    this.api.sendMessage(item.student_id, recipientId, body).subscribe({
      next: () => {
        this.busy.set(false);
        this.replyingMessageId.set(null);
        this.replyBody = '';
        this.messageNotice.set('Reply sent.');
        this.notice.set('Reply sent.');
        this.refresh();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.replyError.set(this.extractError(error));
      },
    });
  }

  schoolNameForStudent(student: { school_id?: number; school?: { id: number; name: string } | null }): string | null {
    if (student.school?.name) return student.school.name;
    if (!student.school_id) return null;
    return this.schools().find((school) => school.id === student.school_id)?.name ?? null;
  }

  roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  private replyTargetId(item: EmsMessage): number | null {
    const currentId = this.userId();
    if (!currentId) return null;
    const targetId = item.sender.id === currentId ? item.recipient.id : item.sender.id;
    return targetId !== currentId ? targetId : null;
  }

  private hasRole(role: string): boolean { return this.user()?.roles.includes(role) ?? false; }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.error.set(this.extractError(error));
  }

  private extractError(error: unknown): string {
    const response = error as HttpErrorResponse;
    const errors = response.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : response.error?.message ?? 'The communication request could not be completed.';
  }
}
