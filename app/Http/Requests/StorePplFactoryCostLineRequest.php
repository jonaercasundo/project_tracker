<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePplFactoryCostLineRequest extends FormRequest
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
            'catalog_item_id' => ['required', 'integer', 'exists:items,id'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'purchase_origin' => ['nullable', Rule::in(['local', 'international'])],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999999.999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'exchange_rate_php' => ['nullable', 'numeric', 'gt:0', 'decimal:0,6', 'max:999999999.999999'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'withholding_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'shipping_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'brokerage_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'other_cost_label' => ['nullable', 'string', 'max:100'],
            'other_cost_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'cost_type' => ['required', Rule::in(['quote', 'actual'])],
            'source_reference' => [Rule::requiredIf($this->input('cost_type') === 'actual'), 'nullable', 'string', 'max:255'],
            'source_allocation_key' => [Rule::requiredIf($this->input('cost_type') === 'actual'), 'nullable', 'string', 'max:160'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('purchase_origin') && $this->filled('currency')) {
            $this->merge(['purchase_origin' => $this->input('currency') === 'USD' ? 'international' : 'local']);
        }
        if ($this->filled('purchase_origin')) {
            $this->merge(['currency' => $this->input('purchase_origin') === 'international' ? 'USD' : 'PHP']);
        }

        if ($this->input('currency') === 'PHP') {
            $this->merge(['exchange_rate_php' => '1']);
        }
    }
}
