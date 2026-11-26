<?php

namespace Database\Seeders;

use App\Models\AccountAuditEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class SystemAdminBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(EmsAccessControlSeeder::class);

        $role = Role::query()->where('name', 'system_admin')->firstOrFail();
        if ($role->users()->exists()) {
            $this->command?->info('A System Admin already exists; no bootstrap account was changed.');

            return;
        }

        if ($this->command === null) {
            throw new RuntimeException('Run php artisan db:seed --class=SystemAdminBootstrapSeeder from an interactive terminal to create the initial System Admin account.');
        }

        $name = trim((string) $this->command->ask('System Admin name'));
        $email = mb_strtolower(trim((string) $this->command->ask('System Admin email')));
        $password = (string) $this->command->secret('Temporary password (minimum 12 characters)');
        $passwordConfirmation = (string) $this->command->secret('Confirm temporary password');

        Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ])->validate();

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->roles()->attach($role);

        AccountAuditEvent::query()->create([
            'actor_user_id' => null,
            'actor_label' => 'system bootstrap',
            'subject_user_id' => $user->id,
            'subject_email' => $user->email,
            'action' => 'account.created',
            'old_values' => null,
            'new_values' => ['role' => 'system_admin', 'scope' => null],
        ]);

        $this->command->info('Initial System Admin created. Sign in with the temporary password and set a new password immediately.');
    }
}
