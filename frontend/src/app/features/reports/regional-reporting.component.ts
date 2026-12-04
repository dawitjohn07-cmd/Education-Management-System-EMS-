import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { RegionalAttendanceReport, RegionalCatalogSubject, RegionalPeriod, RegionalReport, RegionalReportingService, SchoolSubjectMappingOptions, TermMappingOptions, TermMappingStatus } from './regional-reporting.service';

@Component({
  standalone: true,
  imports: [FormsModule, DatePipe, RouterLink],
  template: `
    <main class="page">
      <header><div><a routerLink="/workspace">← Workspace</a><p class="eyebrow">Shared academic calendar</p><h1>Regional reporting</h1></div><button type="button" class="secondary" (click)="refresh()" [disabled]="loading()">Refresh</button></header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (loading()) { <p role="status">Loading regional reporting data…</p> }

      @if (isOfficer()) {
        <section class="panel"><p class="eyebrow">Education Officer</p><h2>Reporting periods</h2>
          @if (!periods().length && !loading()) { <p class="empty">No reporting periods exist in your authorized region scope.</p> }
          @if (periods().length) { <label>Selected period<select name="period" [(ngModel)]="selectedPeriodId" (ngModelChange)="selectPeriod($event)"><option [ngValue]="null">Choose a period</option>@for (period of periods(); track period.id) { <option [ngValue]="period.id">{{ period.label }} · {{ period.region?.name }} · {{ period.starts_on }} to {{ period.ends_on }} · {{ period.status }}</option> }</select></label> }
          @if (canManagePeriods() && editingPeriod() && periodDraft.status === 'archived') { <p class="notice" role="note">Archived reporting periods are read-only so previously reported results remain stable.</p> }
          @else if (canManagePeriods()) { <form class="form-grid" (ngSubmit)="savePeriod()">
            <h3>{{ editingPeriod() ? 'Edit period' : 'Create period' }}</h3>
            <label>Region<select name="regionId" [(ngModel)]="periodDraft.region_id" required><option [ngValue]="null">Choose an authorized region</option>@for (region of regions(); track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label>
            <label>Label<input name="label" [(ngModel)]="periodDraft.label" maxlength="120" required></label>
            <label>Start date<input name="startsOn" type="date" [(ngModel)]="periodDraft.starts_on" required></label>
            <label>End date<input name="endsOn" type="date" [(ngModel)]="periodDraft.ends_on" required></label>
            @if (editingPeriod()) { <label>Status<select name="status" [(ngModel)]="periodDraft.status"><option value="active">Active</option><option value="archived">Archived</option></select></label> }
            <div class="wide form-actions"><button type="submit" [disabled]="loading() || !periodDraft.region_id">{{ editingPeriod() ? 'Save period' : 'Create period' }}</button>@if (editingPeriod()) { <button type="button" class="secondary" (click)="newPeriod()">New period</button> }</div>
          </form> } @else { <p class="empty">Your account can view periods for its assigned school, but regional period changes require regional or global Education Officer scope.</p> }
        </section>

        <section class="panel"><p class="eyebrow">Regional subject catalog</p><h2>Shared subjects</h2>
          @if (regions().length) { <label>Region<select name="catalogRegion" [(ngModel)]="catalogRegionId" (ngModelChange)="selectCatalogRegion($event)"><option [ngValue]="null">Choose region</option>@for (region of regions(); track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label> }
          @if (catalogLoading()) { <p role="status">Loading regional subjects…</p> }
          @if (catalogCanManage() && catalogRegionId !== null) { <form class="form-grid" (ngSubmit)="saveCatalogSubject()">
            <h3>{{ editingCatalogSubject() ? 'Edit shared subject' : 'Add shared subject' }}</h3>
            <label>Name<input name="regionalSubjectName" [(ngModel)]="catalogDraft.name" maxlength="255" required></label>
            <label>Code<input name="regionalSubjectCode" [(ngModel)]="catalogDraft.code" maxlength="255" required></label>
            @if (editingCatalogSubject()) { <label>Status<select name="regionalSubjectStatus" [(ngModel)]="catalogDraft.status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label> }
            <div class="wide form-actions"><button type="submit" [disabled]="catalogLoading() || !catalogDraft.name.trim() || !catalogDraft.code.trim()">{{ editingCatalogSubject() ? 'Save subject' : 'Add subject' }}</button>@if (editingCatalogSubject()) { <button type="button" class="secondary" (click)="newCatalogSubject()">New subject</button> }</div>
          </form> }
          @if (!catalog().length && !catalogLoading() && catalogRegionId !== null) { <p class="empty">No shared subjects are listed for this region.</p> }
          @if (catalog().length) { <div class="table-wrap"><table><thead><tr><th>Name</th><th>Code</th><th>Status</th><th>Mapped schools</th>@if (catalogCanManage()) { <th>Action</th> }</tr></thead><tbody>
            @for (subject of catalog(); track subject.regional_subject_id) { <tr><td>{{ subject.name }}</td><td>{{ subject.code }}</td><td><span class="badge" [attr.data-tone]="subject.status === 'active' ? 'ok' : 'bad'">{{ subject.status }}</span></td><td>{{ subject.school_mapping_count }}</td>@if (catalogCanManage()) { <td><button type="button" class="secondary" (click)="editCatalogSubject(subject)">Edit</button></td> }</tr> }
          </tbody></table></div> }
        </section>

        @if (report(); as data) {
          <section class="panel"><div class="panel-heading"><div><p class="eyebrow">{{ data.period.label }}</p><h2>Regional performance</h2><p>{{ data.period.starts_on | date:'mediumDate' }} – {{ data.period.ends_on | date:'mediumDate' }}</p></div><button type="button" (click)="download()" [disabled]="loading()">Download aggregate CSV</button></div>
            <p class="notice" role="note">{{ data.coverage.interpretation }}</p>
            <p>Reporting coverage: {{ data.coverage.schools_with_published_results }} schools represented with published mapped results out of {{ data.coverage.mapped_term_school_count }} schools with a term mapped to this period.</p>
            <h3>Regional subject averages</h3>
            @if (!data.regional_subjects.length) { <p class="empty">No published results are eligible for terms mapped to this period and subjects mapped to an active regional subject.</p> }
            <div class="table-wrap"><table><thead><tr><th>Regional subject</th><th>Code</th><th>Represented students with published marks</th><th>Represented schools</th><th>Student-weighted average</th></tr></thead><tbody>@for (subject of data.regional_subjects; track subject.regional_subject_id) { <tr><td>{{ subject.subject_name }}</td><td>{{ subject.subject_code }}</td><td>{{ subject.student_count }}</td><td>{{ subject.represented_school_count }}</td><td>{{ subject.average_percent }}%</td></tr> }</tbody></table></div>
            <h3>School drill-down</h3>
            @for (school of data.schools; track school.school_id) { <article class="report-school"><h4>{{ school.school_name }}</h4>@if (!school.subjects.length) { <p>No published mapped-subject marks.</p> }@for (subject of school.subjects; track subject.regional_subject_id) { <p>{{ subject.subject_name }} ({{ subject.subject_code }}): {{ subject.average_percent }}% ({{ subject.student_count }} students)</p> }</article> }
            <h3>Enrollment at period end</h3><p>{{ data.enrollment.snapshot_note }}</p><p>{{ data.enrollment.total }} distinct students included in the period-end snapshot.</p>
            @if (data.enrollment.unresolved_transfer_student_count > 0) { <p class="notice" role="alert">{{ data.enrollment.unresolved_transfer_student_count }} student(s) with an unresolved or period-end transfer were excluded from school attribution.</p> }
            @for (school of data.enrollment.schools; track school.school_id) { <p>{{ school.school_name }}: {{ school.student_count }}</p> }
            <h3>Unmapped terms excluded</h3>
            @if (!data.unmapped_terms.length) { <p class="empty">All accessible school terms are mapped.</p> }
            @for (term of data.unmapped_terms; track term.term_id) { <p>{{ term.school }} · {{ term.academic_year }} · {{ term.term }} — <strong>{{ term.exclusion_reason }}</strong></p> }
            <h3>Local subjects excluded from comparison</h3>
            @if (!data.unmapped_subjects.length) { <p class="empty">All subjects in mapped-term schools have an active regional subject mapping.</p> }
            @for (subject of data.unmapped_subjects; track subject.subject_id) { <p>{{ subject.school_name }} · {{ subject.subject_name }} ({{ subject.subject_code }}) — <strong>{{ subject.exclusion_reason }}</strong></p> }
          </section>
        }

        @if (attendanceLoading()) { <p role="status">Loading regional attendance totals…</p> }
        @if (attendanceError()) { <p class="notice error" role="alert">{{ attendanceError() }}</p> }
        @if (attendanceReport(); as attendance) {
          <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Approved sessions only</p><h2>Regional attendance summary</h2><p>{{ attendance.period.starts_on | date:'mediumDate' }} – {{ attendance.period.ends_on | date:'mediumDate' }}</p></div><button type="button" class="secondary" (click)="downloadAttendance()" [disabled]="attendanceLoading()">Download aggregate CSV</button></div>
            <p>{{ attendance.aggregation }}</p>
            <p><strong>{{ attendance.totals.approved_session_count }}</strong> approved sessions · <strong>{{ attendance.totals.attendance_record_count }}</strong> attendance records</p>
            <div class="table-wrap"><table><thead><tr><th>School</th><th>Approved sessions</th><th>Records</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Other</th></tr></thead><tbody>
              @for (school of attendance.schools; track school.school_id) { <tr><td>{{ school.school_name }}</td><td>{{ school.approved_session_count }}</td><td>{{ school.attendance_record_count }}</td><td>{{ school.records_by_status.present }}</td><td>{{ school.records_by_status.absent }}</td><td>{{ school.records_by_status.late }}</td><td>{{ school.records_by_status.excused }}</td><td>{{ school.records_by_status.other }}</td></tr> }
            </tbody></table></div>
            @if (!attendance.schools.length) { <p class="empty">No schools are available within this reporting period's authorized region.</p> }
          </section>
        } @else if (!attendanceLoading() && !attendanceError() && selectedPeriodId !== null) { <section class="panel"><p class="empty">No regional attendance summary is available for this period.</p></section> }
      }

      @if (isDirector()) {
        <section class="panel"><p class="eyebrow">Director</p><h2>Map this school's terms</h2>
          @if (!schools().length) { <p class="empty">No active school membership is available.</p> }
          @if (schools().length) { <label>School<select name="school" [(ngModel)]="schoolId" (ngModelChange)="loadSchoolMappings(); loadSubjectMappings()"><option [ngValue]="null">Choose school</option>@for (school of schools(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }</select></label> }
          @if (mappingOptions(); as options) {
            @if (!status().length) { <p class="empty">No school terms were found.</p> }
            <div class="table-wrap"><table><thead><tr><th>Academic year</th><th>Term</th><th>Mapped regional period</th><th>Change mapping</th></tr></thead><tbody>
              @for (year of options.academic_years; track year.id) { @for (term of year.terms; track term.id) {
                <tr><td>{{ year.name }}</td><td>{{ term.name }}</td><td><span class="badge" [attr.data-tone]="term.reporting_period_mapping ? 'ok' : 'warn'">{{ term.reporting_period_mapping?.regional_period?.label ?? 'Unmapped' }}</span></td><td>
                  <div class="mapping-cell">
                    <select [name]="'period-'+term.id" [ngModel]="termPeriod(term.id)" (ngModelChange)="mapTerm(term.id, $event)" [disabled]="term.reporting_period_mapping?.regional_period?.status === 'archived'"><option [ngValue]="null">Choose regional period</option>@for (period of options.regional_periods; track period.id) { <option [ngValue]="period.id">{{ period.label }} · {{ period.starts_on }} to {{ period.ends_on }}</option> }</select>
                    @if (term.reporting_period_mapping?.regional_period?.status === 'archived') { <small>Archived period mapping is read-only.</small> }
                    @else if (term.reporting_period_mapping) { <button type="button" class="secondary" (click)="unmapTerm(term.id)">Remove mapping</button> }
                  </div>
                </td></tr>
              } }
            </tbody></table></div>
          }
          <h3>Map local subjects to shared regional subjects</h3>
          @if (subjectMappingLoading()) { <p role="status">Loading subject mappings…</p> }
          @if (subjectMappingOptions(); as subjectOptions) {
            @if (!subjectOptions.subjects.length) { <p class="empty">This school has no local subjects to map.</p> }
            @for (subject of subjectOptions.subjects; track subject.id) { <div class="mapping-row"><div><strong>{{ subject.name }}</strong> <span>{{ subject.code }}</span>@if (subject.regional_subject?.status === 'inactive') { <p class="notice error">Current mapping is inactive: {{ subject.regional_subject?.name }}. Select an active replacement or remove the mapping.</p> }</div>
              <select [name]="'regional-subject-'+subject.id" [ngModel]="subjectRegionalId(subject.id)" (ngModelChange)="mapSubject(subject.id, $event)"><option [ngValue]="null">Choose shared subject</option>@for (regionalSubject of subjectOptions.regional_subjects; track regionalSubject.id) { <option [ngValue]="regionalSubject.id">{{ regionalSubject.name }} · {{ regionalSubject.code }}</option> }</select>
              @if (subject.regional_subject) { <button type="button" class="secondary" (click)="unmapSubject(subject.id)">Remove mapping</button> }
            </div> }
            @if (!subjectOptions.regional_subjects.length) { <p class="empty">No active regional subjects exist for this school's region. Ask an authorized Education Officer to add one.</p> }
          }
          @for (item of status(); track item.term_id) { @if (item.status === 'unmapped') { <p>{{ item.academic_year }} · {{ item.term }}: not included: period not mapped</p> } }
        </section>
      }
    </main>
  `,
  styleUrl: '../students/student-operations.component.scss',
})
export class RegionalReportingComponent {
  private readonly api = inject(RegionalReportingService);
  private readonly auth = inject(AuthService);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly periods = signal<RegionalPeriod[]>([]);
  readonly regions = signal<Array<{ id: number; name: string }>>([]);
  readonly canManagePeriods = signal(false);
  readonly report = signal<RegionalReport | null>(null);
  readonly attendanceReport = signal<RegionalAttendanceReport | null>(null);
  readonly attendanceLoading = signal(false);
  readonly attendanceError = signal<string | null>(null);
  readonly mappingOptions = signal<TermMappingOptions | null>(null);
  readonly status = signal<TermMappingStatus[]>([]);
  readonly catalog = signal<RegionalCatalogSubject[]>([]);
  readonly catalogCanManage = signal(false);
  readonly catalogLoading = signal(false);
  readonly subjectMappingOptions = signal<SchoolSubjectMappingOptions | null>(null);
  readonly subjectMappingLoading = signal(false);
  readonly schools = computed(() => this.auth.currentUser()?.schools ?? []);
  readonly isOfficer = computed(() => this.auth.currentUser()?.roles.includes('education_officer') ?? false);
  readonly isDirector = computed(() => this.auth.currentUser()?.roles.includes('director') ?? false);
  selectedPeriodId: number | null = null;
  schoolId: number | null = null;
  catalogRegionId: number | null = null;
  catalogDraft: { name: string; code: string; status: 'active' | 'inactive' } = this.emptyCatalogDraft();
  private editingCatalogId: number | null = null;
  periodDraft: { region_id: number | null; label: string; starts_on: string; ends_on: string; status: 'active' | 'archived' } = this.emptyPeriodDraft();
  private readonly termSelections = new Map<number, number>();
  private readonly subjectSelections = new Map<number, number>();

