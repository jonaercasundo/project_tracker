<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrApprovedLeave extends Model
{
    protected $fillable = ['hr_employee_id', 'starts_on', 'ends_on', 'reason', 'approved_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }
}
