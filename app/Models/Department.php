<?php

// Yeh file: department ka record (naam aur code). Employee se judi hai —
// har employee ek department ka hota hai, aur Department Head sirf apne
// department ke employees ko dekhta hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Department — university ka ek department (masalan Computing Labs). */
class Department extends Model
{
    protected $fillable = [
        'name',
        'code',
    ];
    /** Is department ke tamam employees. */
    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
