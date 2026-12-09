import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import {
  RegionalAttendanceReport,
  RegionalCatalogSubject,
  RegionalPeriod,
  RegionalReport,
  RegionalReportExportType,
  RegionalReportFilters,
  RegionalReportingService,
  RegionalTrendPoint,
  SchoolSubjectMappingOptions,
  TermMappingOptions,
  TermMappingStatus,
} from './regional-reporting.service';

type ReportSectionTab = 'all' | 'enrollment' | 'academic' | 'attendance' | 'reports';

interface TrendSvgPlot {
  pointsAttr: string;
  dots: Array<{ x: number; y: number; label: string; valueLabel: string; subLabel: string }>;
}

@Component({
  standalone: true,
  imports: [FormsModule, DatePipe, DecimalPipe, RouterLink],
  template: `
    <main class="page">
      <header>
        <div>
          <a routerLink="/workspace">← Workspace</a>
          <p class="eyebrow">Analytics &amp; shared reporting</p>
          <h1>Regional reporting</h1>
          <p class="school-scope-label">Access level: <strong>{{ accessScopeLabel() }}</strong></p>
        </div>
        <button type="button" class="secondary" (click)="refresh()" [disabled]="loading()">Refresh</button>
      </header>
      @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
      @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
      @if (loading()) { <p role="status">Loading regional reporting data…</p> }

      @if (!canViewRegionalReports() && !loading()) {
        <section class="panel" role="region" aria-label="No regional reporting access">
          <h2>Access restricted</h2>
          <p class="empty">Regional analytics and reporting are only available to authorized Education Officer and Director accounts.</p>
        </section>
      }

      @if (canViewRegionalReports()) {
        <section class="panel">
          <p class="eyebrow">{{ isOfficer() ? 'Access-level report filtering' : 'Authorized regional scope' }}</p>
          <h2>Reporting periods</h2>
          @if (!periods().length && !loading()) { <p class="empty">No reporting periods exist in your authorized region scope.</p> }
          @if (periods().length) {
            <div class="filters">
              @if (regions().length > 1) {
                <label>Region
                  <select name="filterRegion" [ngModel]="filterRegionId()" (ngModelChange)="regionFilterChanged($event)">
                    <option [ngValue]="null">All authorized regions</option>
                    @for (region of regions(); track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }
                  </select>
                </label>
              }
              <label>Selected period
                <select name="period" [(ngModel)]="selectedPeriodId" (ngModelChange)="selectPeriod($event)">
                  <option [ngValue]="null">Choose a period</option>
                  @for (period of filteredPeriods(); track period.id) { <option [ngValue]="period.id">{{ period.label }} · {{ period.region?.name }} · {{ period.starts_on }} to {{ period.ends_on }} · {{ period.status }}</option> }
                </select>
              </label>
              @if (periodSchoolOptions().length) {
                <label>School filter
                  <select name="filterSchool" [ngModel]="filterSchoolId()" (ngModelChange)="schoolFilterChanged($event)" [disabled]="accessLevel() === 'school'">
                    @if (accessLevel() !== 'school') {
                      <option [ngValue]="null">All authorized schools ({{ periodSchoolOptions().length }})</option>
                    }
                    @for (school of periodSchoolOptions(); track school.id) { <option [ngValue]="school.id">{{ school.name }}</option> }
                  </select>
                </label>
              }
              @if (filterOptions().academic_years.length) {
                <label>Academic year
                  <select name="filterYear" [ngModel]="filterAcademicYearId()" (ngModelChange)="academicYearFilterChanged($event)">
                    <option [ngValue]="null">All academic years</option>
                    @for (year of filterOptions().academic_years; track year.id) {
                      <option [ngValue]="year.id">{{ year.school_name ? (year.school_name + ' · ' + year.name) : year.name }}</option>
                    }
                  </select>
                </label>
              }
              @if (filterOptions().terms.length) {
                <label>Mapped term
                  <select name="filterTerm" [ngModel]="filterTermId()" (ngModelChange)="termFilterChanged($event)">
                    <option [ngValue]="null">All mapped terms</option>
                    @for (term of filterOptions().terms; track term.id) {
                      <option [ngValue]="term.id">{{ term.school_name ? (term.school_name + ' · ' + term.name) : term.name }}</option>
                    }
                  </select>
                </label>
              }
              @if (filterOptions().grades.length) {
                <label>Grade
                  <select name="filterGrade" [ngModel]="filterGrade()" (ngModelChange)="gradeFilterChanged($event)">
                    <option [ngValue]="null">All grades</option>
                    @for (grade of filterOptions().grades; track grade.name) {
                      <option [ngValue]="grade.name">{{ grade.name }}</option>
                    }
                  </select>
                </label>
              }
              @if (filterOptions().subjects.length) {
                <label>Shared subject
                  <select name="filterSubject" [ngModel]="filterSubjectId()" (ngModelChange)="subjectFilterChanged($event)">
                    <option [ngValue]="null">All shared subjects</option>
                    @for (subject of filterOptions().subjects; track subject.id) {
                      <option [ngValue]="subject.id">{{ subject.name }} ({{ subject.code }})</option>
                    }
                  </select>
                </label>
              }
            </div>
            @if (hasExtraFilters()) {
              <div class="filter-actions-row">
                <span class="chart-subtitle">Active filters: {{ activeFilterDescription() }}</span>
                <button type="button" class="secondary" (click)="clearSecondaryFilters()">Clear filters</button>
              </div>
            }
          }
          @if (isOfficer()) {
            @if (canManagePeriods() && editingPeriod() && periodDraft.status === 'archived') { <p class="notice" role="note">Archived reporting periods are read-only so previously reported results remain stable.</p> }
            @else if (canManagePeriods()) { <form class="form-grid subform" (ngSubmit)="savePeriod()">
              <h3>{{ editingPeriod() ? 'Edit period' : 'Create period' }}</h3>
              <label>Region<select name="regionId" [(ngModel)]="periodDraft.region_id" required><option [ngValue]="null">Choose an authorized region</option>@for (region of regions(); track region.id) { <option [ngValue]="region.id">{{ region.name }}</option> }</select></label>
              <label>Label<input name="label" [(ngModel)]="periodDraft.label" maxlength="120" required></label>
              <label>Start date<input name="startsOn" type="date" [(ngModel)]="periodDraft.starts_on" required></label>
              <label>End date<input name="endsOn" type="date" [(ngModel)]="periodDraft.ends_on" required></label>
              @if (editingPeriod()) { <label>Status<select name="status" [(ngModel)]="periodDraft.status"><option value="active">Active</option><option value="archived">Archived</option></select></label> }
              <div class="wide form-actions"><button type="submit" [disabled]="loading() || !periodDraft.region_id">{{ editingPeriod() ? 'Save period' : 'Create period' }}</button>@if (editingPeriod()) { <button type="button" class="secondary" (click)="newPeriod()">New period</button> }</div>
            </form> } @else { <p class="empty">Your account can view periods for its assigned school, but regional period changes require regional or global Education Officer scope.</p> }
          }
        </section>

        @if (selectedPeriodId !== null) {
          <nav class="report-tabs" role="tablist" aria-label="Analytics sections">
            <button type="button" class="report-tab" role="tab" [attr.aria-selected]="activeSection() === 'all'" (click)="setSection('all')">All sections</button>
            <button type="button" class="report-tab" role="tab" [attr.aria-selected]="activeSection() === 'enrollment'" (click)="setSection('enrollment')">Enrollment</button>
            <button type="button" class="report-tab" role="tab" [attr.aria-selected]="activeSection() === 'academic'" (click)="setSection('academic')">Academic performance</button>
            <button type="button" class="report-tab" role="tab" [attr.aria-selected]="activeSection() === 'attendance'" (click)="setSection('attendance')">Attendance analytics</button>
            <button type="button" class="report-tab" role="tab" [attr.aria-selected]="activeSection() === 'reports'" (click)="setSection('reports')">Reports &amp; exports</button>
          </nav>
        }
      }

      @if (canViewRegionalReports()) {
        @if (report(); as data) {
          @if (showSection('academic') || showSection('enrollment')) {
            <section class="panel"><div class="panel-heading"><div><p class="eyebrow">{{ data.period.label }}</p><h2>Regional performance</h2><p>{{ data.period.starts_on | date:'mediumDate' }} – {{ data.period.ends_on | date:'mediumDate' }}</p></div><button type="button" (click)="download()" [disabled]="loading()">Download aggregate CSV</button></div>
              <p class="notice" role="note">{{ data.coverage.interpretation }}</p>
              <div class="report-kpi-grid" aria-label="Statistical overview">
                <article class="report-kpi-card" data-tone="brand">
                  <span class="report-kpi-value">{{ data.enrollment.total | number }}</span>
                  <span class="report-kpi-label">Enrollment statistics</span>
                  <span class="report-kpi-detail">Distinct students in period-end snapshot across {{ data.enrollment.schools.length }} {{ data.enrollment.schools.length === 1 ? 'school' : 'schools' }}.</span>
                </article>
                <article class="report-kpi-card" data-tone="green">
                  <span class="report-kpi-value">{{ overallSubjectAverage(data) !== null ? (overallSubjectAverage(data) + '%') : '—' }}</span>
                  <span class="report-kpi-label">Academic analytics</span>
                  <span class="report-kpi-detail">Weighted subject average across {{ data.regional_subjects.length }} mapped shared subjects.</span>
                </article>
                <article class="report-kpi-card" data-tone="gold">
                  <span class="report-kpi-value">{{ data.coverage.schools_with_published_results }} / {{ data.coverage.mapped_term_school_count }}</span>
                  <span class="report-kpi-label">School reporting coverage</span>
                  <span class="report-kpi-detail">Schools with published mapped marks out of mapped-term schools.</span>
                </article>
                <article class="report-kpi-card" data-tone="blue">
                  <span class="report-kpi-value">{{ attendanceReport()?.totals?.approved_session_count ?? 0 | number }}</span>
                  <span class="report-kpi-label">Attendance sessions</span>
                  <span class="report-kpi-detail">{{ attendanceReport()?.totals?.attendance_record_count ?? 0 | number }} approved attendance records.</span>
                </article>
              </div>

              @if (showSection('enrollment')) {
                <h3>Enrollment analytics · By school, grade &amp; reporting period</h3>
                <p class="help">{{ data.enrollment.snapshot_note }} {{ data.enrollment.total }} distinct students included.</p>
                @if (data.enrollment.unresolved_transfer_student_count > 0) {
                  <p class="notice" role="alert">{{ data.enrollment.unresolved_transfer_student_count }} student(s) with an unresolved or period-end transfer were excluded from school attribution.</p>
                }
                <div class="charts-split-grid">
                  <article class="chart-card">
                    <h4>Enrollment by school</h4>
                    <p class="chart-subtitle">Distinct students in active scope at {{ data.period.ends_on | date:'mediumDate' }}</p>
                    @if (!data.enrollment.schools.length) {
                      <p class="empty">No active period-end enrollments match the current filters.</p>
                    } @else {
                      <div class="analytics-bars">
                        @for (school of data.enrollment.schools; track school.school_id) {
                          <div class="analytics-bar-row">
                            <div class="analytics-bar-meta">
                              <strong>{{ school.school_name }}</strong>
                              <span>{{ school.student_count | number }} students ({{ sharePercent(school.student_count, data.enrollment.total) | number:'1.0-1' }}%)</span>
                            </div>
                            <div class="analytics-track" role="progressbar" [attr.aria-valuenow]="school.student_count" aria-valuemin="0" [attr.aria-valuemax]="maxSchoolEnrollment(data)">
                              <span class="analytics-fill" [style.width.%]="barPercent(school.student_count, maxSchoolEnrollment(data))"></span>
                            </div>
                          </div>
                        }
                      </div>
                    }
                  </article>

                  <article class="chart-card">
                    <h4>Enrollment by grade</h4>
                    <p class="chart-subtitle">Grouped by grade level across authorized schools</p>
                    @if (!(data.enrollment.by_grade?.length)) {
                      <p class="empty">No grade-level enrollment totals are available for the selected filters.</p>
                    } @else {
                      <div class="analytics-bars">
                        @for (gradeRow of data.enrollment.by_grade!; track gradeRow.grade_name) {
                          <div class="analytics-bar-row">
                            <div class="analytics-bar-meta">
                              <strong>{{ gradeRow.grade_name }}</strong>
                              <span>{{ gradeRow.student_count | number }} students ({{ sharePercent(gradeRow.student_count, data.enrollment.total) | number:'1.0-1' }}%)</span>
                            </div>
                            <div class="analytics-track" role="progressbar" [attr.aria-valuenow]="gradeRow.student_count" aria-valuemin="0" [attr.aria-valuemax]="maxGradeEnrollment(data)">
                              <span class="analytics-fill" data-tone="blue" [style.width.%]="barPercent(gradeRow.student_count, maxGradeEnrollment(data))"></span>
                            </div>
                          </div>
                        }
                      </div>
                    }
                  </article>
                </div>

                @if (enrollmentTrendPlot(); as plot) {
                  <article class="chart-card">
                    <h4>Enrollment trend across reporting periods</h4>
                    <div class="chart-legend">
                      <span class="legend-item"><span class="legend-swatch"></span> Period-end distinct enrollment</span>
                    </div>
                    <div class="trend-svg-wrap">
                      <svg class="trend-svg" viewBox="0 0 560 190" role="img" aria-label="Enrollment trend across reporting periods">
                        <line x1="40" y1="20" x2="40" y2="145" stroke="#cbd5e1" stroke-width="1" />
                        <line x1="40" y1="145" x2="530" y2="145" stroke="#cbd5e1" stroke-width="1" />
                        <polyline fill="none" stroke="#186049" stroke-width="3" [attr.points]="plot.pointsAttr" />
                        @for (dot of plot.dots; track dot.label) {
                          <circle [attr.cx]="dot.x" [attr.cy]="dot.y" r="5" fill="#186049" stroke="#ffffff" stroke-width="2" />
                          <text class="trend-point-label" [attr.x]="dot.x" [attr.y]="dot.y - 10" text-anchor="middle">{{ dot.valueLabel }}</text>
                          <text class="trend-axis-label" [attr.x]="dot.x" y="168" text-anchor="middle">{{ dot.label }}</text>
                        }
                      </svg>
                    </div>
                  </article>
                } @else if (trendsLoading()) {
                  <p role="status">Loading multi-period enrollment trend…</p>
                } @else if (trendsError()) {
                  <p class="notice error" role="alert">{{ trendsError() }}</p>
                } @else {
                  <p class="help">Multi-period enrollment trend requires at least two reporting periods in the selected region.</p>
                }

                @if (data.enrollment.school_grades?.length) {
                  <div class="table-wrap">
                    <table>
                      <thead><tr><th>School</th><th>Grade</th><th>Students (period end)</th></tr></thead>
                      <tbody>
                        @for (sg of data.enrollment.school_grades!; track (sg.school_id + '-' + sg.grade_name)) {
                          <tr><td>{{ sg.school_name }}</td><td>{{ sg.grade_name }}</td><td>{{ sg.student_count | number }}</td></tr>
                        }
                      </tbody>
                    </table>
                  </div>
                }
              }

              @if (showSection('academic')) {
                <h3>Academic analytics · Regional subject averages &amp; school comparisons</h3>
                @if (!data.regional_subjects.length) {
                  <p class="empty">No published results are eligible for terms mapped to this period and subjects mapped to an active regional subject.</p>
                }
                @if (data.regional_subjects.length || (data.school_comparison?.length)) {
                  <div class="charts-split-grid">
                    <article class="chart-card">
                      <h4>Regional subject averages</h4>
                      <div class="chart-legend">
                        <span class="legend-item"><span class="legend-swatch"></span> Student-weighted published average (%)</span>
                      </div>
                      @if (!data.regional_subjects.length) {
                        <p class="empty">No published mapped subject marks match these filters.</p>
                      } @else {
                        <div class="analytics-bars">
                          @for (subject of data.regional_subjects; track subject.regional_subject_id) {
                            <div class="analytics-bar-row">
                              <div class="analytics-bar-meta">
                                <strong>{{ subject.subject_name }} ({{ subject.subject_code }})</strong>
                                <span>{{ subject.average_percent }}% · {{ subject.student_count }} students · {{ subject.represented_school_count }} {{ subject.represented_school_count === 1 ? 'school' : 'schools' }}</span>
                              </div>
                              <div class="analytics-track" role="progressbar" [attr.aria-valuenow]="subject.average_percent" aria-valuemin="0" aria-valuemax="100">
                                <span class="analytics-fill" [style.width.%]="clampPercent(subject.average_percent)"></span>
                              </div>
                            </div>
                          }
                        </div>
                      }
                    </article>

                    <article class="chart-card">
                      <h4>School performance comparison</h4>
                      <div class="chart-legend">
                        <span class="legend-item"><span class="legend-swatch" data-tone="gold"></span> Published average (%) across mapped subjects</span>
                      </div>
                      @if (!(data.school_comparison?.length)) {
                        <p class="empty">No mapped-term schools match the selected period and filters.</p>
                      } @else {
                        <div class="analytics-bars">
                          @for (school of data.school_comparison!; track school.school_id) {
                            <div class="analytics-bar-row">
                              <div class="analytics-bar-meta">
                                <strong>{{ school.school_name }}</strong>
                                @if (school.average_percent !== null) {
                                  <span>{{ school.average_percent }}% · {{ school.represented_students }} students · {{ school.subject_count }} subjects</span>
                                } @else {
                                  <span>No published results</span>
                                }
                              </div>
                              <div class="analytics-track">
                                <span class="analytics-fill" data-tone="gold" [style.width.%]="clampPercent(school.average_percent ?? 0)"></span>
                              </div>
                            </div>
                          }
                        </div>
                      }
                    </article>
                  </div>
                }

                @if (academicTrendPlot(); as aPlot) {
                  <article class="chart-card">
                    <h4>Academic performance trend across reporting periods</h4>
                    <div class="chart-legend">
                      <span class="legend-item"><span class="legend-swatch" data-tone="gold"></span> Published mapped subject weighted average (%)</span>
                    </div>
                    <div class="trend-svg-wrap">
                      <svg class="trend-svg" viewBox="0 0 560 190" role="img" aria-label="Academic performance trend across reporting periods">
                        <line x1="40" y1="20" x2="40" y2="145" stroke="#cbd5e1" stroke-width="1" />
                        <line x1="40" y1="145" x2="530" y2="145" stroke="#cbd5e1" stroke-width="1" />
                        <polyline fill="none" stroke="#c88a1e" stroke-width="3" [attr.points]="aPlot.pointsAttr" />
                        @for (dot of aPlot.dots; track dot.label) {
                          <circle [attr.cx]="dot.x" [attr.cy]="dot.y" r="5" fill="#c88a1e" stroke="#ffffff" stroke-width="2" />
                          <text class="trend-point-label" [attr.x]="dot.x" [attr.y]="dot.y - 10" text-anchor="middle">{{ dot.valueLabel }}</text>
                          <text class="trend-axis-label" [attr.x]="dot.x" y="168" text-anchor="middle">{{ dot.label }}</text>
                        }
                      </svg>
                    </div>
                  </article>
                } @else if (!trendsLoading() && !trendsError()) {
                  <p class="help">Multi-period academic comparison requires at least two reporting periods with mapped published results.</p>
                }

                <div class="table-wrap"><table><thead><tr><th>Regional subject</th><th>Code</th><th>Represented students with published marks</th><th>Represented schools</th><th>Student-weighted average</th></tr></thead><tbody>@for (subject of data.regional_subjects; track subject.regional_subject_id) { <tr><td>{{ subject.subject_name }}</td><td>{{ subject.subject_code }}</td><td>{{ subject.student_count }}</td><td>{{ subject.represented_school_count }}</td><td>{{ subject.average_percent }}%</td></tr> }</tbody></table></div>

                <h3>School drill-down &amp; enrollment statistics</h3>
                <div class="school-cards-grid">
                  @for (school of data.schools; track school.school_id) {
                    <article class="report-school report-school-card">
                      <h4>{{ school.school_name }}</h4>
                      <p><strong>Enrolled (period end):</strong> {{ enrollmentCountForSchool(data, school.school_id) | number }}</p>
                      @if (!school.subjects.length) { <p>No published mapped-subject marks.</p> }
                      @for (subject of school.subjects; track subject.regional_subject_id) { <p>{{ subject.subject_name }} ({{ subject.subject_code }}): <strong>{{ subject.average_percent }}%</strong> ({{ subject.student_count }} students)</p> }
                    </article>
                  }
                </div>
                @for (school of data.enrollment.schools; track school.school_id) {
                  @if (!hasSchoolPerformanceRow(data, school.school_id)) {
                    <p>{{ school.school_name }}: {{ school.student_count }} enrolled (term not mapped)</p>
                  }
                }

                <div class="subform">
                  <h3>Unmapped terms excluded</h3>
                  @if (!data.unmapped_terms.length) { <p class="empty">All accessible school terms are mapped.</p> }
                  @if (data.unmapped_terms.length) {
                    <ul class="exclusion-list">
                      @for (term of data.unmapped_terms; track term.term_id) { <li>{{ term.school }} · {{ term.academic_year }} · {{ term.term }} — <strong>{{ term.exclusion_reason }}</strong></li> }
                    </ul>
                  }
                  <h3>Local subjects excluded from comparison</h3>
                  @if (!data.unmapped_subjects.length) { <p class="empty">All subjects in mapped-term schools have an active regional subject mapping.</p> }
                  @if (data.unmapped_subjects.length) {
                    <ul class="exclusion-list">
                      @for (subject of data.unmapped_subjects; track subject.subject_id) { <li>{{ subject.school_name }} · {{ subject.subject_name }} ({{ subject.subject_code }}) — <strong>{{ subject.exclusion_reason }}</strong></li> }
                    </ul>
                  }
                </div>
              }
            </section>
          }
        }

        @if (showSection('attendance')) {
          @if (attendanceLoading()) { <p role="status">Loading regional attendance totals…</p> }
          @if (attendanceError()) { <p class="notice error" role="alert">{{ attendanceError() }}</p> }
          @if (attendanceReport(); as attendance) {
            <section class="panel"><div class="panel-heading"><div><p class="eyebrow">Attendance analytics · Approved sessions only</p><h2>Regional attendance summary</h2><p>{{ attendance.period.starts_on | date:'mediumDate' }} – {{ attendance.period.ends_on | date:'mediumDate' }}</p></div><button type="button" class="secondary" (click)="downloadAttendance()" [disabled]="attendanceLoading()">Download aggregate CSV</button></div>
              <p>{{ attendance.aggregation }}</p>
              @if (attendance.coverage; as cov) {
                <p class="notice" role="note">{{ cov.coverage_note }}</p>
                <div class="coverage-grid" aria-label="Attendance submission coverage">
                  <div class="coverage-stat"><strong>{{ attendance.totals.approved_session_count | number }}</strong><span>Approved sessions</span></div>
                  <div class="coverage-stat"><strong>{{ cov.sections_with_approved_sessions }} / {{ cov.eligible_section_count }}</strong><span>Sections covered ({{ cov.section_coverage_percent !== null ? (cov.section_coverage_percent + '%') : '—' }})</span></div>
                  <div class="coverage-stat"><strong>{{ cov.schools_with_approved_sessions }} / {{ cov.total_schools_in_scope }}</strong><span>Schools with approved sessions</span></div>
                  <div class="coverage-stat"><strong>{{ cov.non_approved_sessions.total | number }}</strong><span>Unapproved excluded ({{ cov.non_approved_sessions.submitted }} submitted · {{ cov.non_approved_sessions.draft }} draft · {{ cov.non_approved_sessions.rejected }} rejected)</span></div>
                </div>
              } @else {
                <p><strong>{{ attendance.totals.approved_session_count }}</strong> approved sessions · <strong>{{ attendance.totals.attendance_record_count }}</strong> attendance records</p>
              }

              <div class="charts-split-grid">
                <article class="chart-card">
                  <h4>Status distribution (approved records)</h4>
                  @if (attendance.totals.attendance_record_count === 0) {
                    <p class="empty">No approved attendance records match the current filters.</p>
                  } @else {
                    <div class="chart-legend">
                      <span class="legend-item"><span class="legend-swatch"></span> Present</span>
                      <span class="legend-item"><span class="legend-swatch" data-tone="gold"></span> Late</span>
                      <span class="legend-item"><span class="legend-swatch" data-tone="blue"></span> Excused</span>
                      <span class="legend-item"><span class="legend-swatch" data-tone="red"></span> Absent</span>
                    </div>
                    <div class="analytics-bars">
                      @for (item of attendanceStatusBars(attendance); track item.label) {
                        <div class="analytics-bar-row">
                          <div class="analytics-bar-meta">
                            <strong>{{ item.label }}</strong>
                            <span>{{ item.count | number }} ({{ item.percent | number:'1.0-1' }}%)</span>
                          </div>
                          <div class="analytics-track"><span class="analytics-fill" [attr.data-tone]="item.tone" [style.width.%]="clampPercent(item.percent)"></span></div>
                        </div>
                      }
                    </div>
                  }
                </article>

                <article class="chart-card">
                  <h4>Attendance by grade (present share of approved records)</h4>
                  @if (!visibleAttendanceGrades(attendance).length) {
                    <p class="empty">No grade-level approved attendance sessions are recorded for these filters.</p>
                  } @else {
                    <div class="analytics-bars">
                      @for (gRow of visibleAttendanceGrades(attendance); track gRow.grade_name) {
                        <div class="analytics-bar-row">
                          <div class="analytics-bar-meta">
                            <strong>{{ gRow.grade_name }}</strong>
                            <span>{{ gRow.present_share_percent !== null ? (gRow.present_share_percent + '% present') : 'No approved records' }} · {{ gRow.sections_with_approved_sessions }}/{{ gRow.eligible_section_count }} sections</span>
                          </div>
                          <div class="analytics-track"><span class="analytics-fill" [style.width.%]="clampPercent(gRow.present_share_percent ?? 0)"></span></div>
                        </div>
                      }
                    </div>
                    @if (emptyAttendanceGradesCount(attendance) > 0) {
                      <p class="chart-subtitle">{{ emptyAttendanceGradesCount(attendance) }} other grade(s) in scope currently have 0 approved sessions.</p>
                    }
                  }
                </article>
              </div>

              @if (attendanceDateTrendPlot(attendance); as dPlot) {
                <article class="chart-card">
                  <h4>Approved attendance trend over dates</h4>
                  <div class="chart-legend">
                    <span class="legend-item"><span class="legend-swatch" data-tone="blue"></span> Present share (%) of approved attendance records per session date</span>
                  </div>
                  <div class="trend-svg-wrap">
                    <svg class="trend-svg" viewBox="0 0 560 190" role="img" aria-label="Approved attendance trend over dates">
                      <line x1="40" y1="20" x2="40" y2="145" stroke="#cbd5e1" stroke-width="1" />
                      <line x1="40" y1="145" x2="530" y2="145" stroke="#cbd5e1" stroke-width="1" />
                      <polyline fill="none" stroke="#3b82f6" stroke-width="3" [attr.points]="dPlot.pointsAttr" />
                      @for (dot of dPlot.dots; track dot.label) {
                        <circle [attr.cx]="dot.x" [attr.cy]="dot.y" r="5" fill="#3b82f6" stroke="#ffffff" stroke-width="2" />
                        <text class="trend-point-label" [attr.x]="dot.x" [attr.y]="dot.y - 10" text-anchor="middle">{{ dot.valueLabel }}</text>
                        <text class="trend-axis-label" [attr.x]="dot.x" y="168" text-anchor="middle">{{ dot.label }}</text>
                      }
                    </svg>
                  </div>
                </article>
              }
              @if (attendancePeriodTrendPlot(); as apPlot) {
                <article class="chart-card">
                  <h4>Approved attendance trend across reporting periods</h4>
                  <div class="chart-legend">
                    <span class="legend-item"><span class="legend-swatch" data-tone="blue"></span> Present share (%) across periods</span>
                  </div>
                  <div class="trend-svg-wrap">
                    <svg class="trend-svg" viewBox="0 0 560 190" role="img" aria-label="Attendance trend across reporting periods">
                      <line x1="40" y1="20" x2="40" y2="145" stroke="#cbd5e1" stroke-width="1" />
                      <line x1="40" y1="145" x2="530" y2="145" stroke="#cbd5e1" stroke-width="1" />
                      <polyline fill="none" stroke="#3b82f6" stroke-width="3" [attr.points]="apPlot.pointsAttr" />
                      @for (dot of apPlot.dots; track dot.label) {
                        <circle [attr.cx]="dot.x" [attr.cy]="dot.y" r="5" fill="#3b82f6" stroke="#ffffff" stroke-width="2" />
                        <text class="trend-point-label" [attr.x]="dot.x" [attr.y]="dot.y - 10" text-anchor="middle">{{ dot.valueLabel }}</text>
                        <text class="trend-axis-label" [attr.x]="dot.x" y="168" text-anchor="middle">{{ dot.label }}</text>
                      }
                    </svg>
                  </div>
                </article>
              }

              <div class="table-wrap"><table><thead><tr><th>School</th><th>Approved sessions</th><th>Sections covered</th><th>Records</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Other</th><th>Present share</th></tr></thead><tbody>
                @for (school of attendance.schools; track school.school_id) {
                  <tr>
                    <td>{{ school.school_name }}</td>
                    <td>{{ school.approved_session_count }}</td>
                    <td>@if (school.eligible_section_count !== undefined) { {{ school.sections_with_approved_sessions ?? 0 }} / {{ school.eligible_section_count }} } @else { — }</td>
                    <td>{{ school.attendance_record_count }}</td>
                    <td>{{ school.records_by_status.present }}</td>
                    <td>{{ school.records_by_status.absent }}</td>
                    <td>{{ school.records_by_status.late }}</td>
                    <td>{{ school.records_by_status.excused }}</td>
                    <td>{{ school.records_by_status.other }}</td>
                    <td>{{ school.present_share_percent !== null && school.present_share_percent !== undefined ? (school.present_share_percent + '%') : '—' }}</td>
                  </tr>
                }
              </tbody></table></div>
              @if (!attendance.schools.length) { <p class="empty">No schools are available within this reporting period's authorized region.</p> }
            </section>
          } @else if (!attendanceLoading() && !attendanceError() && selectedPeriodId !== null) { <section class="panel"><p class="empty">No regional attendance summary is available for this period.</p></section> }
        }

        @if (showSection('reports') && selectedPeriodId !== null) {
          <section class="panel" aria-labelledby="reports-exports-title">
            <div class="panel-heading">
              <div>
                <p class="eyebrow">Aggregate preview &amp; CSV export</p>
                <h2 id="reports-exports-title">Reports &amp; exports</h2>
              </div>
              <button type="button" (click)="downloadSelectedReport()" [disabled]="loading() || attendanceLoading()">Export scoped CSV</button>
            </div>
            <div class="filters">
              <label>Select report to preview &amp; export
                <select name="exportReportType" [ngModel]="selectedExportType()" (ngModelChange)="selectedExportType.set($event)">
                  <option value="overview">Overview (Enrollment, Academic &amp; Attendance)</option>
                  <option value="enrollment">Enrollment snapshot (School &amp; Grade)</option>
                  <option value="academic">Academic performance (Subjects &amp; Schools)</option>
                  <option value="attendance">Attendance analytics (Schools, Grades &amp; Dates)</option>
                </select>
              </label>
            </div>
            <div class="export-meta-card">
              <div><strong>Access scope</strong><span>{{ report()?.scope_label ?? accessScopeLabel() }}</span></div>
              <div><strong>Reporting period</strong><span>{{ report()?.period?.label ?? 'Selected period' }}</span></div>
              <div><strong>Filters</strong><span>{{ activeFilterDescription() }}</span></div>
              <div><strong>Privacy rule</strong><span>Aggregate-only (no student IDs, names, or individual marks)</span></div>
            </div>
            @if (exportPreviewRows().length === 0) {
              <p class="empty">No aggregate rows match the selected report and filters.</p>
            } @else {
              <div class="table-wrap">
                <table>
                  <thead><tr><th>Section</th><th>Dimension / Label</th><th>Metric 1</th><th>Metric 2</th></tr></thead>
                  <tbody>
                    @for (row of exportPreviewRows(); track $index) {
                      <tr><td>{{ row.section }}</td><td>{{ row.label }}</td><td>{{ row.primary }}</td><td>{{ row.secondary }}</td></tr>
                    }
                  </tbody>
                </table>
              </div>
            }
          </section>
        }
      }

      @if (isOfficer()) {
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
  styleUrls: ['../students/student-operations.component.scss', './regional-reporting.component.scss'],
})
export class RegionalReportingComponent {
  private readonly api = inject(RegionalReportingService);
  private readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute, { optional: true });
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly periods = signal<RegionalPeriod[]>([]);
  readonly regions = signal<Array<{ id: number; name: string }>>([]);
  readonly accessibleSchools = signal<Array<{ id: number; name: string; region_id: number }>>([]);
  readonly accessLevel = signal<'global' | 'regional' | 'school' | 'director'>('regional');
  readonly filterRegionId = signal<number | null>(null);
  readonly filterSchoolId = signal<number | null>(null);
  readonly filterAcademicYearId = signal<number | null>(null);
  readonly filterTermId = signal<number | null>(null);
  readonly filterGrade = signal<string | null>(null);
  readonly filterSubjectId = signal<number | null>(null);
  readonly activeSection = signal<ReportSectionTab>('all');
  readonly selectedExportType = signal<RegionalReportExportType>('overview');
  readonly canManagePeriods = signal(false);
  readonly report = signal<RegionalReport | null>(null);
  readonly attendanceReport = signal<RegionalAttendanceReport | null>(null);
  readonly attendanceLoading = signal(false);
  readonly attendanceError = signal<string | null>(null);
  readonly trends = signal<RegionalTrendPoint[]>([]);
  readonly trendsLoading = signal(false);
  readonly trendsError = signal<string | null>(null);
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
  readonly canViewRegionalReports = computed(() => this.isOfficer() || this.isDirector());
  readonly filterOptions = computed(() => this.report()?.filter_options ?? { academic_years: [], terms: [], grades: [], subjects: [] });
  readonly filteredPeriods = computed(() => {
    const regionId = this.filterRegionId();
    return regionId === null ? this.periods() : this.periods().filter((period) => period.region_id === regionId);
  });
  readonly periodSchoolOptions = computed(() => {
    const selected = this.periods().find((period) => period.id === this.selectedPeriodId) ?? null;
    const targetRegionId = selected?.region_id ?? this.filterRegionId();
    const list = this.accessibleSchools();
    return targetRegionId === null ? list : list.filter((school) => school.region_id === targetRegionId);
  });
  readonly accessScopeLabel = computed(() => {
    const user = this.auth.currentUser();
    const officerScope = user?.education_officer_scope;
    const level = this.isDirector() && !this.isOfficer() ? 'director' : (officerScope?.access_level ?? this.accessLevel());
    if (level === 'global') return 'Global Education Officer (all regions)';
    if (level === 'school') {
      const schoolName = officerScope?.school_name ?? this.accessibleSchools()[0]?.name ?? user?.schools?.[0]?.name;
      return schoolName ? `School Education Officer · ${schoolName}` : 'School Education Officer';
    }
    if (level === 'director') {
      const schoolName = this.schools()[0]?.name;
      return schoolName ? `Director · ${schoolName} region` : 'Director regional view';
    }
    const regionName = officerScope?.region_name ?? this.regions()[0]?.name;
    return regionName ? `Regional Education Officer · ${regionName}` : 'Regional Education Officer';
  });
  readonly enrollmentTrendPlot = computed<TrendSvgPlot | null>(() => {
    const pts = this.trends();
    if (pts.length < 2) return null;
    const maxVal = Math.max(1, ...pts.map((item) => item.enrollment_total));
    return this.buildSvgPlot(pts.map((item) => ({
      label: item.period.label,
      value: item.enrollment_total,
      valueLabel: `${item.enrollment_total}`,
      subLabel: item.period.ends_on,
    })), maxVal);
  });
  readonly academicTrendPlot = computed<TrendSvgPlot | null>(() => {
    const valid = this.trends().filter((item) => item.academic_average_percent !== null);
    if (valid.length < 2) return null;
    return this.buildSvgPlot(valid.map((item) => ({
      label: item.period.label,
      value: item.academic_average_percent ?? 0,
      valueLabel: `${item.academic_average_percent}%`,
      subLabel: item.period.ends_on,
    })), 100);
  });
  readonly attendancePeriodTrendPlot = computed<TrendSvgPlot | null>(() => {
    const valid = this.trends().filter((item) => item.present_share_percent !== null);
    if (valid.length < 2) return null;
    return this.buildSvgPlot(valid.map((item) => ({
      label: item.period.label,
      value: item.present_share_percent ?? 0,
      valueLabel: `${item.present_share_percent}%`,
      subLabel: `${item.approved_session_count} sessions`,
    })), 100);
  });
  readonly exportPreviewRows = computed<Array<{ section: string; label: string; primary: string; secondary: string }>>(() => {
    const type = this.selectedExportType();
    const rep = this.report();
    const att = this.attendanceReport();
    const rows: Array<{ section: string; label: string; primary: string; secondary: string }> = [];

    if ((type === 'overview' || type === 'enrollment') && rep) {
      rows.push({
        section: 'Enrollment',
        label: 'Period-end snapshot total',
        primary: `${rep.enrollment.total} distinct students`,
        secondary: `${rep.enrollment.schools.length} school(s)`,
      });
      for (const s of rep.enrollment.schools) {
        rows.push({ section: 'Enrollment · School', label: s.school_name, primary: `${s.student_count} students`, secondary: `${this.sharePercent(s.student_count, rep.enrollment.total).toFixed(1)}% of scope` });
      }
      for (const g of rep.enrollment.by_grade ?? []) {
        rows.push({ section: 'Enrollment · Grade', label: g.grade_name, primary: `${g.student_count} students`, secondary: '' });
      }
    }

    if ((type === 'overview' || type === 'academic') && rep) {
      for (const subj of rep.regional_subjects) {
        rows.push({
          section: 'Academic · Subject',
          label: `${subj.subject_name} (${subj.subject_code})`,
          primary: `${subj.average_percent}%`,
          secondary: `${subj.student_count} students · ${subj.represented_school_count} school(s)`,
        });
      }
      for (const sc of rep.school_comparison ?? []) {
        rows.push({
          section: 'Academic · School',
          label: sc.school_name,
          primary: sc.average_percent !== null ? `${sc.average_percent}%` : 'No published marks',
          secondary: `${sc.represented_students} students · ${sc.subject_count} subject(s)`,
        });
      }
    }

    if ((type === 'overview' || type === 'attendance') && att) {
      rows.push({
        section: 'Attendance · Totals',
        label: att.period.label,
        primary: `${att.totals.approved_session_count} approved sessions (${att.totals.attendance_record_count} records)`,
        secondary: att.totals.present_share_percent !== null && att.totals.present_share_percent !== undefined
          ? `${att.totals.present_share_percent}% present share`
          : 'No approved records',
      });
      for (const s of att.schools) {
        rows.push({
          section: 'Attendance · School',
          label: s.school_name,
          primary: `${s.approved_session_count} sessions · ${s.attendance_record_count} records`,
          secondary: s.present_share_percent !== null && s.present_share_percent !== undefined ? `${s.present_share_percent}% present` : 'No approved records',
        });
      }
      for (const g of att.by_grade ?? []) {
        rows.push({
          section: 'Attendance · Grade',
          label: g.grade_name,
          primary: `${g.approved_session_count} sessions · ${g.sections_with_approved_sessions}/${g.eligible_section_count} sections`,
          secondary: g.present_share_percent !== null ? `${g.present_share_percent}% present` : 'No approved records',
        });
      }
    }

    return rows;
  });

  selectedPeriodId: number | null = null;
  schoolId: number | null = null;
  catalogRegionId: number | null = null;
  catalogDraft: { name: string; code: string; status: 'active' | 'inactive' } = this.emptyCatalogDraft();
  private editingCatalogId: number | null = null;
  periodDraft: { region_id: number | null; label: string; starts_on: string; ends_on: string; status: 'active' | 'archived' } = this.emptyPeriodDraft();
  private readonly termSelections = new Map<number, number>();
  private readonly subjectSelections = new Map<number, number>();

  constructor() {
    this.route?.queryParamMap.subscribe((params) => {
      const section = params.get('section') as ReportSectionTab | null;
      if (section && ['all', 'enrollment', 'academic', 'attendance', 'reports'].includes(section)) {
        this.activeSection.set(section);
      }
    });
    this.refresh();
  }

  setSection(section: ReportSectionTab): void {
    this.activeSection.set(section);
  }

  showSection(section: Exclude<ReportSectionTab, 'all'>): boolean {
    const active = this.activeSection();
    return active === 'all' || active === section;
  }

  hasExtraFilters(): boolean {
    return this.filterAcademicYearId() !== null
      || this.filterTermId() !== null
      || this.filterGrade() !== null
      || this.filterSubjectId() !== null
      || (this.accessLevel() !== 'school' && this.filterSchoolId() !== null);
  }

  activeFilterDescription(): string {
    const parts: string[] = [];
    const schoolId = this.filterSchoolId();
    if (schoolId !== null) {
      const schoolName = this.accessibleSchools().find((s) => s.id === schoolId)?.name ?? `School #${schoolId}`;
      parts.push(`School: ${schoolName}`);
    } else {
      parts.push('School: All authorized schools');
    }
    if (this.filterAcademicYearId() !== null) {
      const yr = this.filterOptions().academic_years.find((y) => y.id === this.filterAcademicYearId());
      parts.push(`Year: ${yr?.name ?? this.filterAcademicYearId()}`);
    }
    if (this.filterTermId() !== null) {
      const trm = this.filterOptions().terms.find((t) => t.id === this.filterTermId());
      parts.push(`Mapped term: ${trm?.name ?? this.filterTermId()}`);
    }
    if (this.filterGrade() !== null) parts.push(`Grade: ${this.filterGrade()}`);
    if (this.filterSubjectId() !== null) {
      const subj = this.filterOptions().subjects.find((s) => s.id === this.filterSubjectId());
      parts.push(`Subject: ${subj ? `${subj.name} (${subj.code})` : this.filterSubjectId()}`);
    }
    return parts.join(' · ');
  }

  clearSecondaryFilters(): void {
    if (this.accessLevel() !== 'school') {
      this.filterSchoolId.set(null);
    }
    this.filterAcademicYearId.set(null);
    this.filterTermId.set(null);
    this.filterGrade.set(null);
    this.filterSubjectId.set(null);
    if (this.selectedPeriodId !== null) {
      this.loadPeriodAnalytics(this.selectedPeriodId);
    }
  }

  refresh(): void {
    this.error.set(null);
    if (this.canViewRegionalReports()) {
      this.loading.set(true);
      this.api.periods().subscribe({ next: ({ data }) => {
        this.periods.set(data.periods);
        this.regions.set(data.regions);
        this.accessibleSchools.set(data.schools ?? []);
        if (data.access_level) this.accessLevel.set(data.access_level);
        this.canManagePeriods.set(data.can_manage);
        this.loading.set(false);
        if (this.isOfficer()) {
          this.catalogRegionId ??= data.regions[0]?.id ?? null;
          this.loadCatalog();
        }
        if (this.accessLevel() === 'school' && (data.schools?.length ?? 0) > 0) {
          this.filterSchoolId.set(data.schools![0].id);
        } else if (this.filterSchoolId() !== null && !(data.schools ?? []).some((s) => s.id === this.filterSchoolId())) {
          this.filterSchoolId.set(null);
        }
        const candidates = this.filteredPeriods();
        if (this.selectedPeriodId !== null && candidates.some((period) => period.id === this.selectedPeriodId)) {
          this.selectPeriod(this.selectedPeriodId);
        } else if (candidates.length) {
          const preferred = this.pickPreferredPeriod(candidates);
          this.selectPeriod(preferred?.id ?? candidates[0].id);
        } else if (this.periodDraft.region_id === null) {
          this.periodDraft.region_id = data.regions[0]?.id ?? null;
        }
      }, error: (error: unknown) => {
        this.report.set(null);
        this.attendanceReport.set(null);
        this.trends.set([]);
        this.fail(error);
      } });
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
    this.filterAcademicYearId.set(null);
    this.filterTermId.set(null);
    const period = this.periods().find((item) => item.id === id);
    if (!period) { this.newPeriod(); return; }
    this.periodDraft = { region_id: period.region_id, label: period.label, starts_on: period.starts_on, ends_on: period.ends_on, status: period.status };
    const scopedSchools = this.periodSchoolOptions();
    if (this.accessLevel() === 'school' && scopedSchools.length) {
      this.filterSchoolId.set(scopedSchools[0].id);
    } else if (this.filterSchoolId() !== null && !scopedSchools.some((school) => school.id === this.filterSchoolId())) {
      this.filterSchoolId.set(null);
    }
    this.loadPeriodAnalytics(period.id);
  }

  regionFilterChanged(regionId: number | null): void {
    this.filterRegionId.set(regionId);
    if (this.accessLevel() !== 'school') {
      this.filterSchoolId.set(null);
    }
    this.filterAcademicYearId.set(null);
    this.filterTermId.set(null);
    this.filterSubjectId.set(null);
    const nextPeriod = this.filteredPeriods()[0]?.id ?? null;
    this.selectPeriod(nextPeriod);
  }

  schoolFilterChanged(schoolId: number | null): void {
    this.filterSchoolId.set(schoolId);
    this.filterAcademicYearId.set(null);
    this.filterTermId.set(null);
    if (this.selectedPeriodId !== null) {
      this.loadPeriodAnalytics(this.selectedPeriodId);
    }
  }

  academicYearFilterChanged(yearId: number | null): void {
    this.filterAcademicYearId.set(yearId);
    this.filterTermId.set(null);
    if (this.selectedPeriodId !== null) {
      this.loadReport(this.selectedPeriodId);
      this.loadAttendanceReport(this.selectedPeriodId);
    }
  }

  termFilterChanged(termId: number | null): void {
    this.filterTermId.set(termId);
    if (this.selectedPeriodId !== null) {
      this.loadReport(this.selectedPeriodId);
      this.loadAttendanceReport(this.selectedPeriodId);
    }
  }

  gradeFilterChanged(grade: string | null): void {
    this.filterGrade.set(grade);
    if (this.selectedPeriodId !== null) {
      this.loadPeriodAnalytics(this.selectedPeriodId);
    }
  }

  subjectFilterChanged(subjectId: number | null): void {
    this.filterSubjectId.set(subjectId);
    if (this.selectedPeriodId !== null) {
      this.loadPeriodAnalytics(this.selectedPeriodId);
    }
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
      if (this.selectedPeriodId !== null) this.loadReport(this.selectedPeriodId);
    }, error: (error: unknown) => this.fail(error) });
  }

  unmapTerm(termId: number): void {
    if (this.schoolId === null) return;
    this.loading.set(true); this.error.set(null);
    this.api.unmapTerm(this.schoolId, termId).subscribe({ next: () => {
      this.termSelections.delete(termId); this.notice.set('School term mapping removed and audited.'); this.loadSchoolMappings();
      if (this.selectedPeriodId !== null) this.loadReport(this.selectedPeriodId);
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
      if (this.selectedPeriodId !== null) this.loadReport(this.selectedPeriodId);
    }, error: (error: unknown) => { this.subjectMappingLoading.set(false); this.fail(error); } });
  }

  unmapSubject(subjectId: number): void {
    const schoolId = this.schoolId;
    if (schoolId === null) return;
    this.subjectMappingLoading.set(true); this.error.set(null);
    this.api.unmapSubject(schoolId, subjectId).subscribe({ next: () => {
      this.subjectSelections.delete(subjectId); this.notice.set('Subject mapping removed and audited.'); this.loadSubjectMappings();
      if (this.selectedPeriodId !== null) this.loadReport(this.selectedPeriodId);
    }, error: (error: unknown) => { this.subjectMappingLoading.set(false); this.fail(error) } });
  }

  download(): void {
    if (this.selectedPeriodId === null) return;
    const periodId = this.selectedPeriodId;
    const schoolId = this.filterSchoolId();
    const arg = this.hasOnlySimpleSchoolFilter()
      ? (schoolId ?? undefined)
      : this.currentSummaryFilters();
    this.loading.set(true);
    this.api.export(periodId, arg).subscribe({ next: (blob) => {
      this.triggerBlobDownload(blob, schoolId ? `ems-regional-results-${periodId}-school-${schoolId}.csv` : `ems-regional-results-${periodId}.csv`);
      this.loading.set(false); this.notice.set('Aggregate regional CSV downloaded.');
    }, error: (error: unknown) => this.fail(error) });
  }

  downloadAttendance(): void {
    if (this.selectedPeriodId === null) return;
    const periodId = this.selectedPeriodId;
    const schoolId = this.filterSchoolId();
    this.attendanceLoading.set(true);
    this.api.export(periodId, { ...this.currentSummaryFilters(), report_type: 'attendance' }).subscribe({
      next: (blob) => {
        this.triggerBlobDownload(blob, schoolId ? `ems-regional-attendance-${periodId}-school-${schoolId}.csv` : `ems-regional-attendance-${periodId}.csv`);
        this.attendanceLoading.set(false);
        this.notice.set('Aggregate regional attendance CSV downloaded.');
      },
      error: (error: unknown) => {
        this.attendanceLoading.set(false);
        this.fail(error);
      },
    });
  }

  downloadSelectedReport(): void {
    if (this.selectedPeriodId === null) return;
    const periodId = this.selectedPeriodId;
    const reportType = this.selectedExportType();
    const schoolId = this.filterSchoolId();
    this.loading.set(true);
    this.api.export(periodId, { ...this.currentSummaryFilters(), report_type: reportType }).subscribe({
      next: (blob) => {
        const suffix = schoolId ? `-school-${schoolId}` : '';
        this.triggerBlobDownload(blob, `ems-regional-${reportType}-${periodId}${suffix}.csv`);
        this.loading.set(false);
        this.notice.set(`Aggregate ${reportType} CSV downloaded.`);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  overallSubjectAverage(report: RegionalReport): number | null {
    const totalStudents = report.regional_subjects.reduce((sum, item) => sum + item.student_count, 0);
    if (totalStudents <= 0) return null;
    const weighted = report.regional_subjects.reduce((sum, item) => sum + item.average_percent * item.student_count, 0) / totalStudents;
    return Number(weighted.toFixed(2));
  }

  enrollmentCountForSchool(report: RegionalReport, schoolId: number): number {
    return report.enrollment.schools.find((item) => item.school_id === schoolId)?.student_count ?? 0;
  }

  maxSchoolEnrollment(report: RegionalReport): number {
    return Math.max(1, ...report.enrollment.schools.map((item) => item.student_count));
  }

  maxGradeEnrollment(report: RegionalReport): number {
    return Math.max(1, ...(report.enrollment.by_grade ?? []).map((item) => item.student_count));
  }

  sharePercent(count: number, total: number): number {
    if (total <= 0) return 0;
    return (count / total) * 100;
  }

  barPercent(value: number, max: number): number {
    if (max <= 0 || !Number.isFinite(value)) return 0;
    return this.clampPercent((value / max) * 100);
  }

  hasSchoolPerformanceRow(report: RegionalReport, schoolId: number): boolean {
    return report.schools.some((item) => item.school_id === schoolId);
  }

  clampPercent(value: number): number {
    if (!Number.isFinite(value)) return 0;
    return Math.max(0, Math.min(100, value));
  }

  attendanceStatusBars(report: RegionalAttendanceReport): Array<{ label: string; count: number; percent: number; tone: string }> {
    const total = report.totals.attendance_record_count;
    const counts = report.totals.records_by_status;
    return [
      { label: 'Present', count: counts.present, tone: '' },
      { label: 'Late', count: counts.late, tone: 'gold' },
      { label: 'Excused', count: counts.excused, tone: 'blue' },
      { label: 'Absent', count: counts.absent, tone: 'red' },
      { label: 'Other', count: counts.other, tone: 'muted' },
    ].map((item) => ({
      ...item,
      percent: total > 0 ? (item.count / total) * 100 : 0,
    }));
  }

  attendanceDateTrendPlot(report: RegionalAttendanceReport): TrendSvgPlot | null {
    const valid = (report.trend_by_date ?? []).filter((day) => day.present_share_percent !== null);
    if (!valid.length) return null;
    return this.buildSvgPlot(valid.map((day) => ({
      label: day.date.slice(5),
      value: day.present_share_percent ?? 0,
      valueLabel: `${day.present_share_percent}%`,
      subLabel: `${day.approved_session_count} sessions`,
    })), 100);
  }

  visibleAttendanceGrades(report: RegionalAttendanceReport) {
    return (report.by_grade ?? []).filter((g) => g.approved_session_count > 0 || g.attendance_record_count > 0);
  }

  emptyAttendanceGradesCount(report: RegionalAttendanceReport): number {
    return (report.by_grade ?? []).length - this.visibleAttendanceGrades(report).length;
  }

  private loadPeriodAnalytics(periodId: number): void {
    this.loadReport(periodId);
    this.loadAttendanceReport(periodId);
    this.loadTrends(periodId);
  }

  private hasOnlySimpleSchoolFilter(): boolean {
    return this.filterAcademicYearId() === null
      && this.filterTermId() === null
      && this.filterGrade() === null
      && this.filterSubjectId() === null;
  }

  private currentSummaryFilters(): RegionalReportFilters {
    return {
      school_id: this.filterSchoolId(),
      academic_year_id: this.filterAcademicYearId(),
      term_id: this.filterTermId(),
      grade: this.filterGrade(),
      regional_subject_id: this.filterSubjectId(),
    };
  }

  private loadReport(periodId: number): void {
    this.loading.set(true);
    this.error.set(null);
    const arg = this.hasOnlySimpleSchoolFilter()
      ? (this.filterSchoolId() ?? undefined)
      : this.currentSummaryFilters();
    this.api.summary(periodId, arg).subscribe({
      next: ({ data }) => {
        if (this.selectedPeriodId === periodId) this.report.set(data);
        this.loading.set(false);
      },
      error: (error: unknown) => {
        this.report.set(null);
        this.fail(error);
      },
    });
  }

  private loadAttendanceReport(periodId: number): void {
    this.attendanceLoading.set(true);
    this.attendanceError.set(null);
    const arg = this.hasOnlySimpleSchoolFilter()
      ? (this.filterSchoolId() ?? undefined)
      : this.currentSummaryFilters();
    this.api.attendanceSummary(periodId, arg).subscribe({
      next: ({ data }) => {
        if (this.selectedPeriodId === periodId) this.attendanceReport.set(data);
        this.attendanceLoading.set(false);
      },
      error: (error: unknown) => {
        this.attendanceReport.set(null);
        this.attendanceLoading.set(false);
        if (error instanceof HttpErrorResponse) this.attendanceError.set(error.error?.message ?? 'Regional attendance totals could not be loaded.');
        else this.attendanceError.set('Regional attendance totals could not be loaded.');
      },
    });
  }

  private loadTrends(periodId: number): void {
    if (typeof this.api.trends !== 'function') {
      this.trends.set([]);
      return;
    }
    const period = this.periods().find((p) => p.id === periodId);
    const regionId = this.filterRegionId() ?? period?.region_id ?? null;
    this.trendsLoading.set(true);
    this.trendsError.set(null);
    this.api.trends({
      region_id: regionId,
      school_id: this.filterSchoolId(),
      grade: this.filterGrade(),
      regional_subject_id: this.filterSubjectId(),
    }).subscribe({
      next: ({ data }) => {
        this.trends.set(data.periods);
        this.trendsLoading.set(false);
      },
      error: (error: unknown) => {
        this.trends.set([]);
        this.trendsLoading.set(false);
        if (error instanceof HttpErrorResponse) this.trendsError.set(error.error?.message ?? 'Trend data could not be loaded.');
        else this.trendsError.set('Trend data could not be loaded.');
      },
    });
  }

  private buildSvgPlot(items: Array<{ label: string; value: number; valueLabel: string; subLabel: string }>, maxVal: number): TrendSvgPlot {
    const left = 65;
    const right = 505;
    const top = 30;
    const bottom = 140;
    const spanX = items.length > 1 ? (right - left) / (items.length - 1) : 0;
    const safeMax = maxVal > 0 ? maxVal : 1;
    const dots = items.map((item, idx) => {
      const x = items.length === 1 ? (left + right) / 2 : Math.round(left + idx * spanX);
      const ratio = Math.max(0, Math.min(1, item.value / safeMax));
      const y = Math.round(bottom - ratio * (bottom - top));
      return {
        x,
        y,
        label: item.label.length > 18 ? `${item.label.slice(0, 16)}…` : item.label,
        valueLabel: item.valueLabel,
        subLabel: item.subLabel,
      };
    });
    return {
      pointsAttr: dots.map((dot) => `${dot.x},${dot.y}`).join(' '),
      dots,
    };
  }

  private triggerBlobDownload(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  private emptyPeriodDraft(): RegionalReportingComponent['periodDraft'] {
    return { region_id: null, label: '', starts_on: '', ends_on: '', status: 'active' };
  }

  private pickPreferredPeriod(periods: RegionalPeriod[]): RegionalPeriod | null {
    if (!periods.length) return null;
    const today = new Date().toISOString().slice(0, 10);
    const active = periods.filter((p) => p.status === 'active');
    return active.find((p) => p.starts_on <= today && p.ends_on >= today)
      ?? active.find((p) => p.starts_on <= today)
      ?? active[0]
      ?? periods[0];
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
