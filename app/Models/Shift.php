<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected $fillable = [
        'name',
        'start_time',
        'late_time',
        'min_exit_time',
        'end_time',
        'grace_minutes',
        'is_night_shift',
    ];

    protected $casts = [
        'is_night_shift' => 'boolean',
        'grace_minutes' => 'integer',
    ];

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
