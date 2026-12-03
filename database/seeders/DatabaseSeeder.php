<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguard();

        $dept = \App\Models\Department::firstOrCreate(['name' => 'Computing Labs']);
        $shift = \App\Models\Shift::firstOrCreate(
            ['name' => 'Faculty Shift'],
            ['start_time' => '09:00', 'late_time' => '10:00', 'min_exit_time' => '14:00', 'end_time' => '17:00']
        );
        \App\Models\Employee::firstOrCreate(
            ['employee_id' => '7044'],
            ['name' => 'Haroon Haider', 'designation' => 'Assistant, Computing Labs', 'department_id' => $dept->id, 'shift_id' => $shift->id]
        );

        // Login user: public registration is DISABLED (routes/auth.php), so
        // a fresh database has no way to log in unless the seeder creates
        // the admin account. The password is NEVER hard-coded here: set
        // ADMIN_PASSWORD in .env before running `php artisan db:seed`
        // (see .env.example). If the user already exists, firstOrCreate
        // leaves it untouched, so re-seeding never resets the password.
        $adminPassword = env('ADMIN_PASSWORD');

        if (! $adminPassword) {
            $this->command?->warn('ADMIN_PASSWORD is not set in .env: no login user was created. Set ADMIN_PASSWORD and re-run `php artisan db:seed`.');

            return;
        }

        User::firstOrCreate(
            ['email' => 'haroon@uni.local'],
            [
                'name' => 'Haroon Haider',
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
            ]
        );
    }
}
