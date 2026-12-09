<?php

use App\Http\Controllers\Api\Academics\AcademicStructureController;
use App\Http\Controllers\Api\AccountManagementController;
use App\Http\Controllers\Api\Assessments\AssessmentController;
use App\Http\Controllers\Api\Assessments\AssessmentMarksController;
use App\Http\Controllers\Api\Assessments\AssessmentNotificationsController;
use App\Http\Controllers\Api\Assessments\AssessmentOptionsController;
use App\Http\Controllers\Api\Assessments\AssessmentReportsController;
use App\Http\Controllers\Api\Assessments\AssessmentReviewController;
use App\Http\Controllers\Api\Assessments\FinalSubjectResultController;
use App\Http\Controllers\Api\Assessments\GradingScalesController;
use App\Http\Controllers\Api\Assessments\StudentRankingController;
use App\Http\Controllers\Api\Assessments\StudentResultsController;
use App\Http\Controllers\Api\Assignments\AssignmentController;
use App\Http\Controllers\Api\Attendance\AttendanceSessionController;
use App\Http\Controllers\Api\Attendance\SchoolAttendanceReportController;
use App\Http\Controllers\Api\Attendance\StudentAttendanceController;
use App\Http\Controllers\Api\Attendance\TeacherAttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommunicationController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\RegionalReportingController;
use App\Http\Controllers\Api\RegionalSubjectController;
use App\Http\Controllers\Api\Students\StudentController;
use App\Http\Controllers\Api\Students\StudentMobilityController;
use App\Http\Controllers\Api\Students\StudentRecordsController;
use App\Http\Controllers\Api\Teachers\TeacherAccountController;
use App\Http\Controllers\Api\Timetables\ExamScheduleController;
use App\Http\Controllers\Api\Timetables\TimetableController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/status', function (): JsonResponse {
    $result = DB::selectOne(
        'select current_database() as database, current_setting(\'server_version\') as version',
    );

    return response()->json([
        'status' => 'ok',
        'database' => 'connected',
        'database_name' => $result->database,
        'database_version' => $result->version,
        'connection' => config('database.default'),
        'driver' => config('database.connections.'.config('database.default').'.driver'),
    ]);
});

Route::prefix('auth')->middleware('throttle:6,1')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('/password/forgot', [PasswordResetController::class, 'sendCode'])->name('auth.password.forgot');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('auth.password.reset');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('auth.email.verify');
});

Route::prefix('auth')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->group(function (): void {
    Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('auth.profile.update');
    Route::put('/password', [AuthController::class, 'updatePassword'])->name('auth.password.update');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')
        ->name('auth.email.verification-notification');
    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
});

Route::prefix('admin/accounts')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('admin.accounts.')->group(function (): void {
    Route::get('/options', [AccountManagementController::class, 'options'])->name('options');
    Route::get('/audit', [AccountManagementController::class, 'audit'])->name('audit');
    Route::get('/', [AccountManagementController::class, 'index'])->name('index');
    Route::post('/', [AccountManagementController::class, 'store'])->name('store');
    Route::put('/{user}/access', [AccountManagementController::class, 'updateAccess'])->whereNumber('user')->name('access.update');
    Route::put('/{user}/status', [AccountManagementController::class, 'updateStatus'])->whereNumber('user')->name('status.update');
    Route::delete('/{user}', [AccountManagementController::class, 'destroy'])->whereNumber('user')->name('destroy');
});

