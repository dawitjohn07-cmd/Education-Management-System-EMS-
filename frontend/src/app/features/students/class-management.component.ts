import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../core/auth/auth.service';
import { AcademicOptions, StudentApiService } from './student-api.service';

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

@Component({
  selector: 'app-class-management',
  standalone: true,
  imports: [FormsModule],
  template: `
    <main class="page">
      <header><div><p class="eyebrow">School setup</p><h1>Classes and sections</h1><p class="page-description">Create school classes, configure sections, and assign subjects to sections.</p></div><button class="secondary" type="button" (click)="loadSchoolOptions()" [disabled]="optionsLoading()">Refresh</button></header>
      <section class="panel filters">
        @if (isRecordOfficer() || schools().length === 1) { <p class="school-scope-label">Assigned school: <strong>{{ assignedSchoolName() }}</strong></p> }
        @else { <label>School<select name="school" [(ngModel)]="selectedSchoolId" (ngModelChange)="loadSchoolOptions()"><option [ngValue]="null">Choose a school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
        @if (options(); as setup) { <p class="school-scope-label">Academic years: <strong>{{ setup.academic_years.length }}</strong></p><p class="school-scope-label">Classes: <strong>{{ setup.classes.length }}</strong></p> }
      </section>
      @if (optionsLoading()) { <p class="help" role="status">Loading school class options…</p> }
      @if (optionsError()) { <div class="notice error" role="alert">{{ optionsError() }}</div><button class="secondary" type="button" (click)="loadSchoolOptions()">Retry loading class options</button> }

      @if (canManageClasses() && options(); as setup) {
        <section class="panel"><p class="eyebrow">Academic setup</p><h2>Create class</h2>
          @if (classError()) { <div class="notice error" role="alert">{{ classError() }}</div> }
          @if (classNotice()) { <div class="notice success" role="status">{{ classNotice() }}</div> }
          <form class="form-grid" (ngSubmit)="createClass()"><label>Grade level<select name="grade_level_id" [(ngModel)]="classDraft.grade_level_id" required><option [ngValue]="null">Choose grade</option>@for (grade of setup.grade_levels; track grade.id) { <option [ngValue]="grade.id">{{ grade.name }}</option> }</select></label><label>Academic year<select name="class_year" [(ngModel)]="classDraft.academic_year_id" required><option [ngValue]="null">Choose year</option>@for (year of setup.academic_years; track year.id) { <option [ngValue]="year.id">{{ year.name }}</option> }</select></label><label>Class name<input name="class_name" [(ngModel)]="classDraft.name" required maxlength="100"></label><div><button type="submit" [disabled]="busy() || !selectedSchoolId">Create class</button></div></form>
        </section>

        <section class="panel"><h2>Add section to class</h2>
          @if (sectionError()) { <div class="notice error" role="alert">{{ sectionError() }}</div> }
          @if (sectionNotice()) { <div class="notice success" role="status">{{ sectionNotice() }}</div> }
          <form class="form-grid" (ngSubmit)="createSection()"><label>Class<select name="section_class_id" [(ngModel)]="sectionDraft.school_class_id" required><option [ngValue]="null">Choose class</option>@for (item of setup.classes; track item.id) { <option [ngValue]="item.id">{{ item.grade_level.name }} · {{ item.name }} ({{ item.academic_year.name }})</option> }</select></label><label>Section name<input name="section_name" [(ngModel)]="sectionDraft.name" required maxlength="80"></label><label>Capacity<input name="capacity" type="number" min="1" max="500" [(ngModel)]="sectionDraft.capacity"></label><div><button type="submit" class="secondary" [disabled]="busy() || !sectionDraft.school_class_id">Add section</button></div></form>
        </section>

        <section class="panel"><h2>Assign subject to section</h2>
          @if (subjectError()) { <div class="notice error" role="alert">{{ subjectError() }}</div> }
          @if (subjectNotice()) { <div class="notice success" role="status">{{ subjectNotice() }}</div> }
          <form class="form-grid" (ngSubmit)="assignSubject()"><label>Section<select name="subject_section_id" [(ngModel)]="subjectDraft.section_id" required><option [ngValue]="null">Choose section</option>@for (schoolClass of setup.classes; track schoolClass.id) { @for (section of schoolClass.sections; track section.id) { <option [ngValue]="section.id">{{ schoolClass.name }} / {{ section.name }}</option> } }</select></label><label>Subject<select name="subject_id" [(ngModel)]="subjectDraft.subject_id" required><option [ngValue]="null">Choose subject</option>@for (subject of setup.subjects; track subject.id) { <option [ngValue]="subject.id">{{ subject.name }} ({{ subject.code }})</option> }</select></label><label>Teacher (optional)<select name="teacher_id" [(ngModel)]="subjectDraft.teacher_id"><option [ngValue]="null">Unassigned</option>@for (teacher of setup.teachers; track teacher.id) { <option [ngValue]="teacher.id">{{ teacher.first_name }} {{ teacher.last_name }} · {{ teacher.employee_number }}</option> }</select></label><div><button type="submit" class="secondary" [disabled]="busy() || !subjectDraft.section_id || !subjectDraft.subject_id">Assign subject</button></div></form>
        </section>
      }

      @if (options(); as setup) {
        <section class="panel"><h2>Classes and sections <small>{{ setup.classes.length }}</small></h2>
          @if (!setup.classes.length) { <p class="empty">No classes are available for this school.</p> }
          @for (schoolClass of setup.classes; track schoolClass.id) {
            <article class="class-card"><div><h3>{{ schoolClass.grade_level.name }} · {{ schoolClass.name }}</h3><p class="help">Academic year: {{ schoolClass.academic_year.name }}</p></div>
              @if (schoolClass.sections.length) { <ul>@for (section of schoolClass.sections; track section.id) { <li>Section {{ section.name }}@if (section.capacity) { · Capacity {{ section.capacity }} }</li> }</ul> }
              @else { <p class="empty">No sections have been configured.</p> }
            </article>
          }
        </section>
      }
    </main>
  `,
  styleUrl: './class-management.component.scss',
})
export class ClassManagementComponent {
  private readonly api = inject(StudentApiService);
  private readonly auth = inject(AuthService);

