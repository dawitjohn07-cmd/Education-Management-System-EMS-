<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\EducationOfficer;
use App\Models\Message;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Notifications\EmsMessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class CommunicationController extends Controller
{
    private const ROLES = ['teacher', 'student', 'parent', 'record_officer', 'director'];

    public function announcements(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->roles()->whereIn('name', self::ROLES)->exists(), 403);
        $schoolIds = $this->accessibleSchoolIds($user);
        $roleNames = $user->roles()->whereIn('name', self::ROLES)->pluck('name');
        $announcements = Announcement::query()
            ->whereIn('school_id', $schoolIds)
            ->where(function (Builder $query) use ($roleNames, $user): void {
                $query->where('created_by', $user->id);
                foreach ($roleNames as $roleName) {
                    $query->orWhereJsonContains('audience_roles', $roleName);
                }
            })
            ->with(['school:id,name', 'author:id,name'])
            ->orderByDesc('published_at')->paginate(25);

        return response()->json($announcements);
    }

    public function publishAnnouncement(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
            'audience_roles' => ['required', 'array', 'min:1', 'max:6'],
            'audience_roles.*' => ['required', 'distinct', Rule::in(self::ROLES)],
        ]);
        abort_unless(
            ($user->hasRole('director') || $user->hasRole('record_officer'))
            && $user->hasPermissionTo('announcements.manage'),
            403,
        );
        abort_unless($user->schools()->where('schools.id', $validated['school_id'])->wherePivot('status', 'active')->exists(), 404);

        $announcement = Announcement::query()->create([
            ...$validated,
            'created_by' => $user->id,
            'published_at' => now(),
        ]);
        $this->notifySchoolAudience($announcement);

        return response()->json(['data' => $announcement->load(['school:id,name', 'author:id,name'])], 201);
    }

    public function messages(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $accessibleSchoolIds = $this->accessibleSchoolIds($user);

        $messages = Message::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where(fn (Builder $query) => $query->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->with(['school:id,name', 'student:id,registration_number,first_name,last_name,school_id', 'sender:id,name', 'recipient:id,name'])
            ->orderByDesc('created_at')->paginate(50);

        $unreadCount = Message::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            ...$messages->toArray(),
            'unread_count' => $unreadCount,
        ]);
    }

    public function unreadCounts(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $accessibleSchoolIds = $this->accessibleSchoolIds($user);

        $unreadMessages = Message::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->count();
        $unreadNotifications = $user->unreadNotifications()->count();

        return response()->json([
            'data' => [
                'unread_messages' => $unreadMessages,
                'unread_notifications' => $unreadNotifications,
            ],
        ]);
    }

    public function recipients(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(
            $user->hasRole('teacher')
            || $user->hasRole('director')
            || $user->hasRole('student')
            || $user->hasRole('parent')
            || $user->hasRole('education_officer'),
            403,
        );

        $studentId = $request->filled('student_id') ? $request->integer('student_id') : null;
        if ($studentId === null) {
            if ($user->hasRole('education_officer')) {
                $accessibleSchoolIds = $this->accessibleSchoolIds($user);
                $schoolFilter = $request->filled('school_id') ? $request->integer('school_id') : null;
                if ($schoolFilter !== null) {
                    abort_unless(in_array($schoolFilter, $accessibleSchoolIds, true), 404);
                    $accessibleSchoolIds = [$schoolFilter];
                }

                return response()->json([
                    'data' => $this->directorRecipientsForOfficer($user, $accessibleSchoolIds),
                ]);
            }

            if ($user->hasRole('director')) {
                $directorSchoolIds = $user->schools()
                    ->wherePivot('status', 'active')
                    ->pluck('schools.id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
                $schoolFilter = $request->filled('school_id') ? $request->integer('school_id') : null;
                if ($schoolFilter !== null) {
                    abort_unless(in_array($schoolFilter, $directorSchoolIds, true), 404);
                    $directorSchoolIds = [$schoolFilter];
                }

                return response()->json([
                    'data' => $this->officerRecipientsForDirector($user, $directorSchoolIds),
                ]);
            }
        }

        abort_unless(
            $user->hasRole('teacher') || $user->hasRole('director') || $user->hasRole('student') || $user->hasRole('parent'),
            403,
        );
        $validated = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id']]);
        [$student, $enrollment] = $this->activeStudentAndEnrollment((int) $validated['student_id']);

        $recipients = collect();
        if ($user->hasRole('director')) {
            abort_unless($this->userHasActiveSchoolRole($user, 'director', (int) $student->school_id), 404);
            $recipients = $this->studentAndParentRecipients($student);
        } elseif ($user->hasRole('teacher')) {
            abort_unless($this->activeTeacherForEnrollment($user, $student, $enrollment) !== null, 404);
            $recipients = $this->studentAndParentRecipients($student);
        } else {
            abort_unless($this->isStudentOrLinkedParent($user, $student), 404);

            $teacherRecipients = TeacherAssignment::query()
                ->whereHas('classSubject', fn (Builder $query) => $query->where('section_id', $enrollment->section_id))
                ->whereHas('teacher', fn (Builder $query) => $query->where('school_id', $student->school_id)->where('status', 'active'))
                ->whereHas('teacher.user', fn (Builder $query) => $query->where('is_active', true))
                ->whereHas('teacher.user.schools', fn (Builder $query) => $query
                    ->where('schools.id', $student->school_id)
                    ->where('school_user.status', 'active'))
                ->with('teacher.user:id,name')
                ->get()
                ->map(fn (TeacherAssignment $assignment): ?array => $assignment->teacher?->user === null ? null : [
                    'id' => $assignment->teacher->user->id,
                    'name' => $assignment->teacher->user->name,
                    'role' => 'teacher',
                    'school_id' => (int) $student->school_id,
                    'school_name' => $student->school?->name,
                ])
                ->filter();

            $directorRecipients = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn (Builder $query) => $query->where('name', 'director'))
                ->whereHas('schools', fn (Builder $query) => $query
                    ->where('schools.id', $student->school_id)
                    ->where('school_user.status', 'active'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $director): array => [
                    'id' => $director->id,
                    'name' => $director->name,
                    'role' => 'director',
                    'school_id' => (int) $student->school_id,
                    'school_name' => $student->school?->name,
                ]);

            $recipients = $directorRecipients->concat($teacherRecipients)->unique('id')->values();
        }

        return response()->json([
            'data' => $recipients->unique('id')->values(),
            'student' => [
                'id' => $student->id,
                'school_id' => (int) $student->school_id,
                'school_name' => $student->school?->name,
            ],
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(
            $user->hasRole('teacher')
            || $user->hasRole('director')
            || $user->hasRole('student')
            || $user->hasRole('parent')
            || $user->hasRole('education_officer'),
            403,
        );

        $hasStudentId = $request->filled('student_id');
        if (! $hasStudentId) {
            abort_unless($user->hasRole('education_officer') || $user->hasRole('director'), 422, 'The student field is required.');
            $validated = $request->validate([
                'school_id' => ['required', 'integer'],
                'recipient_id' => ['required', 'integer', 'exists:users,id'],
                'body' => ['required', 'string', 'max:5000'],
            ]);
            $schoolId = (int) $validated['school_id'];
            $recipient = User::query()->findOrFail($validated['recipient_id']);
            $school = $this->assertOversightParticipantsMayCommunicate($user, $recipient, $schoolId);

            $message = Message::query()->create([
                'school_id' => $school->id,
                'student_id' => null,
                'section_id' => null,
                'sender_id' => $user->id,
                'recipient_id' => $recipient->id,
                'body' => $validated['body'],
            ]);
            $recipient->notify(new EmsMessageNotification(
                'new_message',
                'New school oversight message',
                "You received a message regarding {$school->name}.",
                (int) $message->id,
                $user->name,
                'message',
            ));

            return response()->json([
                'data' => $message->load([
                    'school:id,name',
                    'student:id,registration_number,first_name,last_name,school_id',
                    'sender:id,name',
                    'recipient:id,name',
                ]),
            ], 201);
        }

        abort_unless(
            $user->hasRole('teacher') || $user->hasRole('director') || $user->hasRole('student') || $user->hasRole('parent'),
            403,
        );
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        [$student, $enrollment] = $this->activeStudentAndEnrollment((int) $validated['student_id']);
        $recipient = User::query()->findOrFail($validated['recipient_id']);
        $this->assertParticipantsMayCommunicate($user, $recipient, $student, $enrollment);

        $message = Message::query()->create([
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'section_id' => $enrollment->section_id,
            'sender_id' => $user->id,
            'recipient_id' => $recipient->id,
            'body' => $validated['body'],
        ]);
        $recipient->notify(new EmsMessageNotification(
            'new_message',
            'New school message',
            'You received a message about '.$student->first_name.' '.$student->last_name.'.',
            (int) $message->id,
            $user->name,
            'message',
        ));

        return response()->json(['data' => $message->load(['school:id,name', 'student:id,registration_number,first_name,last_name,school_id', 'sender:id,name', 'recipient:id,name'])], 201);
    }

    public function markMessageRead(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $accessibleSchoolIds = $this->accessibleSchoolIds($user);
        abort_unless(
            (int) $message->recipient_id === (int) $user->id
            && in_array((int) $message->school_id, $accessibleSchoolIds, true),
            404,
        );
        if ($message->read_at === null) {
            $message->forceFill(['read_at' => now()])->save();
        }

        $unreadMessages = Message::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'message' => 'Message marked as read.',
            'unread_messages' => $unreadMessages,
        ]);
    }

    /** @return list<int> */
    private function accessibleSchoolIds(User $user): array
    {
        $schoolIds = [];
        if ($user->roles()->whereIn('name', ['teacher', 'record_officer', 'director'])->exists()) {
            $schoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id')->all();
        }
        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $schoolIds[] = (int) $user->studentProfile->school_id;
        }
        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $schoolIds = [...$schoolIds, ...$user->parentProfile->students()->pluck('students.school_id')->map(fn ($id): int => (int) $id)->all()];
        }
        $officer = $user->educationOfficerProfile;
        if ($user->hasRole('education_officer') && $user->hasPermissionTo('reports.view_region') && $officer !== null) {
            if ($officer->access_level === 'global') {
                $schoolIds = [...$schoolIds, ...School::query()->pluck('id')->map(fn ($id): int => (int) $id)->all()];
            } elseif ($officer->access_level === 'regional' && $officer->region_id !== null) {
                $schoolIds = [...$schoolIds, ...School::query()->where('region_id', $officer->region_id)->pluck('id')->map(fn ($id): int => (int) $id)->all()];
            } elseif ($officer->access_level === 'school' && $officer->school_id !== null) {
                $schoolIds[] = (int) $officer->school_id;
            }
        }

        return array_values(array_unique(array_map('intval', $schoolIds)));
    }

    private function assertOversightParticipantsMayCommunicate(User $sender, User $recipient, int $schoolId): School
    {
        abort_unless((bool) $recipient->is_active && (int) $sender->id !== (int) $recipient->id, 404);

        if ($sender->hasRole('education_officer')) {
            $accessibleSchoolIds = $this->accessibleSchoolIds($sender);
            abort_unless(in_array($schoolId, $accessibleSchoolIds, true), 404);
            $school = School::query()->findOrFail($schoolId);
            abort_unless($this->userHasActiveSchoolRole($recipient, 'director', (int) $school->id), 404);

            return $school;
        }

        abort_unless($this->userHasActiveSchoolRole($sender, 'director', $schoolId), 404);
        $school = School::query()->findOrFail($schoolId);
        $officer = $recipient->educationOfficerProfile;
        abort_unless(
            $recipient->hasRole('education_officer')
            && $recipient->hasPermissionTo('reports.view_region')
            && $officer instanceof EducationOfficer
            && $officer->canAccessSchool($school),
            404,
        );

        return $school;
    }

    /**
     * @param  list<int>  $schoolIds
     * @return Collection<int, array<string, mixed>>
     */
    private function directorRecipientsForOfficer(User $officerUser, array $schoolIds): Collection
    {
        if ($schoolIds === []) {
            return collect();
        }

        $schools = School::query()
            ->whereIn('id', $schoolIds)
            ->with([
                'region:id,name',
                'users' => fn ($query) => $query
                    ->where('users.is_active', true)
                    ->whereKeyNot($officerUser->id)
                    ->wherePivot('status', 'active')
                    ->whereHas('roles', fn (Builder $role) => $role->where('name', 'director'))
                    ->orderBy('users.name'),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'region_id']);

        $recipients = collect();
        foreach ($schools as $school) {
            foreach ($school->users as $director) {
                $recipients->push([
                    'id' => (int) $director->id,
                    'name' => $director->name,
                    'role' => 'director',
                    'school_id' => (int) $school->id,
                    'school_name' => $school->name,
                    'region_id' => (int) $school->region_id,
                    'region_name' => $school->region?->name,
                ]);
            }
        }

        return $recipients->values();
    }

    /**
     * @param  list<int>  $directorSchoolIds
     * @return Collection<int, array<string, mixed>>
     */
    private function officerRecipientsForDirector(User $directorUser, array $directorSchoolIds): Collection
    {
        if ($directorSchoolIds === []) {
            return collect();
        }

        $schools = School::query()
            ->whereIn('id', $directorSchoolIds)
            ->orderBy('name')
            ->get(['id', 'name', 'region_id']);

        $officers = User::query()
            ->where('is_active', true)
            ->whereKeyNot($directorUser->id)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', 'education_officer'))
            ->whereHas('educationOfficerProfile')
            ->with('educationOfficerProfile')
            ->orderBy('name')
            ->get(['id', 'name']);

        $recipients = collect();
        foreach ($schools as $school) {
            foreach ($officers as $officerUser) {
                $profile = $officerUser->educationOfficerProfile;
                if ($profile instanceof EducationOfficer
                    && $officerUser->hasPermissionTo('reports.view_region')
                    && $profile->canAccessSchool($school)) {
                    $recipients->push([
                        'id' => (int) $officerUser->id,
                        'name' => $officerUser->name,
                        'role' => 'education_officer',
                        'school_id' => (int) $school->id,
                        'school_name' => $school->name,
                    ]);
                }
            }
        }

        return $recipients->values();
    }

    private function assertParticipantsMayCommunicate(User $sender, User $recipient, Student $student, StudentEnrollment $enrollment): void
    {
        abort_unless((bool) $recipient->is_active && (int) $sender->id !== (int) $recipient->id, 404);

        if ($sender->hasRole('director')) {
            abort_unless($this->userHasActiveSchoolRole($sender, 'director', (int) $student->school_id), 404);
            abort_unless($this->isStudentOrLinkedParentRecipient($recipient, $student), 404);

            return;
        }

        if ($sender->hasRole('teacher')) {
            abort_unless($this->activeTeacherForEnrollment($sender, $student, $enrollment) !== null, 404);
            abort_unless($this->isStudentOrLinkedParentRecipient($recipient, $student), 404);

            return;
        }

        abort_unless($this->isStudentOrLinkedParent($sender, $student), 404);

        if ($recipient->hasRole('director')) {
            abort_unless($this->userHasActiveSchoolRole($recipient, 'director', (int) $student->school_id), 404);

            return;
        }

        abort_unless($recipient->hasRole('teacher'), 403);
        abort_unless($this->activeTeacherForEnrollment($recipient, $student, $enrollment) !== null, 404);
    }

    /** @return array{0: Student, 1: StudentEnrollment} */
    private function activeStudentAndEnrollment(int $studentId): array
    {
        $student = Student::query()
            ->with(['school:id,name', 'user:id,name,is_active', 'parents.user:id,name,is_active'])
            ->findOrFail($studentId);
        abort_unless($student->status === 'active', 404);

        $enrollment = StudentEnrollment::query()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->whereHas('academicYear', fn (Builder $query) => $query->where('school_id', $student->school_id))
            ->orderByDesc('academic_year_id')
            ->firstOrFail();

        return [$student, $enrollment];
    }

    private function userHasActiveSchoolRole(User $user, string $role, int $schoolId): bool
    {
        return (bool) $user->is_active
            && $user->hasRole($role)
            && $user->schools()
                ->where('schools.id', $schoolId)
                ->wherePivot('status', 'active')
                ->exists();
    }

    private function activeTeacherForEnrollment(User $user, Student $student, StudentEnrollment $enrollment): ?Teacher
    {
        if (! $this->userHasActiveSchoolRole($user, 'teacher', (int) $student->school_id)) {
            return null;
        }

        $teacher = $user->teacherProfile;
        if ($teacher === null || $teacher->status !== 'active' || (int) $teacher->school_id !== (int) $student->school_id) {
            return null;
        }

        return $this->teacherAssignedToEnrollment($teacher, $enrollment) ? $teacher : null;
    }

    private function isStudentOrLinkedParent(User $user, Student $student): bool
    {
        if ($user->hasRole('student') && (int) $student->user_id === (int) $user->id) {
            return true;
        }

        return $user->hasRole('parent')
            && (bool) $user->parentProfile?->students()->whereKey($student->id)->exists();
    }

    private function isStudentOrLinkedParentRecipient(User $recipient, Student $student): bool
    {
        if ((int) $student->user_id === (int) $recipient->id) {
            return true;
        }

        return $recipient->hasRole('parent')
            && (bool) $recipient->parentProfile?->students()->whereKey($student->id)->exists();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function studentAndParentRecipients(Student $student)
    {
        $recipients = collect();
        if ($student->user !== null && $student->user->is_active) {
            $recipients->push([
                'id' => $student->user->id,
                'name' => $student->user->name,
                'role' => 'student',
                'school_id' => (int) $student->school_id,
                'school_name' => $student->school?->name,
            ]);
        }
        foreach ($student->parents as $parent) {
            if ($parent->user !== null && $parent->user->is_active) {
                $recipients->push([
                    'id' => $parent->user->id,
                    'name' => $parent->user->name,
                    'role' => 'parent',
                    'school_id' => (int) $student->school_id,
                    'school_name' => $student->school?->name,
                ]);
            }
        }

        return $recipients;
    }

    private function teacherAssignedToEnrollment(Teacher $teacher, StudentEnrollment $enrollment): bool
    {
        return TeacherAssignment::query()->where('teacher_id', $teacher->id)
            ->whereHas('classSubject', fn (Builder $query) => $query
                ->where('section_id', $enrollment->section_id)
                ->whereHas('subject', fn (Builder $subject) => $subject->where('school_id', $teacher->school_id)))
            ->exists();
    }

    private function notifySchoolAudience(Announcement $announcement): void
    {
        $schoolId = (int) $announcement->school_id;
        $regionId = School::query()->whereKey($schoolId)->value('region_id');
        $recipientIds = collect();
        foreach ($announcement->audience_roles as $roleName) {
            $query = User::query()->whereHas('roles', fn (Builder $role) => $role->where('name', $roleName));
            match ($roleName) {
                'student' => $query->whereHas('studentProfile', fn (Builder $student) => $student->where('school_id', $schoolId)),
                'parent' => $query->whereHas('parentProfile.students', fn (Builder $student) => $student->where('students.school_id', $schoolId)),
                default => $query->whereHas('schools', fn (Builder $schools) => $schools->where('schools.id', $schoolId)->where('school_user.status', 'active')),
            };
            $recipientIds = $recipientIds->merge($query->pluck('users.id'));
        }

        $announcement->loadMissing('author:id,name');
        $recipients = User::query()->whereIn('id', $recipientIds->unique())->get();
        Notification::send($recipients, new EmsMessageNotification(
            'announcement_published',
            $announcement->title,
            $announcement->body,
            (int) $announcement->id,
            $announcement->author?->name,
            'announcement',
        ));
    }
}
