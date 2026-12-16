<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrAttendanceCase extends Model
{
    protected $fillable = ['hr_employee_id', 'hr_attendance_policy_id', 'incident_on', 'status', 'supporting_records', 'policy_snapshot', 'nte_draft', 'nte_final', 'notice_approved_at', 'notice_approved_by', 'notice_delivered_at', 'delivery_method', 'delivery_reference', 'employee_response', 'employee_responded_at', 'response_due_on', 'decision_document', 'decision', 'consequence', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['supporting_records' => 'array', 'policy_snapshot' => 'array', 'incident_on' => 'date', 'notice_approved_at' => 'datetime', 'notice_delivered_at' => 'datetime', 'employee_responded_at' => 'datetime', 'response_due_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'hr_employee_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(HrAttendancePolicy::class, 'hr_attendance_policy_id');
    }
}
