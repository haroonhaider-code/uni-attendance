<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePunch extends Model
{
    protected $fillable = [
        'employee_id',
        'punch_time',
        'punch_type',
        'source',
        'device_serial',
        'note',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }
}