  readonly user = computed(() => this.auth.currentUser());
  readonly schools = computed(() => this.user()?.schools ?? []);
  readonly isRecordOfficer = computed(() => this.hasRole('record_officer'));
  readonly canManageClasses = computed(() => this.hasRole('record_officer'));
  readonly assignedSchoolName = computed(() => this.schools()[0]?.name ?? 'Not assigned');
  readonly options = signal<AcademicOptions | null>(null);
  readonly optionsLoading = signal(false);
  readonly optionsError = signal<string | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly classError = signal<string | null>(null);
  readonly classNotice = signal<string | null>(null);
  readonly sectionError = signal<string | null>(null);
  readonly sectionNotice = signal<string | null>(null);
  readonly subjectError = signal<string | null>(null);
  readonly subjectNotice = signal<string | null>(null);

  selectedSchoolId: number | null = null;
  classDraft = { grade_level_id: null as number | null, academic_year_id: null as number | null, name: '' };
  sectionDraft = { school_class_id: null as number | null, name: '', capacity: null as number | null };
  subjectDraft = { section_id: null as number | null, subject_id: null as number | null, teacher_id: null as number | null };

  constructor() {
    if (this.isDeniedDirector()) {
      this.optionsError.set('Classes are not available for the Director role.');
      return;
    }
    this.selectedSchoolId = this.schools()[0]?.id ?? null;
    this.loadSchoolOptions();
  }

  loadSchoolOptions(): void {
    if (this.isDeniedDirector()) {
      this.options.set(null);
      this.optionsError.set('Classes are not available for the Director role.');
      return;
    }
    if (!this.selectedSchoolId) {
      this.options.set(null);
      return;
    }

    this.optionsLoading.set(true);
    this.optionsError.set(null);
    this.error.set(null);
    this.api.academicOptions(this.selectedSchoolId).subscribe({
      next: ({ data }) => this.options.set(data),
      error: (error: unknown) => {
        this.optionsLoading.set(false);
        this.optionsError.set(this.requestErrorMessage(error));
      },
      complete: () => this.optionsLoading.set(false),
    });
  }

  createClass(): void {
    if (!this.canManageClasses() || !this.selectedSchoolId) return;
    this.runFor('class', this.api.createClass(this.selectedSchoolId, { ...this.classDraft }), 'Class created.', () => {
      this.classDraft.name = '';
      this.loadSchoolOptions();
    });
  }

  createSection(): void {
    if (!this.canManageClasses() || !this.sectionDraft.school_class_id) return;
    this.runFor('section', this.api.createSection(this.sectionDraft.school_class_id, { ...this.sectionDraft }), 'Section created.', () => {
      this.sectionDraft.name = '';
      this.loadSchoolOptions();
    });
  }

  assignSubject(): void {
    if (!this.canManageClasses() || !this.subjectDraft.section_id || !this.subjectDraft.subject_id) return;
    this.runFor('subject', this.api.assignSubject(this.subjectDraft.section_id, { ...this.subjectDraft }), 'Subject assignment saved.', () => this.loadSchoolOptions());
  }

  private isDeniedDirector(): boolean {
    return this.hasRole('director') && !this.hasRole('record_officer');
  }

  private hasRole(role: string): boolean {
    return this.user()?.roles.includes(role) ?? false;
  }

  private runFor<T>(target: 'class' | 'section' | 'subject', request: import('rxjs').Observable<T>, message: string, after: () => void): void {
    this.busy.set(true);
    this.setTargetFeedback(target, null, null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.setTargetFeedback(target, null, message);
        after();
      },
      error: (error: unknown) => {
        this.busy.set(false);
        this.setTargetFeedback(target, this.requestErrorMessage(error), null);
      },
    });
  }

  private setTargetFeedback(target: 'class' | 'section' | 'subject', err: string | null, ok: string | null): void {
    this.error.set(err);
    this.notice.set(ok);
    if (target === 'class') { this.classError.set(err); this.classNotice.set(ok); }
    else if (target === 'section') { this.sectionError.set(err); this.sectionNotice.set(ok); }
    else { this.subjectError.set(err); this.subjectNotice.set(ok); }
  }

  private requestErrorMessage(error: unknown): string {
    let message = 'The request could not be completed.';
    if (error instanceof HttpErrorResponse && isRecord(error.error)) {
      const validationErrors = error.error['errors'];
      if (isRecord(validationErrors)) {
        const messages = Object.values(validationErrors).flatMap((value) => (
          Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : []
        ));
        if (messages.length > 0) return messages.join(' ');
      }
      const responseMessage = error.error['message'];
      if (typeof responseMessage === 'string') return responseMessage;
    }
    return message;
  }
}