  constructor() { this.refresh(); }

  refresh(): void {
    this.error.set(null);
    if (this.isOfficer()) {
      this.loading.set(true);
      this.api.periods().subscribe({ next: ({ data }) => {
        this.periods.set(data.periods); this.regions.set(data.regions); this.canManagePeriods.set(data.can_manage); this.loading.set(false);
        this.catalogRegionId ??= data.regions[0]?.id ?? null;
        this.loadCatalog();
        if (this.selectedPeriodId !== null && data.periods.some((period) => period.id === this.selectedPeriodId)) this.selectPeriod(this.selectedPeriodId);
        else if (data.periods.length) this.selectPeriod(data.periods[0].id);
        else if (this.periodDraft.region_id === null) this.periodDraft.region_id = data.regions[0]?.id ?? null;
      }, error: (error: unknown) => this.fail(error) });
    }
    if (this.isDirector()) {
      this.schoolId = this.schools()[0]?.id ?? null;
      this.loadSchoolMappings();
      this.loadSubjectMappings();
    }
  }

  editingPeriod(): boolean { return this.selectedPeriodId !== null && this.periods().some((period) => period.id === this.selectedPeriodId); }

  selectPeriod(id: number | null): void {
    this.selectedPeriodId = id;
    this.report.set(null);
    this.attendanceReport.set(null);
    this.attendanceError.set(null);
    const period = this.periods().find((item) => item.id === id);
    if (!period) { this.newPeriod(); return; }
    this.periodDraft = { region_id: period.region_id, label: period.label, starts_on: period.starts_on, ends_on: period.ends_on, status: period.status };
    this.loadReport(period.id);
    this.loadAttendanceReport(period.id);
  }

