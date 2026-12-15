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

    public const STATUSES = ['active', 'inactive'];

    protected $fillable = [
        'company', 'employee_number', 'full_name', 'bio_id', 'department',
        'position', 'hire_date', 'email', 'phone', 'status',
    ];

    /** @return array{hire_date:string} */
    protected function casts(): array
    {
        return ['hire_date' => 'date'];
    }

    public function employeeId(): string
    {
        return $this->company.' - '.$this->employee_number;
    }
}
