<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $guarded = [];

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
}