  newPeriod(): void { this.selectedPeriodId = null; this.periodDraft = this.emptyPeriodDraft(); }

  savePeriod(): void {
    const periodId = this.selectedPeriodId;
    this.loading.set(true); this.error.set(null); this.notice.set(null);
    const request = periodId === null
      ? this.periodDraft.region_id === null ? null : this.api.createPeriod({ ...this.periodDraft, region_id: this.periodDraft.region_id })
      : this.api.updatePeriod(periodId, this.periodDraft);
    if (request === null) { this.loading.set(false); this.error.set('Choose an authorized region.'); return; }
    request.subscribe({ next: ({ data }) => {
      this.notice.set('Reporting period saved.'); this.loading.set(false);
      this.selectedPeriodId = data.id;
      this.refresh();
    }, error: (error: unknown) => this.fail(error) });
  }

  loadSchoolMappings(): void {
    this.mappingOptions.set(null); this.status.set([]);
    if (this.schoolId === null || !this.isDirector()) return;
    this.loading.set(true);
    const schoolId = this.schoolId;
    this.api.mappingOptions(schoolId).subscribe({ next: ({ data }) => {
      if (schoolId === this.schoolId) this.mappingOptions.set(data);
      this.api.mappingStatus(schoolId).subscribe({ next: ({ data: status }) => { if (schoolId === this.schoolId) this.status.set(status); this.loading.set(false); }, error: (error: unknown) => this.fail(error) });
    }, error: (error: unknown) => this.fail(error) });
  }