Route::prefix('regional-reporting')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('regional-reporting.')->group(function (): void {
    Route::get('/subjects', [RegionalSubjectController::class, 'index'])->name('subjects.index');
    Route::post('/subjects', [RegionalSubjectController::class, 'store'])->name('subjects.store');
    Route::put('/subjects/{regionalSubject}', [RegionalSubjectController::class, 'update'])->name('subjects.update');
    Route::get('/schools/{school}/subject-mappings', [RegionalSubjectController::class, 'mappingOptions'])->name('schools.subject-mappings.options');
    Route::put('/schools/{school}/subjects/{subject}', [RegionalSubjectController::class, 'mapSchoolSubject'])->name('schools.subjects.map');
    Route::delete('/schools/{school}/subjects/{subject}', [RegionalSubjectController::class, 'removeSchoolSubjectMapping'])->name('schools.subjects.unmap');
    Route::get('/periods', [RegionalReportingController::class, 'periods'])->name('periods.index');
    Route::get('/trends', [RegionalReportingController::class, 'trends'])->name('trends');
    Route::post('/periods', [RegionalReportingController::class, 'storePeriod'])->name('periods.store');
    Route::put('/periods/{period}', [RegionalReportingController::class, 'updatePeriod'])->name('periods.update');
    Route::get('/periods/{period}/unmapped-terms', [RegionalReportingController::class, 'unmappedTerms'])->name('periods.unmapped-terms');
    Route::get('/periods/{period}/summary', [RegionalReportingController::class, 'summary'])->name('periods.summary');
    Route::get('/periods/{period}/attendance-summary', [RegionalReportingController::class, 'attendanceSummary'])->name('periods.attendance-summary');
    Route::get('/periods/{period}/export', [RegionalReportingController::class, 'export'])->name('periods.export');
    Route::get('/periods/{period}/schools/{school}', [RegionalReportingController::class, 'schoolSummary'])->name('periods.schools.show');
    Route::get('/schools/{school}/term-mappings', [RegionalReportingController::class, 'mappingOptions'])->name('schools.term-mappings.options');
    Route::get('/schools/{school}/term-mappings/status', [RegionalReportingController::class, 'mappingStatus'])->name('schools.term-mappings.status');
    Route::put('/schools/{school}/terms/{term}', [RegionalReportingController::class, 'mapTerm'])->name('schools.terms.map');
    Route::delete('/schools/{school}/terms/{term}', [RegionalReportingController::class, 'removeTermMapping'])->name('schools.terms.unmap');
});

Route::get('/schools/{school}/students/roster/export', [StudentController::class, 'exportRoster'])
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('student-rosters.export');
Route::get('/schools/{school}/parents', [StudentController::class, 'schoolParentsAtSchool'])
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('schools.parents.index');
Route::post('/schools/{school}/parents', [StudentController::class, 'storeParentAccountAtSchool'])
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('schools.parents.store');

Route::post('/teachers', [TeacherAccountController::class, 'store'])
    ->middleware(['auth:sanctum', 'password.setup', 'role.data-scope'])
    ->name('teachers.store');
Route::get('/teachers', [TeacherAccountController::class, 'index'])
    ->middleware(['auth:sanctum', 'password.setup', 'role.data-scope'])
    ->name('teachers.index');
Route::put('/teachers/{teacher}', [TeacherAccountController::class, 'update'])
    ->middleware(['auth:sanctum', 'password.setup', 'role.data-scope'])
    ->name('teachers.update');
Route::delete('/teachers/{teacher}', [TeacherAccountController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'password.setup', 'role.data-scope'])
    ->name('teachers.destroy');

