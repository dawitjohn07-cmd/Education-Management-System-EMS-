<?php

namespace App\Services;

use App\Models\AccountAuditEvent;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserDeletionService
{
    public function delete(User $actor, User $subject): void
    {
        try {
            DB::transaction(function () use ($actor, $subject): void {
                if ($subject->hasRole('teacher')) {
                    $teacher = Teacher::query()
                        ->where('user_id', $subject->id)
                        ->lockForUpdate()
                        ->first();

                    if ($teacher !== null && (
                        $teacher->assignments()->exists()
                        || $teacher->attendanceRecords()->exists()
                        || $teacher->assessments()->exists()
                    )) {
                        throw ValidationException::withMessages([
                            'account' => ['This teacher has assignments, attendance, or assessment history and cannot be permanently deleted. Deactivate the account instead.'],
                        ]);
                    }
                }

                AccountAuditEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'actor_label' => $actor->email,
                    'subject_user_id' => $subject->id,
                    'subject_email' => $subject->email,
                    'action' => 'account.deleted',
                    'old_values' => ['roles' => $subject->roles()->orderBy('name')->pluck('name')->all()],
                ]);

                $subject->delete();
            });
        } catch (QueryException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'foreign key constraint')) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'account' => ['This account has linked history and cannot be permanently deleted. Deactivate it instead.'],
            ]);
        }
    }
}
