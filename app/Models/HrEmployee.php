<?php

namespace App\Models;

use Database\Factories\HrEmployeeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HrEmployee extends Model
{
    /** @use HasFactory<HrEmployeeFactory> */
    use HasFactory;

    public const COMPANIES = ['MI', 'MMC', 'MPC'];

    public const IT_POSITIONS = ['IT Staff', 'IT Manager', 'Web Developer', 'Technical Support'];

    public const STATUSES = ['active', 'inactive'];

    public const WORKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    protected $fillable = [
        'company', 'employee_number', 'full_name', 'bio_id', 'department',
        'position', 'additional_positions', 'hire_date', 'email', 'phone', 'status',
        'scheduled_start_time', 'scheduled_end_time', 'scheduled_workdays',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hire_date' => 'date', 'additional_positions' => 'array', 'scheduled_workdays' => 'array'];
    }

    /** @return list<string> */
    public function positions(): array
    {
        return array_merge($this->position === null ? [] : [$this->position], $this->additional_positions ?? []);
    }

    public function employeeId(): string
    {
        return $this->company.' - '.$this->employee_number;
    }
}