  loadCatalog(): void {
    this.catalog.set([]);
    this.catalogCanManage.set(false);
    if (!this.isOfficer() || this.catalogRegionId === null) { this.catalogLoading.set(false); return; }
    this.catalogLoading.set(true);
    this.api.catalog(this.catalogRegionId).subscribe({ next: ({ data }) => {
      this.catalog.set(data.subjects); this.catalogCanManage.set(data.can_manage); this.catalogLoading.set(false);
    }, error: (error: unknown) => { this.catalogLoading.set(false); this.fail(error); } });
  }

  selectCatalogRegion(regionId: number | null): void {
    this.catalogRegionId = regionId;
    this.newCatalogSubject();
    this.loadCatalog();
  }

  editingCatalogSubject(): boolean { return this.editingCatalogId !== null; }

  newCatalogSubject(): void { this.editingCatalogId = null; this.catalogDraft = this.emptyCatalogDraft(); }

  editCatalogSubject(subject: RegionalCatalogSubject): void {
    this.editingCatalogId = subject.regional_subject_id;
    this.catalogDraft = { name: subject.name, code: subject.code, status: subject.status };
  }

  saveCatalogSubject(): void {
    const regionId = this.catalogRegionId;
    if (regionId === null) return;
    this.catalogLoading.set(true); this.error.set(null);
    const request = this.editingCatalogId === null
      ? this.api.createCatalogSubject({ region_id: regionId, name: this.catalogDraft.name, code: this.catalogDraft.code })
      : this.api.updateCatalogSubject(this.editingCatalogId, this.catalogDraft);
    request.subscribe({ next: () => { this.notice.set('Regional subject saved and audited.'); this.newCatalogSubject(); this.loadCatalog(); },
      error: (error: unknown) => { this.catalogLoading.set(false); this.fail(error); } });
  }

