<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrAttendancePolicy extends Model
{
    public const TYPES = ['tardiness' => 'Tardiness', 'absence' => 'Absence', 'possible_awol' => 'Possible AWOL review', 'undertime' => 'Undertime', 'missed_punch' => 'Missed punch'];

    protected $fillable = ['rule_type', 'enabled', 'threshold_minutes', 'threshold_occurrences', 'review_period_days', 'escalation_level', 'response_deadline_days'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
