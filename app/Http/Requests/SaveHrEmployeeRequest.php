<?php

namespace App\Http\Requests;

use App\Models\HrEmployee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveHrEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('HR') === true
            && $this->user()?->currentCompany()?->code === 'MMC';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $employee = $this->route('employee');

        return [
            'company' => ['required', 'string', Rule::in(HrEmployee::COMPANIES)],
            'employee_number' => ['bail', 'required', 'string', 'regex:/^[0-9]{1,24}$/D',
                Rule::unique(HrEmployee::class)->where('company', is_string($this->input('company')) ? $this->input('company') : '')->ignore($employee)],
            'bio_id' => ['bail', 'nullable', 'string', 'regex:/^[0-9]{1,24}$/D', Rule::unique(HrEmployee::class)->ignore($employee)],
            'full_name' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:100'],
            'position' => ['exclude_with:positions', 'nullable', 'string', 'max:100'],
            'positions' => ['sometimes', 'array', 'list', 'max:30'],
            'positions.*' => ['bail', 'required', 'string', 'max:100', 'distinct:ignore_case'],
            'hire_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'string', Rule::in(HrEmployee::STATUSES)],
            'scheduled_start_time' => ['nullable', 'required_with:scheduled_end_time', 'date_format:H:i'],
            'scheduled_end_time' => ['nullable', 'required_with:scheduled_start_time', 'date_format:H:i'],
            'scheduled_workdays' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'scheduled_workdays.*' => ['required', 'string', 'distinct', Rule::in(HrEmployee::WORKDAYS)],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('scheduled_workdays')) {
            $this->merge(['scheduled_workdays' => []]);
        }

        if ($this->boolean('positions_present') && ! $this->has('positions')) {
            $this->merge(['positions' => []]);
        }
    }

    /** @return array<string, mixed> */
    public function employeeData(): array
    {
        $data = $this->validated();
        if (isset($data['positions'])) {
            $data['position'] = $data['positions'][0] ?? null;
            $data['additional_positions'] = array_slice($data['positions'], 1) ?: null;
            unset($data['positions']);
        }

        return $data;
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('bio_id')) {
                return;
            }

            $bioId = $this->input('bio_id');
            $company = DB::table('mmc_attendance_prefixes')->where('prefix', substr($bioId, 0, 3))->value('company');
            if ($company && strlen($bioId) > 3 && ($company !== $this->input('company')
                || substr($bioId, 3) !== $this->input('employee_number'))) {
                $validator->errors()->add('bio_id', 'This bio_ID maps to '.$company.' - '.substr($bioId, 3).'. Check the company and employee number.');
            }
        }];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'employee_number.unique' => 'This employee number is already assigned in this company.',
            'employee_number.regex' => 'Enter the number only, including any leading zeros.',
            'bio_id.unique' => 'This bio_ID already belongs to another employee.',
            'bio_id.regex' => 'Enter the digits shown on the terminal.',
            'scheduled_workdays.required' => 'Select at least one scheduled workday.',
            'scheduled_workdays.min' => 'Select at least one scheduled workday.',
        ];
    }
}
