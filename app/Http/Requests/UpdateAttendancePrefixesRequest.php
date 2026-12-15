<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendancePrefixesRequest extends FormRequest
{
    public const COMPANIES = ['MI', 'MMC', 'MPC'];

    public function authorize(): bool
    {
        return $this->user()?->hasRole('HR') === true
            && $this->user()?->currentCompany()?->code === 'MMC';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'mappings' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'mappings.*' => ['required', 'array:prefix,company'],
            'mappings.*.prefix' => ['required', 'string', 'regex:/^[0-9]{3}$/D', 'distinct:strict'],
            'mappings.*.company' => ['required', 'string', Rule::in(self::COMPANIES)],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'mappings.*.prefix.regex' => 'Enter exactly three digits for each prefix.',
            'mappings.*.prefix.distinct' => 'Each prefix can only be assigned once.',
            'mappings.*.company.in' => 'Choose a company from the list.',
        ];
    }
}
