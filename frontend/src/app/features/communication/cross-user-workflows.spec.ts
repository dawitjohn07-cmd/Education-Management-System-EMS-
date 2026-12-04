import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { environment } from '../../../environments/environment';
import { AttendanceWorkspaceComponent } from '../attendance/attendance-workspace.component';
import { StudentApiService, StudentView } from '../students/student-api.service';
import { StudentMobilityComponent } from '../students/student-mobility.component';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { AssessmentWorkspaceComponent } from '../assessments/assessment-workspace.component';
import { CommunicationApiService } from './communication-api.service';

describe('Cross-user workflow fixes', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('normalizes raw Laravel paginator JSON in CommunicationApiService so meta.total is always defined', () => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), CommunicationApiService],
    });

    const service = TestBed.inject(CommunicationApiService);
    const httpMock = TestBed.inject(HttpTestingController);

    let announcementTotal = -1;
    service.announcements().subscribe((page) => {
      announcementTotal = page.meta.total;
    });

    const announcementsReq = httpMock.expectOne(`${environment.apiUrl}/communication/announcements`);
    announcementsReq.flush({
      current_page: 1,
      last_page: 1,
      total: 3,
      data: [],
    });

    expect(announcementTotal).toBe(3);

    let messageTotal = -1;
    service.messages().subscribe((page) => {
      messageTotal = page.meta.total;
    });

    const messagesReq = httpMock.expectOne(`${environment.apiUrl}/communication/messages`);
    messagesReq.flush({
      current_page: 1,
      last_page: 2,
      total: 12,
      data: [],
    });

    expect(messageTotal).toBe(12);
    httpMock.verify();
  });

  it('allows transfer approval controls only for source-school Directors', async () => {
    await TestBed.configureTestingModule({
      imports: [StudentMobilityComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 20,
              name: 'Destination Director',
              email: 'director.b@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['director'],
              schools: [{ id: 2, name: 'School B' }],
            }),
          },
        },
        {
          provide: StudentApiService,
          useValue: {
            mobility: vi.fn(() => of({
              data: [
                {
                  id: 101,
                  student_id: 50,
                  type: 'transfer',
                  status: 'pending',
                  from_school_id: 1,
                  to_school_id: 2,
                  effective_on: '2026-12-05',
                  reason: 'Relocation',
                  review_note: null,
                  student: { id: 50, registration_number: 'ST-50', first_name: 'Hana', last_name: 'Tadesse' },
                  from_school: { id: 1, name: 'School A' },
                  to_school: { id: 2, name: 'School B' },
                },
                {
                  id: 102,
                  student_id: 51,
                  type: 'transfer',
                  status: 'pending',
                  from_school_id: 2,
                  to_school_id: 1,
                  effective_on: '2026-12-05',
                  reason: 'Transfer out',
                  review_note: null,
                  student: { id: 51, registration_number: 'ST-51', first_name: 'Dawit', last_name: 'Kebede' },
                  from_school: { id: 2, name: 'School B' },
                  to_school: { id: 1, name: 'School A' },
                },
              ],
              meta: { current_page: 1, last_page: 1, total: 2 },
            })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentMobilityComponent);
    fixture.detectChanges();

    const [incoming, outgoing] = fixture.componentInstance.requests();
    expect(fixture.componentInstance.canReviewTransfer(incoming)).toBe(false);
    expect(fixture.componentInstance.canReviewTransfer(outgoing)).toBe(true);
  });

  it('scopes AttendanceWorkspaceComponent enrollments to the selected section when loading and submitting attendance', async () => {
    const multiEnrollmentStudent: StudentView = {
      id: 9,
      user_id: null,
      school_id: 5,
      registration_number: 'ST-009',
      first_name: 'Marta',
      middle_name: null,
      last_name: 'Alemu',
      date_of_birth: null,
      gender: 'female',
      status: 'active',
      enrollments: [
        {
          id: 901,
          academic_year_id: 53,
          academic_year: '2026-2027',
          school_class_id: 250,
          school_class: 'Class 7A',
          class: 'Class 7A',
          grade: 'Grade 7',
          section_id: 300,
          section: 'A',
          enrolled_on: '2026-09-01',
          status: 'active',
        },
        {
          id: 902,
          academic_year_id: 52,
          academic_year: '2025-2026',
          school_class_id: 240,
          school_class: 'Class 6A',
          class: 'Class 6A',
          grade: 'Grade 6',
          section_id: 299,
          section: 'A',
          enrolled_on: '2025-09-01',
          status: 'active',
        },
      ],
    };

    await TestBed.configureTestingModule({
      imports: [AttendanceWorkspaceComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 30,
              name: 'Teacher One',
              email: 'teacher@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['teacher'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        {
          provide: AssessmentApiService,
          useValue: {
            options: vi.fn(() => of({
              data: {
                assignments: [{
                  teacher_assignment_id: 1,
                  class_subject_id: 2,
                  section_id: 300,
                  section: 'A',
                  school_class_id: 250,
                  school_class: 'Class 7A',
                  grade: 'Grade 7',
                  school_id: 5,
                  academic_year_id: 53,
                  academic_year: '2026-2027',
                  subject_id: 3,
                  subject: 'Math',
                  subject_code: 'MTH',
                  terms: [],
                }],
                assessment_types: ['Quiz'],
              },
            })),
          },
        },
        {
          provide: StudentApiService,
          useValue: {
            list: vi.fn(() => of({
              data: [multiEnrollmentStudent],
              meta: { current_page: 1, last_page: 1, total: 1 },
            })),
          },
        },
      ],
    }).compileComponents();

    const httpMock = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(AttendanceWorkspaceComponent);
    fixture.detectChanges();

    httpMock.match(`${environment.apiUrl}/attendance/sessions?per_page=50`)
      .forEach((req) => req.flush({ data: [] }));

    expect(fixture.componentInstance.sectionEnrollments(multiEnrollmentStudent).map((e) => e.id)).toEqual([901]);

    fixture.componentInstance.createSession();
    const postReq = httpMock.expectOne(`${environment.apiUrl}/attendance/sessions`);
    expect(postReq.request.body.records).toEqual([
      { student_enrollment_id: 901, status: 'present' },
    ]);
    postReq.flush({ data: { id: 1 } });
  });

  it('auto-selects and loads the first linked child published results for a Parent on AssessmentWorkspaceComponent', async () => {
    const assessmentApi = {
      children: vi.fn(() => of({
        data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' }],
      })),
      results: vi.fn(() => of({
        data: {
          student: { id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre', school_id: 5 },
          grading_scale: { id: 1, name: 'Menelik Standard Scale' },
          assessment_results: [{
            id: 10,
            school_id: 5,
            school_name: 'Menelik',
            title: '[Demo] Term 1 Physics Quiz',
            assessment_date: '2026-11-24',
            subject: { id: 234, name: 'Physics', code: 'DEMO-PHY' },
            marks_obtained: '86.00',
            maximum_marks: '100.00',
            feedback: 'Demo sample',
          }],
          subject_results: [{
            school_id: 5,
            school_name: 'Menelik',
            academic_year_id: 53,
            academic_year: '2026-2027',
            term_id: 2,
            term: 'Term 1',
            subject_id: 234,
            subject: 'Physics',
            marks_obtained: '86.00',
            maximum_marks: '100.00',
            percentage: 86,
            grade: 'A',
            grade_point: '4.00',
            assessment_count: 1,
          }],
          term_summaries: [],
          overall: { percentage: 86, grade: 'A' },
        },
      })),
    };

    await TestBed.configureTestingModule({
      imports: [AssessmentWorkspaceComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 531,
              name: 'john Gebre',
              email: 'dawityohansg@gmail.com',
              email_verified: true,
              must_change_password: false,
              roles: ['parent'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: AssessmentApiService, useValue: assessmentApi },
        { provide: StudentApiService, useValue: {} },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(AssessmentWorkspaceComponent);
    fixture.detectChanges();

    expect(assessmentApi.children).toHaveBeenCalledTimes(1);
    expect(assessmentApi.results).toHaveBeenCalledWith(257);
    expect(fixture.componentInstance.selectedChildId()).toBe(257);
    expect(fixture.nativeElement.textContent).toContain('[Demo] Term 1 Physics Quiz');
  });
});
