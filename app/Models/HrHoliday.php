<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrHoliday extends Model
{
    public const TYPES = [
        'regular' => 'Regular holiday',
        'special_non_working' => 'Special non-working day',
        'special_working' => 'Special working day',
        'company' => 'Company holiday',
    ];

    protected $fillable = ['holiday_on', 'name', 'type', 'source_reference'];
}
