<?php

namespace App\Services;

use App\Models\AccountAuditEvent;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UserDeletionService
{
    /** @var array<string, list<array{child_table: string, pairs: list<array{child_column: string, parent_column: string}>}>>|null */
    private ?array $foreignKeysByParent = null;

    /** @var array<string, list<string>>|null */
    private ?array $primaryKeysByTable = null;

    /** @var array<string, true> */
    private array $visitedRecords = [];

    public function delete(User $actor, User $subject): void
    {
        $this->purge($actor, $subject, null);
    }

    public function deleteStudent(User $actor, Student $student): void
    {
        $studentId = (int) $student->id;

        DB::transaction(function () use ($actor, $studentId): void {
            $lockedStudent = Student::withTrashed()->lockForUpdate()->findOrFail($studentId);
            $studentUser = User::query()->lockForUpdate()->find($lockedStudent->user_id);
            $roles = $studentUser?->roles()->orderBy('name')->pluck('name')->all() ?? [];

            if ($studentUser instanceof User && ($roles !== ['student'])) {
                throw ValidationException::withMessages([
                    'account' => ['This student is linked to an account with additional roles and cannot be purged through student management.'],
                ]);
            }

            foreach ($lockedStudent->parents()->with('user')->get() as $parent) {
                if ($parent->students()->where('students.id', '!=', $lockedStudent->id)->exists()) {
                    continue;
                }

                $parentUser = $parent->user;
                if (! $parentUser instanceof User) {
                    continue;
                }

                $membership = DB::table('school_user')
                    ->where('school_id', $lockedStudent->school_id)
                    ->where('user_id', $parentUser->id);
                if ($membership->exists()) {
                    $membership->update([
                        'position' => 'Parent',
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('school_user')->insert([
                        'school_id' => $lockedStudent->school_id,
                        'user_id' => $parentUser->id,
                        'position' => 'Parent',
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $this->visitedRecords = [];
            if ($studentUser instanceof User) {
                $this->purgeUserArtifacts($studentUser);
                $this->purgeRecord('users', $studentUser->getAttributes());
            } else {
                $this->purgeRecord('students', $lockedStudent->getAttributes());
            }

            $this->recordPurgeEvent($actor, 'student.purged', ['student_profile' => true, 'account' => $studentUser instanceof User]);
        });
    }

    private function purge(User $actor, User $subject, ?string $event = null): void
    {
        if ($actor->is($subject)) {
            throw ValidationException::withMessages([
                'account' => ['You cannot delete your own account.'],
            ]);
        }

        $subjectId = (int) $subject->id;
        DB::transaction(function () use ($actor, $subjectId, $event): void {
            $lockedSubject = User::query()->lockForUpdate()->findOrFail($subjectId);
            $roles = $lockedSubject->roles()->orderBy('name')->pluck('name')->all();

            $this->visitedRecords = [];
            $this->purgeUserArtifacts($lockedSubject);
            $this->purgeRecord('users', $lockedSubject->getAttributes());
            $this->recordPurgeEvent($actor, $event ?? 'account.purged', ['roles' => $roles]);
        });
    }

    private function purgeUserArtifacts(User $user): void
    {
        if (Schema::hasTable('password_reset_tokens')) {
            DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])
                ->delete();
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $morphTypes = array_unique([$user->getMorphClass(), User::class]);
        foreach (['personal_access_tokens' => 'tokenable', 'notifications' => 'notifiable'] as $table => $morphPrefix) {
            if (Schema::hasTable($table)) {
                DB::table($table)
                    ->whereIn($morphPrefix.'_type', $morphTypes)
                    ->where($morphPrefix.'_id', $user->id)
                    ->delete();
            }
        }
    }

    /** @param array<string, mixed> $record */
    private function purgeRecord(string $table, array $record): void
    {
        $primaryKeys = $this->primaryKeysByTable()[$table] ?? [];
        if ($primaryKeys === []) {
            throw new RuntimeException("Cannot purge records from {$table} because it has no primary key.");
        }

        $keyValues = [];
        foreach ($primaryKeys as $column) {
            if (! array_key_exists($column, $record)) {
                throw new RuntimeException("Cannot purge a {$table} record without its {$column} key.");
            }
            $keyValues[$column] = $record[$column];
        }

        $recordToken = $table.':'.hash('sha256', json_encode($keyValues, JSON_THROW_ON_ERROR));
        if (isset($this->visitedRecords[$recordToken])) {
            return;
        }
        $this->visitedRecords[$recordToken] = true;

        foreach ($this->foreignKeysByParent()[$table] ?? [] as $foreignKey) {
            $query = DB::table($foreignKey['child_table']);
            $usableForeignKey = true;
            foreach ($foreignKey['pairs'] as $pair) {
                $parentValue = $record[$pair['parent_column']] ?? null;
                if ($parentValue === null) {
                    $usableForeignKey = false;
                    break;
                }
                $query->where($pair['child_column'], $parentValue);
            }

            if (! $usableForeignKey) {
                continue;
            }

            foreach ($query->get() as $childRecord) {
                $this->purgeRecord($foreignKey['child_table'], (array) $childRecord);
            }
        }

        if ($table === 'student_documents' && ! empty($record['storage_path'])) {
            $storagePath = (string) $record['storage_path'];
            DB::afterCommit(static function () use ($storagePath): void {
                Storage::disk('local')->delete($storagePath);
            });
        }

        if ($table === 'students' && ! empty($record['photo_storage_path'])) {
            $photoPath = (string) $record['photo_storage_path'];
            DB::afterCommit(static function () use ($photoPath): void {
                Storage::disk('local')->delete($photoPath);
            });
        }

        $delete = DB::table($table);
        foreach ($keyValues as $column => $value) {
            $delete->where($column, $value);
        }
        $delete->delete();
    }

    /** @return array<string, list<array{child_table: string, pairs: list<array{child_column: string, parent_column: string}>}>> */
    private function foreignKeysByParent(): array
    {
        if ($this->foreignKeysByParent !== null) {
            return $this->foreignKeysByParent;
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Full account purge requires the configured PostgreSQL database.');
        }

        $rows = DB::select(<<<'SQL'
            SELECT
                parent.relname AS parent_table,
                child.relname AS child_table,
                constraint_row.conname AS constraint_name,
                child_attribute.attname AS child_column,
                parent_attribute.attname AS parent_column,
                key_pair.ordinality AS key_position
            FROM pg_constraint AS constraint_row
            JOIN pg_class AS child ON child.oid = constraint_row.conrelid
            JOIN pg_namespace AS child_namespace ON child_namespace.oid = child.relnamespace
            JOIN pg_class AS parent ON parent.oid = constraint_row.confrelid
            JOIN pg_namespace AS parent_namespace ON parent_namespace.oid = parent.relnamespace
            CROSS JOIN LATERAL unnest(constraint_row.conkey, constraint_row.confkey)
                WITH ORDINALITY AS key_pair(child_attribute_number, parent_attribute_number, ordinality)
            JOIN pg_attribute AS child_attribute
                ON child_attribute.attrelid = child.oid AND child_attribute.attnum = key_pair.child_attribute_number
            JOIN pg_attribute AS parent_attribute
                ON parent_attribute.attrelid = parent.oid AND parent_attribute.attnum = key_pair.parent_attribute_number
            WHERE constraint_row.contype = 'f'
              AND child_namespace.nspname = current_schema()
              AND parent_namespace.nspname = current_schema()
            ORDER BY parent.relname, child.relname, constraint_row.conname, key_pair.ordinality
            SQL);

        $grouped = [];
        foreach ($rows as $row) {
            $key = $row->parent_table.'|'.$row->child_table.'|'.$row->constraint_name;
            $grouped[$key] ??= [
                'parent_table' => $row->parent_table,
                'child_table' => $row->child_table,
                'pairs' => [],
            ];
            $grouped[$key]['pairs'][] = [
                'child_column' => $row->child_column,
                'parent_column' => $row->parent_column,
            ];
        }

        $this->foreignKeysByParent = [];
        foreach ($grouped as $foreignKey) {
            $this->foreignKeysByParent[$foreignKey['parent_table']][] = [
                'child_table' => $foreignKey['child_table'],
                'pairs' => $foreignKey['pairs'],
            ];
        }

        return $this->foreignKeysByParent;
    }

    /** @return array<string, list<string>> */
    private function primaryKeysByTable(): array
    {
        if ($this->primaryKeysByTable !== null) {
            return $this->primaryKeysByTable;
        }

        $rows = DB::select(<<<'SQL'
            SELECT key_table.table_name, key_column.column_name, key_column.ordinal_position
            FROM information_schema.table_constraints AS key_table
            JOIN information_schema.key_column_usage AS key_column
              ON key_column.constraint_catalog = key_table.constraint_catalog
             AND key_column.constraint_schema = key_table.constraint_schema
             AND key_column.constraint_name = key_table.constraint_name
             AND key_column.table_schema = key_table.table_schema
             AND key_column.table_name = key_table.table_name
            WHERE key_table.constraint_type = 'PRIMARY KEY'
              AND key_table.table_schema = current_schema()
            ORDER BY key_table.table_name, key_column.ordinal_position
            SQL);

        $this->primaryKeysByTable = [];
        foreach ($rows as $row) {
            $this->primaryKeysByTable[$row->table_name][] = $row->column_name;
        }

        return $this->primaryKeysByTable;
    }

    /** @param array<string, mixed> $values */
    private function recordPurgeEvent(User $actor, string $action, array $values): void
    {
        AccountAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'actor_label' => $actor->email,
            'subject_user_id' => null,
            'subject_email' => '[permanently deleted]',
            'action' => $action,
            'new_values' => $values,
        ]);
    }
}