  termPeriod(termId: number): number | null {
    const term = this.mappingOptions()?.academic_years.flatMap((year) => year.terms).find((item) => item.id === termId);
    return this.termSelections.get(termId) ?? term?.reporting_period_mapping?.regional_period?.id ?? null;
  }

  mapTerm(termId: number, periodId: number | null): void {
    if (this.schoolId === null || periodId === null) return;
    this.loading.set(true); this.error.set(null);
    this.api.mapTerm(this.schoolId, termId, periodId).subscribe({ next: () => {
      this.termSelections.set(termId, periodId); this.notice.set('School term mapping saved and audited.'); this.loadSchoolMappings();
    }, error: (error: unknown) => this.fail(error) });
  }

  unmapTerm(termId: number): void {
    if (this.schoolId === null) return;
    this.loading.set(true); this.error.set(null);
    this.api.unmapTerm(this.schoolId, termId).subscribe({ next: () => {
      this.termSelections.delete(termId); this.notice.set('School term mapping removed and audited.'); this.loadSchoolMappings();
    }, error: (error: unknown) => this.fail(error) });
  }

  loadSubjectMappings(): void {
    this.subjectMappingOptions.set(null); this.subjectSelections.clear();
    const schoolId = this.schoolId;
    if (schoolId === null || !this.isDirector()) { this.subjectMappingLoading.set(false); return; }
    this.subjectMappingLoading.set(true);
    this.api.subjectMappingOptions(schoolId).subscribe({ next: ({ data }) => {
      if (schoolId === this.schoolId) this.subjectMappingOptions.set(data);
      this.subjectMappingLoading.set(false);
    }, error: (error: unknown) => { this.subjectMappingLoading.set(false); this.fail(error); } });
  }

