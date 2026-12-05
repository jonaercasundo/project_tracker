<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProjectFinancialPlanRevenueRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('finance') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'inputs.lot_revenues' => ['nullable', 'array', 'max:100'],
            'inputs.lot_revenues.*' => ['array:abc,bid_discount,bid_discount_percent,confirmed_contract_amount'],
            'inputs.lot_revenues.*.abc' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'inputs.lot_revenues.*.bid_discount' => ['nullable', 'numeric', 'between:0,1'],
            'inputs.lot_revenues.*.bid_discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'inputs.lot_revenues.*.confirmed_contract_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'inputs.abc' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'inputs.bid_discount' => ['nullable', 'numeric', 'between:0,1'],
            'inputs.bid_discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'inputs.contract_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'inputs.sales_vat_rate' => ['nullable', 'numeric', 'between:0,1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $inputs = $this->input('inputs', []);
            if (! is_array($inputs)) {
                return;
            }

            if (isset($inputs['bid_discount'], $inputs['bid_discount_percent'])) {
                $validator->errors()->add('inputs.bid_discount_percent', 'Enter the discount once as a percentage.');
            }

            foreach ($inputs['lot_revenues'] ?? [] as $lotNumber => $lotRevenue) {
                if (! is_array($lotRevenue)) {
                    continue;
                }

                if (isset($lotRevenue['bid_discount'], $lotRevenue['bid_discount_percent'])) {
                    $validator->errors()->add("inputs.lot_revenues.{$lotNumber}.bid_discount_percent", 'Enter the discount once as a percentage.');
                } elseif (! isset($lotRevenue['bid_discount']) && ! isset($lotRevenue['bid_discount_percent'])) {
                    $validator->errors()->add("inputs.lot_revenues.{$lotNumber}.bid_discount_percent", 'Enter the LCB discount percentage.');
                }
            }
        }];
    }
}
