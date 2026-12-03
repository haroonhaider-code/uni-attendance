<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = [
        'employee_id',
        'name',
        'designation',
        'email',
        'department_id',
        'shift_id',
        'campus',
        'role',
        'is_active',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function punches()
    {
        return $this->hasMany(AttendancePunch::class, 'employee_id', 'employee_id');
    }

    /** Login account linked to this staff record (users.employee_id). */
    public function user()
    {
        return $this->hasOne(User::class);
    }
}
