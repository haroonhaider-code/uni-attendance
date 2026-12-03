<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;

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
    }
}