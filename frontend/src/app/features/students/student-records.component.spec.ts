import { HttpEventType, HttpResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of, Subject } from 'rxjs';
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

  it('allows the owning student to upload and preview a photo from the ID card camera icon and validates type/size', async () => {
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:student-photo-preview');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});

    const uploadSubject = new Subject<unknown>();
    const photoBlob = new Blob(['img'], { type: 'image/jpeg' });
    const recordsApi = {
      documents: vi.fn(() => of({ data: [] })),
      currentIdCard: vi.fn(() => of({
        data: {
          id: 21,
          card_number: 'EMS-L3WVJXVZHELLMXOA',
          issued_on: '2026-12-01',
          expires_on: '2030-10-05',
          status: 'active',
          student: {
            id: 257,
            registration_number: 'UGR/4343/19',
            first_name: 'Dawit',
            middle_name: 'Yohans',
            last_name: 'Gebre',
            school_id: 5,
            school: 'Menelik',
            academic_year: '2027-2028',
            grade: 'Grade 9',
            school_class: 'Grade 9',
            section: 'A',
            has_photo: false,
            photo_updated_at: null,
          },
          issued_by: { id: 101, name: 'Dave' },
        },
      })),
      studentPhoto: vi.fn(() => of(photoBlob)),
      uploadStudentPhoto: vi.fn(() => uploadSubject.asObservable()),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 530,
              name: 'Dawit Yohans Gebre',
              email: 'dawit@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['student'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: StudentRecordsApiService, useValue: recordsApi },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        {
          provide: AssessmentApiService,
          useValue: {
            myResults: vi.fn(() => of({
              data: {
                student: { id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' },
              },
            })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    const trigger = fixture.nativeElement.querySelector('.id-card-photo-trigger') as HTMLButtonElement | null;
    const fileInput = fixture.nativeElement.querySelector('.id-card-photo-input') as HTMLInputElement | null;
    expect(trigger).not.toBeNull();
    expect(trigger?.getAttribute('aria-label')).toBe('Upload student photo');
    expect(trigger?.querySelector('svg')).not.toBeNull();
    expect(fileInput).not.toBeNull();
    expect(fixture.nativeElement.querySelector('.id-card-photo-img')).toBeNull();

    // Clicking the camera icon opens the file chooser
    const inputClickSpy = vi.spyOn(fileInput as HTMLInputElement, 'click').mockImplementation(() => {});
    trigger?.click();
    expect(inputClickSpy).toHaveBeenCalledTimes(1);

    // Invalid file type rejected without API call
    const badFile = new File(['%PDF-1.4'], 'bad.pdf', { type: 'application/pdf' });
    Object.defineProperty(fileInput as HTMLInputElement, 'files', { value: [badFile], configurable: true });
    fileInput?.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    expect(recordsApi.uploadStudentPhoto).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('#student-id-card-panel')?.textContent).toContain('Choose a JPG, PNG, or WEBP photo.');

    // Oversized file rejected without API call
    const hugeFile = new File([new Uint8Array(5 * 1024 * 1024 + 10)], 'huge.jpg', { type: 'image/jpeg' });
    Object.defineProperty(fileInput as HTMLInputElement, 'files', { value: [hugeFile], configurable: true });
    fileInput?.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    expect(recordsApi.uploadStudentPhoto).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('#student-id-card-panel')?.textContent).toContain('The photo must be 5 MB or smaller.');

    // Valid photo shows progress then renders cropped image preview
    const goodFile = new File(['jpegdata'], 'portrait.jpg', { type: 'image/jpeg' });
    Object.defineProperty(fileInput as HTMLInputElement, 'files', { value: [goodFile], configurable: true });
    fileInput?.dispatchEvent(new Event('change'));
    expect(recordsApi.uploadStudentPhoto).toHaveBeenCalledWith(257, goodFile);

    uploadSubject.next({ type: HttpEventType.UploadProgress, loaded: 50, total: 100 });
    fixture.detectChanges();
    expect(trigger?.disabled).toBe(true);
    expect(trigger?.getAttribute('aria-label')).toBe('Uploading student photo');
    expect(fixture.nativeElement.querySelector('#student-id-card-panel')?.textContent).toContain('Uploading photo… 50%');

    uploadSubject.next(new HttpResponse({ body: { data: { has_photo: true, photo_updated_at: '2026-12-08T19:00:00Z' }, message: 'Student photo updated.' } }));
    uploadSubject.complete();
    fixture.detectChanges();

    expect(trigger?.disabled).toBe(false);
    expect(trigger?.getAttribute('aria-label')).toBe('Replace student photo');

    expect(fixture.nativeElement.querySelector('#student-id-card-panel')?.textContent).toContain('Student photo updated.');
    const imgEl = fixture.nativeElement.querySelector('.id-card-photo-img') as HTMLImageElement | null;
    expect(imgEl).not.toBeNull();
    expect(imgEl?.getAttribute('src')).toBe('blob:student-photo-preview');
  });

  it('displays the uploaded student photo to linked Parents without showing the upload trigger', async () => {
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:parent-view-photo');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});

    const recordsApi = {
      documents: vi.fn(() => of({ data: [] })),
      currentIdCard: vi.fn(() => of({
        data: {
          id: 22,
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
            has_photo: true,
            photo_updated_at: '2026-12-08T19:00:00Z',
          },
          issued_by: { id: 101, name: 'Record Officer' },
        },
      })),
      studentPhoto: vi.fn(() => of(new Blob(['img'], { type: 'image/jpeg' }))),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 531,
              name: 'Parent User',
              email: 'parent@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['parent'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: StudentRecordsApiService, useValue: recordsApi },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        {
          provide: AssessmentApiService,
          useValue: {
            children: vi.fn(() => of({
              data: [{ id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' }],
            })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    expect(recordsApi.studentPhoto).toHaveBeenCalledWith(257);
    const imgEl = fixture.nativeElement.querySelector('.id-card-photo-img') as HTMLImageElement | null;
    expect(imgEl).not.toBeNull();
    expect(imgEl?.getAttribute('src')).toBe('blob:parent-view-photo');
    expect(fixture.nativeElement.querySelector('.id-card-photo-trigger')).toBeNull();
  });

  it('lets owning students upload eligible record categories with progress, blocks duplicates until rejected, and validates files separately', async () => {
    const uploadSubject = new Subject<unknown>();
    const initialDocsResponse = {
      data: [
        {
          id: 90,
          student_id: 257,
          document_type: 'medical_record',
          category_label: 'Medical Record',
          original_name: 'clinic-old.pdf',
          mime_type: 'application/pdf',
          size_bytes: 512,
          status: 'rejected' as const,
          review_note: 'Missing clinic stamp.',
          uploaded_by: { id: 530, name: 'Dawit Yohans Gebre' },
          reviewed_by: { id: 102, name: 'Director' },
          reviewed_at: '2026-12-08T12:00:00Z',
          created_at: '2026-12-07T10:00:00Z',
        },
      ],
      can_upload: true,
      eligible_categories: [
        { code: 'birth_certificate', label: 'Birth Certificate' },
        { code: 'medical_record', label: 'Medical Record' },
        { code: 'previous_transcript', label: 'Previous Transcript' },
      ],
    };
    const afterUploadDocsResponse = {
      data: [
        {
          id: 91,
          student_id: 257,
          document_type: 'birth_certificate',
          category_label: 'Birth Certificate',
          original_name: 'birth-cert.pdf',
          mime_type: 'application/pdf',
          size_bytes: 1024,
          status: 'pending' as const,
          review_note: null,
          uploaded_by: { id: 530, name: 'Dawit Yohans Gebre' },
          reviewed_by: null,
          reviewed_at: null,
          created_at: '2026-12-09T10:00:00Z',
        },
        ...initialDocsResponse.data,
      ],
      can_upload: true,
      eligible_categories: [
        { code: 'medical_record', label: 'Medical Record' },
        { code: 'previous_transcript', label: 'Previous Transcript' },
      ],
    };

    const recordsApi = {
      documents: vi.fn()
        .mockReturnValueOnce(of(initialDocsResponse))
        .mockReturnValueOnce(of(afterUploadDocsResponse)),
      currentIdCard: vi.fn(() => of({ data: null })),
      uploadDocumentWithProgress: vi.fn(() => uploadSubject.asObservable()),
    };

    await TestBed.configureTestingModule({
      imports: [StudentRecordsComponent],
      providers: [
        {
          provide: AuthService,
          useValue: {
            currentUser: signal({
              id: 530,
              name: 'Dawit Yohans Gebre',
              email: 'dawit@example.test',
              email_verified: true,
              must_change_password: false,
              roles: ['student'],
              schools: [{ id: 5, name: 'Menelik' }],
            }),
          },
        },
        { provide: StudentRecordsApiService, useValue: recordsApi },
        { provide: StudentApiService, useValue: { list: vi.fn(() => of({ data: [], meta: { total: 0 } })) } },
        {
          provide: AssessmentApiService,
          useValue: {
            myResults: vi.fn(() => of({
              data: {
                student: { id: 257, registration_number: 'UGR/4343/19', first_name: 'Dawit', middle_name: 'Yohans', last_name: 'Gebre' },
              },
            })),
          },
        },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(StudentRecordsComponent);
    fixture.detectChanges();

    const docsPanel = fixture.nativeElement.querySelector('#student-documents-panel') as HTMLElement;
    const categorySelect = docsPanel.querySelector('select[name="documentType"]') as HTMLSelectElement;
    const optionLabels = Array.from(categorySelect.options).map((option) => option.textContent?.trim());
    expect(optionLabels).toEqual(['Choose record category', 'Birth Certificate', 'Medical Record', 'Previous Transcript']);
    expect(optionLabels).not.toContain('PDF');
    expect(optionLabels).not.toContain('JPG');
    expect(docsPanel.textContent).toContain('Missing clinic stamp.');

    // Invalid file format & oversized file fail validation without calling backend
    const fileInput = docsPanel.querySelector('input[name="documentFile"]') as HTMLInputElement;
    const badDoc = new File(['word'], 'record.docx', { type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' });
    Object.defineProperty(fileInput, 'files', { value: [badDoc], configurable: true });
    fileInput.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    expect(docsPanel.textContent).toContain('Choose a PDF, JPG, or PNG file.');
    fixture.componentInstance.uploadDocument(fileInput);
    expect(recordsApi.uploadDocumentWithProgress).not.toHaveBeenCalled();

    const hugePdf = new File([new Uint8Array(10 * 1024 * 1024 + 10)], 'huge.pdf', { type: 'application/pdf' });
    Object.defineProperty(fileInput, 'files', { value: [hugePdf], configurable: true });
    fileInput.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    expect(docsPanel.textContent).toContain('The file must be 10 MB or smaller.');

    // Valid upload shows progress and disables duplicate submission while uploading
    const validPdf = new File(['%PDF-1.4'], 'birth-cert.pdf', { type: 'application/pdf' });
    Object.defineProperty(fileInput, 'files', { value: [validPdf], configurable: true });
    fileInput.dispatchEvent(new Event('change'));
    fixture.componentInstance.documentType = 'birth_certificate';
    fixture.detectChanges();

    fixture.componentInstance.uploadDocument(fileInput);
    expect(recordsApi.uploadDocumentWithProgress).toHaveBeenCalledTimes(1);
    expect(recordsApi.uploadDocumentWithProgress).toHaveBeenCalledWith(257, 'birth_certificate', validPdf);

    uploadSubject.next({ type: HttpEventType.UploadProgress, loaded: 60, total: 100 });
    fixture.detectChanges();
    expect(docsPanel.textContent).toContain('Uploading document… 60%');

    // Second click while uploading is ignored
    fixture.componentInstance.uploadDocument(fileInput);
    expect(recordsApi.uploadDocumentWithProgress).toHaveBeenCalledTimes(1);

    uploadSubject.next(new HttpResponse({ body: { data: afterUploadDocsResponse.data[0] } }));
    uploadSubject.complete();
    fixture.detectChanges();

    expect(docsPanel.textContent).toContain('Document uploaded and sent for review.');
    const updatedLabels = Array.from(categorySelect.options).map((option) => option.textContent?.trim());
    expect(updatedLabels).toEqual(['Choose record category', 'Medical Record', 'Previous Transcript']);
    expect(updatedLabels).not.toContain('Birth Certificate');
    expect(docsPanel.textContent).toContain('birth-cert.pdf');
    expect(docsPanel.textContent).toContain('Missing clinic stamp.');
    expect(docsPanel.querySelector('.doc-upload-card')).not.toBeNull();
    expect(docsPanel.querySelector('.doc-count-pill')?.textContent?.trim()).toBe('2 records');
    const firstRowLabels = Array.from(docsPanel.querySelectorAll('.doc-table tbody tr:first-child td'))
      .map((cell) => (cell as HTMLElement).getAttribute('data-label'));
    expect(firstRowLabels).toEqual(['Category', 'File', 'Status', 'Review note', 'Uploaded', 'Actions']);
  });

  it('adds a Print button beneath each Record Officer issued ID card for individual printing while preserving bulk Print this page', async () => {
    const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});
    const recordsApi = {
      bulkIdCards: vi.fn(() => of({
        data: [
          {
            id: 101,
            card_number: 'EMS-5-2026-001',
            issued_on: '2026-10-01',
            expires_on: '2030-10-01',
            status: 'active',
            student: {
              id: 257,
              registration_number: 'UGR/4343/19',
              first_name: 'Dawit',
              middle_name: 'Yohans',
              last_name: 'Gebre',
              school_id: 5,
              school: 'Menelik',
              academic_year: '2027-2028',
              grade: 'Grade 9',
              school_class: 'Grade 9',
              section: 'A',
              has_photo: false,
            },
            issued_by: { id: 101, name: 'Dave' },
          },
          {
            id: 102,
            card_number: 'EMS-5-2026-002',
            issued_on: '2026-10-01',
            expires_on: '2030-10-01',
            status: 'active',
            student: {
              id: 260,
              registration_number: 'DEMO-ST-002',
              first_name: 'Hana',
              middle_name: 'Tsegaye',
              last_name: 'Bekele',
              school_id: 5,
              school: 'Menelik',
              academic_year: '2026-2027',
              grade: 'Grade 7',
              school_class: 'Grade 7',
              section: 'A',
              has_photo: false,
            },
            issued_by: { id: 101, name: 'Dave' },
          },
        ],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 2 },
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
              name: 'Dave',
              email: 'dave@example.test',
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

    const items = Array.from(fixture.nativeElement.querySelectorAll('.bulk-id-card-item')) as HTMLElement[];
    expect(items.length).toBe(2);

    const individualPrintBtns = Array.from(fixture.nativeElement.querySelectorAll('.bulk-id-card-item .id-card-print-btn')) as HTMLButtonElement[];
    expect(individualPrintBtns.length).toBe(2);
    expect(individualPrintBtns[0].getAttribute('aria-label')).toBe('Print ID card for Dawit Yohans Gebre');
    expect(individualPrintBtns[1].getAttribute('aria-label')).toBe('Print ID card for Hana Tsegaye Bekele');

    // Individual print marks only the selected student's card and triggers window.print()
    let classesDuringIndividualPrint: string[] = [];
    let targetsDuringIndividualPrint = 0;
    printSpy.mockImplementationOnce(() => {
      classesDuringIndividualPrint = [...document.body.classList];
      targetsDuringIndividualPrint = fixture.nativeElement.querySelectorAll('.bulk-id-card-item.is-print-target').length;
    });
    individualPrintBtns[1].click();
    expect(printSpy).toHaveBeenCalledTimes(1);
    expect(classesDuringIndividualPrint).toContain('ems-id-card-printing');
    expect(classesDuringIndividualPrint).toContain('ems-id-card-single');
    expect(targetsDuringIndividualPrint).toBe(1);
    expect(items[0].classList.contains('is-print-target')).toBe(false);
    expect(items[1].classList.contains('is-print-target')).toBe(true);

    // afterprint cleans up body classes and target state
    window.dispatchEvent(new Event('afterprint'));
    fixture.detectChanges();
    expect(document.body.classList.contains('ems-id-card-printing')).toBe(false);
    expect(document.body.classList.contains('ems-id-card-single')).toBe(false);
    expect(fixture.componentInstance.printingCardId()).toBeNull();

    // Bulk Print this page prints all displayed cards (no single-card restriction class)
    const bulkBtn = Array.from(fixture.nativeElement.querySelectorAll('.bulk-id-card-print > .panel-heading button') as NodeListOf<HTMLButtonElement>)
      .find((btn) => btn.textContent?.trim() === 'Print this page');
    expect(bulkBtn).not.toBeUndefined();

    let classesDuringBulkPrint: string[] = [];
    printSpy.mockImplementationOnce(() => {
      classesDuringBulkPrint = [...document.body.classList];
    });
    bulkBtn?.click();
    expect(printSpy).toHaveBeenCalledTimes(2);
    expect(classesDuringBulkPrint).toContain('ems-id-card-printing');
    expect(classesDuringBulkPrint).not.toContain('ems-id-card-single');

    window.dispatchEvent(new Event('afterprint'));
    fixture.detectChanges();
    expect(document.body.classList.contains('ems-id-card-printing')).toBe(false);
  });
});