  subjectRegionalId(subjectId: number): number | null {
    const subject = this.subjectMappingOptions()?.subjects.find((item) => item.id === subjectId);
    return this.subjectSelections.get(subjectId) ?? subject?.regional_subject?.id ?? null;
  }

  mapSubject(subjectId: number, regionalSubjectId: number | null): void {
    const schoolId = this.schoolId;
    if (schoolId === null || regionalSubjectId === null) return;
    this.subjectMappingLoading.set(true); this.error.set(null);
    this.api.mapSubject(schoolId, subjectId, regionalSubjectId).subscribe({ next: () => {
      this.subjectSelections.set(subjectId, regionalSubjectId); this.notice.set('Subject mapping saved and audited.'); this.loadSubjectMappings();
    }, error: (error: unknown) => { this.subjectMappingLoading.set(false); this.fail(error); } });
  }

  unmapSubject(subjectId: number): void {
    const schoolId = this.schoolId;
    if (schoolId === null) return;
    this.subjectMappingLoading.set(true); this.error.set(null);
    this.api.unmapSubject(schoolId, subjectId).subscribe({ next: () => {
      this.subjectSelections.delete(subjectId); this.notice.set('Subject mapping removed and audited.'); this.loadSubjectMappings();
    }, error: (error: unknown) => { this.subjectMappingLoading.set(false); this.fail(error); } });
  }

  download(): void {
    if (this.selectedPeriodId === null) return;
    this.loading.set(true);
    this.api.export(this.selectedPeriodId).subscribe({ next: (blob) => {
      const url = URL.createObjectURL(blob); const link = document.createElement('a');
      link.href = url; link.download = `ems-regional-results-${this.selectedPeriodId}.csv`; link.click(); window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      this.loading.set(false); this.notice.set('Aggregate regional CSV downloaded.');
    }, error: (error: unknown) => this.fail(error) });
  }

  downloadAttendance(): void {
    const report = this.attendanceReport();
    if (report === null) return;

    const columns = ['School', 'Approved sessions', 'Attendance records', 'Present', 'Absent', 'Late', 'Excused', 'Other'];
    const rows = report.schools.map((school) => [
      school.school_name,
      school.approved_session_count,
      school.attendance_record_count,
      school.records_by_status.present,
      school.records_by_status.absent,
      school.records_by_status.late,
      school.records_by_status.excused,
      school.records_by_status.other,
    ]);
    const csv = [columns, ...rows].map((row) => row.map((value) => this.csvCell(value)).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `ems-regional-attendance-${report.period.id}.csv`;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    this.notice.set('Aggregate regional attendance CSV downloaded.');
  }

  private loadReport(periodId: number): void {
    this.loading.set(true);
    this.api.summary(periodId).subscribe({ next: ({ data }) => { if (this.selectedPeriodId === periodId) this.report.set(data); this.loading.set(false); }, error: (error: unknown) => this.fail(error) });
  }

  private loadAttendanceReport(periodId: number): void {
    this.attendanceLoading.set(true);
    this.attendanceError.set(null);
    this.api.attendanceSummary(periodId).subscribe({
      next: ({ data }) => {
        if (this.selectedPeriodId === periodId) this.attendanceReport.set(data);
        this.attendanceLoading.set(false);
      },
      error: (error: unknown) => {
        this.attendanceLoading.set(false);
        if (error instanceof HttpErrorResponse) this.attendanceError.set(error.error?.message ?? 'Regional attendance totals could not be loaded.');
        else this.attendanceError.set('Regional attendance totals could not be loaded.');
      },
    });
  }

  private csvCell(value: string | number): string {
    return `"${String(value).replace(/"/g, '""')}"`;
  }

  private emptyPeriodDraft(): RegionalReportingComponent['periodDraft'] {
    return { region_id: null, label: '', starts_on: '', ends_on: '', status: 'active' };
  }

  private emptyCatalogDraft(): RegionalReportingComponent['catalogDraft'] {
    return { name: '', code: '', status: 'active' };
  }

  private fail(error: unknown): void {
    this.loading.set(false);
    if (error instanceof HttpErrorResponse) {
      const errors = error.error?.errors as Record<string, string[]> | undefined;
      this.error.set(errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'The request could not be completed.');
    } else this.error.set('The request could not be completed.');
  }
}
