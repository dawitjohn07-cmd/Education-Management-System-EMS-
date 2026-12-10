import { HttpErrorResponse } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, computed, HostListener, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentAssignment } from '../assessments/assessment.models';
import { StudentApiService, StudentView } from '../students/student-api.service';
import { CommunicationApiService, CommunicationRecipient, EmsMessage } from './communication-api.service';

export interface MessageThread {
  key: string;
  schoolId: number;
  schoolName: string | null;
  studentId: number | null;
  studentName: string;
  studentRegNo: string;
  otherPartyId: number;
  otherPartyName: string;
  messages: EmsMessage[];
  lastMessage: EmsMessage;
  unreadCount: number;
}

@Component({
  selector: 'app-communication-workspace',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School community</p><h1>Messages</h1><p class="page-description">Send and manage private conversations for your authorized classes and schools.</p></div><button type="button" class="secondary" (click)="refresh()">Refresh</button></header>
      @if (busy()) { <p role="status">Loading messages…</p> }
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }

      @if (canMessage()) {
        <section id="compose-message-section" class="panel"><h2>Send a message</h2>
          @if (messageError()) { <p class="notice error" role="alert">{{ messageError() }}</p> }
          @if (messageNotice()) { <p class="notice success" role="status">{{ messageNotice() }}</p> }
          <div class="form-grid">
          @if (isTeacher()) {
            <label>Assigned class and subject<select name="teachingAssignment" [(ngModel)]="selectedAssignmentKey" (ngModelChange)="loadTeacherRoster()"><option value="">Choose class</option>@for (item of assignments(); track key(item)) { <option [value]="key(item)">{{ item.grade }} · {{ item.school_class }} / {{ item.section }} · {{ item.subject }}</option> }</select></label>
            <label>Student<select name="teacherStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (student of roster(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}</option> }</select></label>
          } @else if (isEducationOfficer()) {
            <label class="wide">Authorized school &amp; Director
              <select name="officerRecipient" [(ngModel)]="selectedOversightRecipientKey" (ngModelChange)="selectOversightRecipient($event)" [disabled]="!recipients().length">
                <option value="">{{ recipients().length ? 'Choose an authorized school Director' : 'No active Directors in your authorized scope' }}</option>
                @for (recipient of recipients(); track (recipient.school_id + ':' + recipient.id)) {
                  <option [value]="recipient.school_id + ':' + recipient.id">{{ recipient.name }} · {{ roleLabel(recipient.role) }}@if (recipient.school_name) { ({{ recipient.school_name }}) }</option>
                }
              </select>
            </label>
          } @else if (isDirector()) {
            <div class="wide">
              <button type="button" [class.secondary]="directorComposeMode() !== 'student'" (click)="setDirectorComposeMode('student')">Student / Parent</button>
              <button type="button" [class.secondary]="directorComposeMode() !== 'officer'" (click)="setDirectorComposeMode('officer')">Education Officer</button>
            </div>
            @if (directorComposeMode() === 'officer') {
              <label class="wide">Authorized Education Officer
                <select name="directorOfficerRecipient" [(ngModel)]="selectedOversightRecipientKey" (ngModelChange)="selectOversightRecipient($event)" [disabled]="!recipients().length">
                  <option value="">{{ recipients().length ? 'Choose an authorized Education Officer' : 'No authorized Education Officers available' }}</option>
                  @for (recipient of recipients(); track (recipient.school_id + ':' + recipient.id)) {
                    <option [value]="recipient.school_id + ':' + recipient.id">{{ recipient.name }} · {{ roleLabel(recipient.role) }}@if (recipient.school_name) { ({{ recipient.school_name }}) }</option>
                  }
                </select>
              </label>
            } @else {
              <label>Student<select name="directorStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (student of directorStudents(); track student.id) { <option [ngValue]="student.id">{{ student.registration_number }} · {{ student.first_name }} {{ student.last_name }}@if (schoolNameForStudent(student); as schoolName) { — {{ schoolName }} }</option> }</select></label>
            }
          } @else {
            <label>{{ isParent() ? 'Linked child' : 'Student profile' }}<select name="linkedStudent" [(ngModel)]="studentId" (ngModelChange)="loadRecipients()"><option [ngValue]="null">Choose student</option>@for (child of linkedStudents(); track child.id) { <option [ngValue]="child.id">{{ child.registration_number }} · {{ child.first_name }} {{ child.last_name }}@if (schoolNameForStudent(child); as schoolName) { — {{ schoolName }} }</option> }</select></label>
          }
          @if ((isParent() || isStudent()) && selectedStudentContext(); as context) {
            <p class="school-scope-label wide" data-testid="compose-student-school-context">
              {{ isParent() ? 'Child' : 'Student' }}: <strong>{{ context.studentLabel }}</strong>@if (context.schoolName) { · School: <strong>{{ context.schoolName }}</strong> }
            </p>
          }
          @if (!isOversightCompose()) {
            <label>Recipient<select name="recipient" [(ngModel)]="recipientId" [disabled]="!recipients().length" required><option [ngValue]="null">Choose {{ (isTeacher() || isDirector()) ? 'student or parent' : 'director or teacher' }}</option>@for (recipient of recipients(); track recipient.id) { <option [ngValue]="recipient.id">{{ recipient.name }} · {{ roleLabel(recipient.role) }}@if (recipient.school_name) { ({{ recipient.school_name }}) }</option> }</select></label>
          }
          <label class="wide">Message<textarea name="messageBody" rows="3" maxlength="5000" [(ngModel)]="messageBody" required></textarea></label>
          <button type="button" [disabled]="busy() || !canSendCurrentCompose()" (click)="sendMessage()">Send message</button>
        </div></section>
      }

      @if (!isDeniedRecordOfficer()) {
        <section class="panel messages-panel">
          <div class="messages-header">
            <h2>Messages <small>{{ conversations().length }} {{ conversations().length === 1 ? 'conversation' : 'conversations' }}</small></h2>
          </div>
          @if (!conversations().length && !busy()) {
            <div class="messages-empty-state">
              <p>No conversations yet.@if (canMessage()) { Use the compose form above to start a message with an authorized teacher, director, student, or parent. }</p>
              @if (canMessage()) {
                <button type="button" class="secondary" (click)="focusComposeSection()">Start a message</button>
              }
            </div>
          }
          @if (conversations().length) {
            <div class="conversation-list" role="list" aria-label="Conversations">
              @for (thread of conversations(); track thread.key) {
                <button
                  type="button"
                  role="listitem"
                  class="ghost conversation-row"
                  [attr.data-conversation-key]="thread.key"
                  [class.active]="isConversationOpen(thread)"
                  [class.unread]="thread.unreadCount > 0"
                  [attr.aria-expanded]="isConversationOpen(thread)"
                  (click)="openConversation(thread, $event)"
                >
                  <span class="chat-avatar" aria-hidden="true">{{ initials(thread.otherPartyName) }}</span>
                  <span class="conversation-main">
                    <span class="conversation-head">
                      <span class="conversation-name">{{ thread.otherPartyName }}</span>
                      <span class="conversation-context">{{ thread.studentName }}@if (thread.schoolName) { · {{ thread.schoolName }} }</span>
                    </span>
                    <p class="conversation-preview">{{ previewSenderPrefix(thread.lastMessage) }}{{ thread.lastMessage.body }}</p>
                  </span>
                  <span class="conversation-aside">
                    <time class="conversation-time" [attr.datetime]="thread.lastMessage.created_at">{{ thread.lastMessage.created_at | date:'short' }}</time>
                    @if (thread.unreadCount > 0) {
                      <span class="thread-unread-pill">{{ thread.unreadCount }} unread</span>
                    } @else {
                      <span class="thread-read-pill">Read</span>
                    }
                  </span>
                </button>
              }
            </div>
          }
        </section>
      }

      @if (activeConversation(); as thread) {
        <div class="chat-modal-backdrop" (click)="onChatModalBackdropClick($event)">
          <section
            id="chat-thread-modal"
            class="chat-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="chat-modal-title"
            aria-describedby="chat-modal-context"
            (keydown)="onChatModalKeydown($event)"
          >
            <header class="chat-modal-header">
              <div class="chat-modal-identity">
                <span class="chat-avatar" aria-hidden="true">{{ initials(thread.otherPartyName) }}</span>
                <div>
                  <h2 id="chat-modal-title">{{ thread.otherPartyName }}</h2>
                  <p id="chat-modal-context" class="chat-modal-subtitle">
                    {{ currentUserLabel() }} ↔ {{ thread.otherPartyName }} · {{ thread.studentName }}@if (thread.studentRegNo) { ({{ thread.studentRegNo }}) }@if (thread.schoolName) { · {{ thread.schoolName }} }
                  </p>
                </div>
              </div>
              <div class="chat-modal-header-actions">
                @if (thread.unreadCount > 0) {
                  <span class="thread-unread-pill">{{ thread.unreadCount }} unread</span>
                } @else {
                  <span class="thread-read-pill">All read</span>
                }
                <button
                  id="chat-modal-close-btn"
                  type="button"
                  class="secondary"
                  aria-label="Close chat window"
                  (click)="closeChatModal()"
                >Close</button>
              </div>
            </header>

            <div id="chat-modal-messages" class="chat-modal-messages" aria-live="polite">
              @for (item of thread.messages; track item.id) {
                <article
                  class="thread-message"
                  [class.sent]="isSentByMe(item)"
                  [class.received]="!isSentByMe(item)"
                  [class.unread]="isMessageUnread(item)"
                  [attr.data-direction]="isSentByMe(item) ? 'sent' : 'received'"
                >
                  <div class="thread-message-meta">
                    <span class="thread-direction-pill" [class.sent]="isSentByMe(item)" [class.received]="!isSentByMe(item)">
                      {{ isSentByMe(item) ? 'You · Sent' : 'Received' }}
                    </span>
                    <span class="thread-message-parties"><strong>{{ item.sender.name }}</strong> → {{ item.recipient.name }}</span>
                    <time class="thread-message-time" [attr.datetime]="item.created_at">{{ item.created_at | date:'medium' }}</time>
                  </div>
                  <p class="thread-message-body">{{ item.body }}</p>
                  <div class="thread-message-footer">
                    @if (isMessageUnread(item)) {
                      <span class="thread-unread-pill">Unread</span>
                      <button type="button" class="secondary" (click)="markRead(item)">Mark as read</button>
                    } @else if (item.read_at) {
                      <span class="thread-read-pill">Read</span>
                    } @else if (isSentByMe(item)) {
                      <span class="thread-read-pill">Sent</span>
                    }
                  </div>
                </article>
              }
            </div>

            @if (canReplyToThread(thread)) {
              <form class="chat-modal-reply" (ngSubmit)="sendThreadReply(thread)">
                @if (replyError()) { <p class="notice error" role="alert">{{ replyError() }}</p> }
                @if (replyNotice()) { <p class="notice success" role="status">{{ replyNotice() }}</p> }
                <div class="chat-reply-row">
                  <textarea
                    name="threadReplyBody"
                    rows="2"
                    maxlength="5000"
                    [value]="replyBody()"
                    (input)="replyBody.set($any($event.target).value)"
                    [attr.aria-label]="'Reply to ' + thread.otherPartyName"
                    [placeholder]="'Reply to ' + thread.otherPartyName + '…'"
                    required
                  ></textarea>
                  <button type="submit" [disabled]="busy() || !replyBody().trim()">Send</button>
                </div>
              </form>
            }
          </section>
        </div>
      }
    </main>
  `,
  styleUrls: ['../students/student-operations.component.scss', './communication-workspace.component.scss'],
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
  readonly isEducationOfficer = computed(() => this.hasRole('education_officer'));
  readonly canMessage = computed(() => this.isTeacher() || this.isDirector() || this.isStudent() || this.isParent() || this.isEducationOfficer());
  readonly isDeniedRecordOfficer = computed(() => this.isRecordOfficer() && !this.canMessage());
  readonly directorComposeMode = signal<'student' | 'officer'>('student');
  readonly isOversightCompose = computed(() => this.isEducationOfficer() || (this.isDirector() && this.directorComposeMode() === 'officer'));
  readonly messages = signal<EmsMessage[]>([]);
  readonly assignments = signal<AssessmentAssignment[]>([]);
  readonly roster = signal<StudentView[]>([]);
  readonly directorStudents = signal<StudentView[]>([]);
  readonly linkedStudents = signal<Array<{ id: number; school_id?: number; registration_number: string; first_name: string; last_name: string; status?: string; school?: { id: number; name: string } | null }>>([]);
  readonly recipients = signal<CommunicationRecipient[]>([]);
  readonly selectedStudentId = signal<number | null>(null);
  readonly selectedStudentSchoolName = signal<string | null>(null);
  readonly selectedConversationKey = signal<string | null>(null);
  readonly replyError = signal<string | null>(null);
  readonly replyNotice = signal<string | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly messageError = signal<string | null>(null);
  readonly messageNotice = signal<string | null>(null);
  readonly currentUserLabel = computed(() => this.user()?.name ?? 'You');
  readonly conversations = computed<MessageThread[]>(() => this.buildConversations(this.messages()));
  readonly activeConversation = computed<MessageThread | null>(() => {
    const selectedKey = this.selectedConversationKey();
    if (!selectedKey) return null;
    return this.conversations().find((thread) => thread.key === selectedKey) ?? null;
  });
  private lastChatTrigger: HTMLElement | null = null;
  private lastChatConversationKey: string | null = null;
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
  selectedOversightRecipientKey = '';
  oversightSchoolId: number | null = null;
  studentId: number | null = null;
  recipientId: number | null = null;
  messageBody = '';
  readonly replyBody = signal('');

  constructor() {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Messages are not available for the Record Officer role.');
      return;
    }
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
    } else if (this.isEducationOfficer()) {
      this.loadOversightRecipients();
    }
  }

  refresh(): void {
    if (this.isDeniedRecordOfficer()) {
      this.error.set('Messages are not available for the Record Officer role.');
      return;
    }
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

  setDirectorComposeMode(mode: 'student' | 'officer'): void {
    this.directorComposeMode.set(mode);
    this.recipients.set([]);
    this.recipientId = null;
    this.oversightSchoolId = null;
    this.selectedOversightRecipientKey = '';
    this.studentId = null;
    this.messageError.set(null);
    if (mode === 'officer') {
      this.loadOversightRecipients();
    }
  }

  loadOversightRecipients(): void {
    this.recipients.set([]);
    this.recipientId = null;
    this.oversightSchoolId = null;
    this.selectedOversightRecipientKey = '';
    this.api.recipients().subscribe({
      next: (response) => this.recipients.set(response.data),
      error: (error: unknown) => {
        this.busy.set(false);
        this.messageError.set(this.extractError(error));
      },
    });
  }

  selectOversightRecipient(key: string): void {
    this.selectedOversightRecipientKey = key;
    const [schoolPart, userPart] = key.split(':');
    this.oversightSchoolId = schoolPart ? Number(schoolPart) : null;
    this.recipientId = userPart ? Number(userPart) : null;
  }

  canSendCurrentCompose(): boolean {
    if (!this.recipientId || !this.messageBody.trim()) return false;
    return this.isOversightCompose() ? this.oversightSchoolId !== null : this.studentId !== null;
  }

  sendMessage(): void {
    if (!this.canSendCurrentCompose() || !this.recipientId) return;
    this.busy.set(true);
    this.messageError.set(null);
    this.messageNotice.set(null);
    const request$ = this.isOversightCompose()
      ? this.api.sendOversightMessage(this.oversightSchoolId!, this.recipientId, this.messageBody.trim())
      : this.api.sendMessage(this.studentId!, this.recipientId, this.messageBody.trim());

    request$.subscribe({
      next: (response) => {
        this.busy.set(false);
        this.messageNotice.set('Message sent.');
        this.notice.set('Message sent.');
        this.messageBody = '';
        if (response?.data?.sender?.id && response?.data?.recipient?.id) {
          this.selectedConversationKey.set(this.threadKeyForMessage(response.data));
        }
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

  openConversation(thread: MessageThread, event?: Event): void {
    this.lastChatTrigger = (event?.currentTarget as HTMLElement | null) ?? null;
    this.lastChatConversationKey = thread.key;
    this.selectedConversationKey.set(thread.key);
    this.replyBody.set('');
    this.replyError.set(null);
    this.replyNotice.set(null);
    setTimeout(() => {
      const container = document.getElementById('chat-modal-messages');
      if (container) container.scrollTop = container.scrollHeight;
      const modal = document.getElementById('chat-thread-modal');
      const replyField = modal?.querySelector<HTMLTextAreaElement>('textarea[name="threadReplyBody"]');
      (replyField ?? document.getElementById('chat-modal-close-btn'))?.focus();
    }, 0);
  }

  closeChatModal(): void {
    const trigger = this.lastChatTrigger;
    const fallbackKey = this.lastChatConversationKey;
    this.lastChatTrigger = null;
    this.lastChatConversationKey = null;
    this.selectedConversationKey.set(null);
    this.replyError.set(null);
    this.replyNotice.set(null);
    setTimeout(() => {
      if (trigger?.isConnected) {
        trigger.focus({ preventScroll: true });
      } else if (fallbackKey) {
        document.querySelector<HTMLElement>(`.conversation-row[data-conversation-key="${fallbackKey}"]`)?.focus({ preventScroll: true });
      }
    }, 0);
  }

  onChatModalBackdropClick(event: MouseEvent): void {
    if (event.target === event.currentTarget) {
      this.closeChatModal();
    }
  }

  @HostListener('document:keydown', ['$event'])
  onDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && this.activeConversation() !== null) {
      event.preventDefault();
      this.closeChatModal();
    }
  }

  onChatModalKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab') return;
    const modal = event.currentTarget as HTMLElement | null;
    if (!modal) return;
    const focusables = Array.from(
      modal.querySelectorAll<HTMLElement>(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ).filter((el) => el.offsetParent !== null || el.getClientRects().length > 0);
    if (!focusables.length) return;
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

  focusComposeSection(): void {
    const section = document.getElementById('compose-message-section');
    if (typeof section?.scrollIntoView === 'function') {
      section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    const target = section?.querySelector<HTMLElement>('select, textarea, input');
    target?.focus();
  }

  initials(name: string): string {
    return name.trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('').toUpperCase() || '?';
  }

  previewSenderPrefix(item: EmsMessage): string {
    return this.isSentByMe(item) ? 'You: ' : '';
  }

  isConversationOpen(thread: MessageThread): boolean {
    return this.activeConversation()?.key === thread.key;
  }

  isSentByMe(item: EmsMessage): boolean {
    return this.userId() !== null && item.sender.id === this.userId();
  }

  isMessageUnread(item: EmsMessage): boolean {
    return this.userId() !== null && item.recipient.id === this.userId() && !item.read_at;
  }

  canReplyToThread(thread: MessageThread): boolean {
    return this.canMessage() && this.userId() !== null && thread.otherPartyId !== this.userId();
  }

  sendThreadReply(thread: MessageThread): void {
    const body = this.replyBody().trim();
    if (!this.canReplyToThread(thread) || !body) return;
    this.busy.set(true);
    this.replyError.set(null);
    this.replyNotice.set(null);
    this.selectedConversationKey.set(thread.key);
    const request$ = thread.studentId !== null
      ? this.api.sendMessage(thread.studentId, thread.otherPartyId, body)
      : this.api.sendOversightMessage(thread.schoolId, thread.otherPartyId, body);
    request$.subscribe({
      next: () => {
        this.busy.set(false);
        this.replyBody.set('');
        this.replyNotice.set('Reply sent.');
        this.notice.set('Reply sent.');
        this.refresh();
        setTimeout(() => {
          const container = document.getElementById('chat-modal-messages');
          if (container) container.scrollTop = container.scrollHeight;
        }, 0);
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

  private buildConversations(items: EmsMessage[]): MessageThread[] {
    const grouped = new Map<string, EmsMessage[]>();
    for (const item of items) {
      const key = this.threadKeyForMessage(item);
      const bucket = grouped.get(key) ?? [];
      bucket.push(item);
      grouped.set(key, bucket);
    }

    const currentId = this.userId();
    const threads: MessageThread[] = [];

    for (const [key, group] of grouped.entries()) {
      const sorted = [...group].sort((left, right) => {
        const leftTime = Date.parse(left.created_at) || 0;
        const rightTime = Date.parse(right.created_at) || 0;
        return leftTime !== rightTime ? leftTime - rightTime : left.id - right.id;
      });
      const lastMessage = sorted[sorted.length - 1];
      const counterpart = currentId !== null && lastMessage.sender.id === currentId
        ? lastMessage.recipient
        : lastMessage.sender;
      const schoolId = lastMessage.school_id ?? lastMessage.school?.id ?? lastMessage.student?.school_id ?? 0;
      const unreadCount = sorted.filter((message) => currentId !== null && message.recipient.id === currentId && !message.read_at).length;

      threads.push({
        key,
        schoolId,
        schoolName: lastMessage.school?.name ?? null,
        studentId: lastMessage.student_id ?? null,
        studentName: lastMessage.student
          ? `${lastMessage.student.first_name} ${lastMessage.student.last_name}`.trim()
          : 'Regional oversight',
        studentRegNo: lastMessage.student?.registration_number ?? '',
        otherPartyId: counterpart.id,
        otherPartyName: counterpart.name,
        messages: sorted,
        lastMessage,
        unreadCount,
      });
    }

    return threads.sort((left, right) => {
      const leftTime = Date.parse(left.lastMessage.created_at) || 0;
      const rightTime = Date.parse(right.lastMessage.created_at) || 0;
      return rightTime !== leftTime ? rightTime - leftTime : right.lastMessage.id - left.lastMessage.id;
    });
  }

  private threadKeyForMessage(item: EmsMessage): string {
    const schoolId = item.school_id ?? item.school?.id ?? item.student?.school_id ?? 0;
    const contextKey = item.student_id ? String(item.student_id) : 'oversight';
    const minParty = Math.min(item.sender.id, item.recipient.id);
    const maxParty = Math.max(item.sender.id, item.recipient.id);
    return `${schoolId}:${contextKey}:${minParty}:${maxParty}`;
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