Route::prefix('students')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('students.')->group(function (): void {
    Route::get('/', [StudentController::class, 'index'])->name('index');
    Route::post('/', [StudentController::class, 'store'])->name('store');
    Route::get('/parent-registration-options', [StudentController::class, 'parentRegistrationOptions'])
        ->name('parent-registration-options');
    Route::post('/parents', [StudentController::class, 'storeParentAccount'])->name('parents.store');
    Route::get('/school-parents', [StudentController::class, 'schoolParents'])->name('school-parents.index');
    Route::put('/school-parents/{parent}', [StudentController::class, 'updateSchoolParent'])->name('school-parents.update');
    Route::delete('/school-parents/{parent}', [StudentController::class, 'destroySchoolParent'])->name('school-parents.destroy');
    Route::post('/school-parents/{parent}/students', [StudentController::class, 'linkStudentToParent'])->name('school-parents.students.store');
    Route::get('/{student}', [StudentController::class, 'show'])->name('show');
    Route::put('/{student}', [StudentController::class, 'update'])->name('update');
    Route::delete('/{student}', [StudentController::class, 'destroy'])->name('destroy');
    Route::get('/{student}/enrollments', [StudentController::class, 'enrollments'])->name('enrollments.index');
    Route::post('/{student}/enrollments', [StudentController::class, 'enroll'])->name('enrollments.store');
    Route::post('/{student}/promotions', [StudentMobilityController::class, 'promote'])->name('promotions.store');
    Route::post('/{student}/transfers', [StudentMobilityController::class, 'requestTransfer'])->name('transfers.store');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->prefix('student-mobility')->name('student-mobility.')->group(function (): void {
    Route::get('/', [StudentMobilityController::class, 'index'])->name('index');
    Route::get('/destinations', [StudentMobilityController::class, 'transferDestinations'])->name('destinations.index');
    Route::get('/destinations/{school}/academic-options', [AcademicStructureController::class, 'transferOptions'])->name('destinations.academic-options');
    Route::post('/{mobility}/review', [StudentMobilityController::class, 'reviewTransfer'])->name('review');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('student-records.')->group(function (): void {
    Route::get('/schools/{school}/id-cards/bulk', [StudentRecordsController::class, 'bulkIdCards'])->name('id-cards.bulk');
    Route::post('/schools/{school}/id-cards/bulk', [StudentRecordsController::class, 'issueBulkIdCards'])->name('id-cards.bulk.issue');
    Route::get('/students/{student}/documents', [StudentRecordsController::class, 'documents'])->name('documents.index');
    Route::post('/students/{student}/documents', [StudentRecordsController::class, 'uploadDocument'])->name('documents.store');
    Route::get('/student-documents/{studentDocument}/download', [StudentRecordsController::class, 'downloadDocument'])->name('documents.download');
    Route::post('/student-documents/{studentDocument}/review', [StudentRecordsController::class, 'reviewDocument'])->name('documents.review');
    Route::get('/students/{student}/id-card', [StudentRecordsController::class, 'currentIdCard'])->name('id-cards.show');
    Route::post('/students/{student}/id-card', [StudentRecordsController::class, 'issueIdCard'])->name('id-cards.store');
    Route::get('/students/{student}/photo', [StudentRecordsController::class, 'showPhoto'])->name('photo.show');
    Route::post('/students/{student}/photo', [StudentRecordsController::class, 'uploadPhoto'])->name('photo.store');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->prefix('timetables')->name('timetables.')->group(function (): void {
    Route::get('/options', [TimetableController::class, 'options'])->name('options');
    Route::get('/', [TimetableController::class, 'index'])->name('index');
    Route::post('/', [TimetableController::class, 'store'])->name('store');
    Route::put('/{timetable}', [TimetableController::class, 'update'])->name('update');
    Route::post('/{timetable}/submit', [TimetableController::class, 'submit'])->name('submit');
    Route::post('/{timetable}/review', [TimetableController::class, 'review'])->name('review');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->prefix('exam-schedules')->name('exam-schedules.')->group(function (): void {
    Route::get('/', [ExamScheduleController::class, 'index'])->name('index');
    Route::post('/', [ExamScheduleController::class, 'store'])->name('store');
    Route::get('/{examSchedule}', [ExamScheduleController::class, 'show'])->name('show');
    Route::put('/{examSchedule}', [ExamScheduleController::class, 'update'])->name('update');
    Route::delete('/{examSchedule}', [ExamScheduleController::class, 'destroy'])->name('destroy');
    Route::post('/{examSchedule}/submit', [ExamScheduleController::class, 'submit'])->name('submit');
    Route::post('/{examSchedule}/review', [ExamScheduleController::class, 'review'])->name('review');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->get('/rankings', [StudentRankingController::class, 'index'])
    ->name('rankings.index');

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->prefix('assignments')->name('assignments.')->group(function (): void {
    Route::get('/', [AssignmentController::class, 'index'])->name('index');
    Route::post('/', [AssignmentController::class, 'store'])->name('store');
    Route::put('/{assignment}', [AssignmentController::class, 'update'])->name('update');
    Route::delete('/{assignment}', [AssignmentController::class, 'destroy'])->name('destroy');
    Route::post('/{assignment}/publish', [AssignmentController::class, 'publish'])->name('publish');
    Route::get('/{assignment}/attachment', [AssignmentController::class, 'downloadAssignmentAttachment'])->name('attachment.download');
    Route::get('/{assignment}/submissions', [AssignmentController::class, 'submissions'])->name('submissions.index');
    Route::post('/{assignment}/submissions', [AssignmentController::class, 'submit'])->name('submissions.store');
    Route::get('/{assignment}/submissions/{submission}/attachment', [AssignmentController::class, 'downloadAttachment'])->name('submissions.attachment.download');
    Route::post('/{assignment}/submissions/{submission}/grade', [AssignmentController::class, 'grade'])->name('submissions.grade');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->prefix('communication')->name('communication.')->group(function (): void {
    Route::get('/announcements', [CommunicationController::class, 'announcements'])->name('announcements.index');
    Route::post('/announcements', [CommunicationController::class, 'publishAnnouncement'])->name('announcements.store');
    Route::get('/recipients', [CommunicationController::class, 'recipients'])->name('recipients');
    Route::get('/messages', [CommunicationController::class, 'messages'])->name('messages.index');
    Route::post('/messages', [CommunicationController::class, 'sendMessage'])->name('messages.store');
    Route::post('/messages/{message}/read', [CommunicationController::class, 'markMessageRead'])->name('messages.read');
    Route::get('/unread-counts', [CommunicationController::class, 'unreadCounts'])->name('unread-counts');
});

Route::middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('academics.')->group(function (): void {
    Route::get('/schools/{school}/academic-options', [AcademicStructureController::class, 'options'])->name('options');
    Route::post('/schools/{school}/classes', [AcademicStructureController::class, 'createClass'])->name('classes.store');
    Route::post('/classes/{schoolClass}/sections', [AcademicStructureController::class, 'createSection'])->name('sections.store');
    Route::post('/sections/{section}/subjects', [AcademicStructureController::class, 'assignSubject'])->name('class-subjects.store');
});

Route::prefix('attendance/sessions')
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('attendance.sessions.')
    ->group(function (): void {
        Route::get('/', [AttendanceSessionController::class, 'index'])->name('index');
        Route::post('/', [AttendanceSessionController::class, 'store'])->name('store');
        Route::get('/{attendanceSession}', [AttendanceSessionController::class, 'show'])->name('show');
        Route::put('/{attendanceSession}', [AttendanceSessionController::class, 'update'])->name('update');
        Route::post('/{attendanceSession}/submit', [AttendanceSessionController::class, 'submit'])
            ->name('submit');
        Route::post('/{attendanceSession}/review', [AttendanceSessionController::class, 'review'])
            ->name('review');
    });

Route::get('/attendance/students/{student}/records', [StudentAttendanceController::class, 'index'])
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('attendance.students.records.index');

Route::prefix('attendance/reports')
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('attendance.reports.')
    ->group(function (): void {
        Route::get('/school-summary', [SchoolAttendanceReportController::class, 'summary'])->name('school-summary');
        Route::get('/school-summary/export', [SchoolAttendanceReportController::class, 'export'])->name('school-summary.export');
    });

Route::prefix('attendance/teachers')
    ->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])
    ->name('attendance.teachers.')
    ->group(function (): void {
        Route::get('/', [TeacherAttendanceController::class, 'index'])->name('index');
        Route::post('/', [TeacherAttendanceController::class, 'store'])->name('store');
    });

Route::prefix('assessments')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('assessments.')->group(function (): void {
    Route::get('/options', [AssessmentOptionsController::class, 'index'])->name('options');
    Route::get('/', [AssessmentController::class, 'index'])->name('index');
    Route::post('/', [AssessmentController::class, 'store'])->name('store');
    Route::get('/review', [AssessmentReviewController::class, 'index'])->name('review.index');
    Route::get('/reports/class-results', [AssessmentReportsController::class, 'classResults'])->name('reports.class-results');
    Route::get('/reports/regional-options', [AssessmentReportsController::class, 'regionalOptions'])->name('reports.regional-options');
    Route::get('/reports/regional-summary', [AssessmentReportsController::class, 'regionalSummary'])->name('reports.regional-summary');
    Route::get('/{assessment}', [AssessmentController::class, 'show'])->name('show');
    Route::put('/{assessment}', [AssessmentController::class, 'update'])->name('update');
    Route::delete('/{assessment}', [AssessmentController::class, 'destroy'])->name('destroy');
    Route::post('/{assessment}/activate', [AssessmentController::class, 'activate'])->name('activate');
    Route::post('/{assessment}/close', [AssessmentController::class, 'close'])->name('close');
    Route::get('/{assessment}/roster', [AssessmentMarksController::class, 'roster'])->name('roster');
    Route::put('/{assessment}/marks', [AssessmentMarksController::class, 'save'])->name('marks.save');
    Route::post('/{assessment}/submit', [AssessmentMarksController::class, 'submit'])->name('submit');
    Route::post('/{assessment}/review', [AssessmentReviewController::class, 'decide'])->name('review.decide');
    Route::post('/{assessment}/publish', [AssessmentReviewController::class, 'publish'])->name('publish');
    Route::post('/{assessment}/corrections', [AssessmentReviewController::class, 'requestCorrection'])->name('corrections.store');
});

Route::prefix('results')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('results.')->group(function (): void {
    Route::get('/children', [StudentResultsController::class, 'children'])->name('children');
    Route::get('/me', [StudentResultsController::class, 'mine'])->name('mine');
    Route::get('/students/{student}/transcript', [StudentResultsController::class, 'transcript'])->name('transcript');
    Route::get('/students/{student}', [StudentResultsController::class, 'show'])->name('student');
});

Route::prefix('assessment-corrections')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('assessment-corrections.')->group(function (): void {
    Route::post('/{correction}/review', [AssessmentReviewController::class, 'reviewCorrection'])->name('review');
});

Route::prefix('final-subject-results')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('final-subject-results.')->group(function (): void {
    Route::get('/preview', [FinalSubjectResultController::class, 'preview'])->name('preview');
    Route::post('/submit', [FinalSubjectResultController::class, 'submit'])->name('submit');
    Route::get('/review', [FinalSubjectResultController::class, 'reviewIndex'])->name('review.index');
    Route::get('/{finalSubjectResult}', [FinalSubjectResultController::class, 'show'])->name('show');
    Route::post('/{finalSubjectResult}/review', [FinalSubjectResultController::class, 'decide'])->name('review.decide');
    Route::post('/{finalSubjectResult}/publish', [FinalSubjectResultController::class, 'publish'])->name('publish');
});

Route::prefix('grading-scales')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('grading-scales.')->group(function (): void {
    Route::get('/', [GradingScalesController::class, 'index'])->name('index');
    Route::post('/', [GradingScalesController::class, 'store'])->name('store');
    Route::post('/{gradingScale}/activate', [GradingScalesController::class, 'activate'])->name('activate');
});

Route::prefix('notifications')->middleware(['auth:sanctum', 'password.setup', 'system-admin.scope'])->name('notifications.')->group(function (): void {
    Route::get('/', [AssessmentNotificationsController::class, 'index'])->name('index');
    Route::post('/read-all', [AssessmentNotificationsController::class, 'markAllRead'])->name('read-all');
    Route::post('/{notification}/read', [AssessmentNotificationsController::class, 'read'])->name('read');
});
