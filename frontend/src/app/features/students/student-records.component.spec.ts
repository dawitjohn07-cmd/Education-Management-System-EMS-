import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { AssessmentApiService } from '../assessments/assessment-api.service';
import { StudentApiService } from './student-api.service';
import { StudentRecordsApiService } from './student-records-api.service';
import { StudentRecordsComponent } from './student-records.component';

describe('StudentRecordsComponent (ID card design & scoped views)', () => {
  it('auto-selects first linked child for a Parent and renders the school ID card with authorized fields only', async () => {
    const recordsApi = {
      documents: vi.fn(() => of({
        data: [
          {
            id: 9,
            student_id: 257,
            school_id: 5,
            document_type: 'birth_certificate',
            original_name: 'ugr-4343-19-birth-certificate.pdf',
            mime_type: 'application/pdf',
            size_bytes: 128,
            status: 'verified',
            review_note: null,
            reviewed_at: '2026-12-03T10:00:00Z',
            created_at: '2026-12-02T10:00:00Z',
          },
        ],
      })),
      currentIdCard: vi.fn(() => of({
        data: {
          id: 19,
          card_number: 'EMS-5-UGR434319-01',
          issued_on: '2026-10-01',
          expires_on: '2027-07-31',
          status: 'active',
          student: {
            id: 257,
            registration_number: 'UGR/4343/19',
            first_name: 'Dawit',
            middle_name: 'Yohans',
            last_name: 'Gebre',
            school_id: 5,
            school: 'Menelik',
            academic_year: '2026-2027',
            grade: 'Grade 6',
            school_class: 'Class 6',
            section: 'B',
          },
          issued_by: { id: 101, name: 'Record Officer' },
        },
      })),
    };

    const assessmentApi = {
      children: vi.fn(() => of({
        data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' }],
      })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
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
        { provide: StudentRecordsApiService, useValue: recordsApi },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        { provide: AssessmentApiService, useValue: assessmentApi },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    expect(assessmentApi.children).toHaveBeenCalledTimes(1);
    expect(recordsApi.documents).toHaveBeenCalledWith(257);
    expect(recordsApi.currentIdCard).toHaveBeenCalledWith(257);

    const cardEl = fixture.nativeElement.querySelector('.school-id-card') as HTMLElement | null;
    expect(cardEl).not.toBeNull();
    const text = cardEl?.textContent ?? '';
    expect(text).toContain('Menelik');
    expect(text).toContain('Dawit Yohans Gebre');
    expect(text).toContain('Grade 6 · Section B');
    expect(text).toContain('2026-2027');
    expect(text).toContain('UGR/4343/19');
    expect(text).toContain('EMS-5-UGR434319-01');
    expect(text).toContain('Oct 1, 2026');
    expect(text).toContain('Jul 31, 2027');
    expect(text).toContain('Active');
    expect(text).toContain('Issued by Record Officer');
    expect(text).not.toContain('QR');
    expect(text).not.toContain('Section Section');
    expect(fixture.nativeElement.querySelector('.id-card-emblem')).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.id-card-photo')).not.toBeNull();
  });

  it('renders bulk school ID cards for Record Officer without duplicating Section prefix', async () => {
    const recordsApi = {
      bulkIdCards: vi.fn(() => of({
        data: [
          {
            id: 1,
            card_number: 'EMS-5-2026-001',
            issued_on: '2026-09-15',
            expires_on: '2027-07-31',
            status: 'active',
            student: {
              id: 260,
              registration_number: 'DEMO-ST-001',
              first_name: 'Hana',
              middle_name: 'Abebe',
              last_name: 'Tadesse',
              school_id: 5,
              school: 'Menelik',
              academic_year: '2026-2027',
              grade: 'Grade 7',
              school_class: 'Grade 7',
              section: 'Section A',
            },
            issued_by: { id: 101, name: 'Record Officer' },
          },
        ],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
      })),
      documents: vi.fn(() => of({ data: [] })),
      currentIdCard: vi.fn(() => of({ data: null })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 101,
              name: 'Record Officer',
              email: 'dawitjohn07@gmail.com',
              email_verified: true,
              must_change_password: false,
              roles: ['record_officer'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: StudentRecordsApiService, useValue: recordsApi },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    expect(recordsApi.bulkIdCards).toHaveBeenCalledWith(5, 1);
    const bulkCards = fixture.nativeElement.querySelectorAll('.bulk-id-card-grid .school-id-card');
    expect(bulkCards.length).toBe(1);
    expect(bulkCards[0].textContent).toContain('Menelik');
    expect(bulkCards[0].textContent).toContain('Hana Abebe Tadesse');
    expect(bulkCards[0].textContent).toContain('Grade 7 · Section A');
    expect(bulkCards[0].textContent).not.toContain('Section Section');
    expect(bulkCards[0].textContent).toContain('EMS-5-2026-001');
  });

  it('uses an accessible confirmation dialog instead of window.confirm for bulk ID card issuance and shows feedback inside the bulk card', async () => {
    const confirmSpy = vi.spyOn(window, 'confirm');
    const recordsApi = {
      bulkIdCards: vi.fn(() => of({ data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } })),
      issueBulkIdCards: vi.fn(() => of({ data: [{ id: 10 }, { id: 11 }] })),
      documents: vi.fn(() => of({ data: [] })),
      currentIdCard: vi.fn(() => of({ data: null })),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 101,
              name: 'Record Officer',
              email: 'ro@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['record_officer'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: StudentRecordsApiService, useValue: recordsApi },
        {
          provide: StudentApiService,
          useValue: {
            list: vi.fn(() => of({
              data: [
                { id: 1, registration_number: 'DEMO-ST-001', first_name: 'Hana', last_name: 'Tadesse' },
                { id: 2, registration_number: 'DEMO-ST-002', first_name: 'Dawit', last_name: 'Bekele' },
              ],
              meta: { total: 2 },
            })),
          },
        },
        { provide: AssessmentApiService, useValue: { children: vi.fn(() => of({ data: [] })) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    fixture.componentInstance.selectedBulkStudentIds.set([1, 2]);
    fixture.componentInstance.issueBulkIdCards();
    fixture.detectChanges();

    expect(confirmSpy).not.toHaveBeenCalled();
    const dialog = fixture.nativeElement.querySelector('[role="alertdialog"]') as HTMLElement | null;
    expect(dialog).not.toBeNull();
    expect(dialog?.textContent).toContain('Issue 2 student ID card(s)?');

    fixture.componentInstance.confirmDialogAction(null);
    fixture.detectChanges();

    expect(recordsApi.issueBulkIdCards).toHaveBeenCalledTimes(1);
    const bulkPanel = fixture.nativeElement.querySelector('#bulk-id-issue-panel') as HTMLElement;
    expect(bulkPanel.textContent).toContain('2 ID card(s) issued successfully.');
  });
});
