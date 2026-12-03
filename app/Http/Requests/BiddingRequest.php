<?php

namespace App\Http\Requests;

use App\Models\ProjectInformation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

abstract class BiddingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $bidding = $this->route('bidding');

        return $bidding instanceof ProjectInformation
            ? Gate::allows('update', $bidding)
            : Gate::allows('create', ProjectInformation::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('hierarchy_present') && ! $this->has('lots')) {
            $this->merge(['lots' => []]);
        }

        $lots = $this->input('lots');
        if (! is_array($lots)) {
            return;
        }

        $this->guardHierarchySize($lots);
        $this->merge(['lots' => $this->restoreEmptyCollections($lots)]);
    }

    /** @param array<array-key, mixed> $lots */
    private function guardHierarchySize(array $lots): void
    {
        $itemCount = 0;
        foreach ($this->boundedRows($lots, 20, 'lots') as $index => $lot) {
            if (! is_array($lot)) {
                continue;
            }
            $itemCount += count($this->boundedRows($lot['legacy_items'] ?? [], 100, 'lots.'.$index.'.legacy_items'));
            foreach ($this->boundedRows($lot['addresses'] ?? [], 20, 'lots.'.$index.'.addresses') as $addressIndex => $address) {
                if (! is_array($address)) {
                    continue;
                }
                $stagePath = 'lots.'.$index.'.addresses.'.$addressIndex.'.keystages';
                foreach ($this->boundedRows($address['keystages'] ?? [], 20, $stagePath) as $stageIndex => $stage) {
                    if (is_array($stage)) {
                        $itemCount += count($this->boundedRows($stage['items'] ?? [], 100, $stagePath.'.'.$stageIndex.'.items'));
                    }
                }
            }
            if ($itemCount > 1000) {
                throw ValidationException::withMessages(['lots' => 'A bidding document may contain at most 1,000 items.']);
            }
        }
    }

    /** @return array<array-key, mixed> */
    private function boundedRows(mixed $rows, int $maximum, string $path): array
    {
        if (! is_array($rows)) {
            return [];
        }
        if (count($rows) > $maximum) {
            throw ValidationException::withMessages([$path => 'This section may contain at most '.$maximum.' rows.']);
        }

        return $rows;
    }

    /** @param array<array-key, mixed> $rows @return array<array-key, mixed> */
    private function restoreEmptyCollections(array $rows): array
    {
        foreach ($rows as &$row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (['addresses', 'keystages', 'items', 'legacy_items'] as $collection) {
                if (in_array($row[$collection.'_present'] ?? null, ['1', 1, true], true)) {
                    $row[$collection] ??= [];
                }
                if (isset($row[$collection]) && is_array($row[$collection])) {
                    $row[$collection] = $this->restoreEmptyCollections($row[$collection]);
                }
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $updating = $this->route('bidding') instanceof ProjectInformation;
        $required = $updating ? 'sometimes' : 'required';
        $unique = Rule::unique('project_information', 'project_id');
        if ($updating) {
            $unique->ignore($this->route('bidding')->getKey());
        }

        $effectiveStatus = $this->input('status', $updating ? $this->route('bidding')->status : 'Draft');
        $isNewAward = $effectiveStatus === 'Awarded' && (! $updating || $this->route('bidding')->status !== 'Awarded');
        $awardFieldsRequired = $isNewAward ? 'required' : 'sometimes';

        $rules = [
            'school_plan' => ['sometimes', 'string', 'max:2000000'],
            'school_token' => ['required_with:school_plan', 'uuid'],
            'hierarchy_present' => ['sometimes', 'boolean'],
            'hierarchy_complete' => ['required_if:hierarchy_present,1', 'boolean'],
            'project_code' => [$required, 'required', 'string', Rule::in(['SME', 'SFP', 'MT', 'Textbook', 'DCP', 'Others'])],
            'project_code_other' => ['exclude_unless:project_code,Others', 'required', 'string', 'max:255'],
            'project_name' => [$awardFieldsRequired, $required, 'required', 'string', 'max:1000'],
            'project_id' => [$awardFieldsRequired, $required, 'required', 'string', 'max:255', $unique],
            'reference_no' => [$awardFieldsRequired, 'nullable', 'string', 'max:50'],
            'procuring_entity' => [$awardFieldsRequired, 'nullable', 'string', 'max:255'],
            'approved_budget_contract_abc' => [$awardFieldsRequired, 'nullable', ...$this->decimalRules()],
            'contract_amount' => [$awardFieldsRequired, 'nullable', ...$this->decimalRules()],
            'start_date' => [$awardFieldsRequired, 'nullable', 'date_format:Y-m-d'],
            'end_date' => [$awardFieldsRequired, 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notice_of_award_date' => [$awardFieldsRequired, 'nullable', 'date_format:Y-m-d'],
            'delivery_period' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:36500'],
            'date_of_pre_bid_conference' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_of_bid_opening' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'prepared_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'prepared_by' => ['sometimes', 'nullable', 'string', 'max:255'],
            'verified_by' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes_special_condition' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::in(['Draft', 'For Review', 'Published', 'Awarded', 'Cancelled', 'Completed'])],
            'lots' => [$required, 'array', 'min:1', 'max:20'],
            'lots.*' => ['array:id,lot_no,is_awarded,school_ids,country_code,region_code,province_code,city_code,barangay_code,addresses,addresses_present,legacy_items,legacy_items_present'],
            'lots.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'lots.*.lot_no' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'lots.*.is_awarded' => ['sometimes', 'boolean'],
            'lots.*.school_ids' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'lots.*.country_code' => ['sometimes', Rule::in(['PH'])],
            'lots.*.addresses_present' => ['sometimes', 'boolean'],
            'lots.*.legacy_items_present' => ['sometimes', 'boolean'],
            'lots.*.addresses' => ['sometimes', 'array', 'max:20'],
            'lots.*.addresses.*' => ['array:id,delivery_address,keystages,keystages_present'],
            'lots.*.addresses.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'lots.*.addresses.*.delivery_address' => ['required', 'string', 'max:2000'],
            'lots.*.addresses.*.keystages_present' => ['sometimes', 'boolean'],
            'lots.*.addresses.*.keystages' => ['sometimes', 'array', 'max:20'],
            'lots.*.addresses.*.keystages.*' => ['array:id,name,items,items_present'],
            'lots.*.addresses.*.keystages.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'lots.*.addresses.*.keystages.*.name' => ['required', 'string', 'max:255'],
            'lots.*.addresses.*.keystages.*.items_present' => ['sometimes', 'boolean'],
            'lots.*.addresses.*.keystages.*.items' => ['sometimes', 'array', 'max:100'],
            'lots.*.legacy_items' => ['sometimes', 'array', 'max:100'],
        ];

        foreach (['region_code' => 'Reg', 'province_code' => 'Prov', 'city_code' => null, 'barangay_code' => 'Bgy'] as $field => $level) {
            $exists = Rule::exists('psgc', 'psgc_code');
            if ($level !== null) {
                $exists->where('geographic_level', $level);
            } else {
                $exists->where(fn ($query) => $query->whereIn('geographic_level', ['City', 'Mun', 'SubMun']));
            }
            $rules['lots.*.'.$field] = ['sometimes', 'nullable', 'string', 'max:10', $exists];
        }

        foreach (['lots.*.addresses.*.keystages.*.items' => false, 'lots.*.legacy_items' => true] as $path => $legacy) {
            $rules[$path.'.*'] = ['array:id,catalog_item_id,item_description,unit,quantity,unit_cost,total_amount,remarks,brand'];
            $rules[$path.'.*.id'] = [$legacy ? 'required' : 'sometimes', 'integer', 'min:1', 'distinct'];
            $rules[$path.'.*.catalog_item_id'] = ['nullable', ...($legacy ? [] : ['required_without:'.$path.'.*.id']), 'integer', Rule::exists('items', 'id')];
            $rules[$path.'.*.item_description'] = ['sometimes', 'nullable', 'string', 'max:10000'];
            $rules[$path.'.*.unit'] = ['sometimes', 'nullable', 'string', 'max:50'];
            $rules[$path.'.*.quantity'] = [$legacy ? 'nullable' : 'required', ...$this->decimalRules()];
            $rules[$path.'.*.unit_cost'] = [$legacy ? 'nullable' : 'required', ...$this->decimalRules()];
            $rules[$path.'.*.total_amount'] = ['sometimes', 'nullable', ...$this->decimalRules()];
            $rules[$path.'.*.remarks'] = ['sometimes', 'nullable', 'string', 'max:10000'];
            $rules[$path.'.*.brand'] = ['sometimes', 'nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    /** @return list<string> */
    private function decimalRules(): array
    {
        return ['numeric', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/', 'min:0'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $bidding = $this->route('bidding');
            $status = $this->input('status', $bidding instanceof ProjectInformation ? $bidding->status : 'Draft');
            if ($status === 'Awarded' && ($this->has('status') || $this->has('lots')) && ! collect($this->input('lots', []))->contains(fn ($lot): bool => is_array($lot) && filter_var($lot['is_awarded'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
                $validator->errors()->add('lots', 'Select at least one awarded lot before saving.');
            }
            $itemCount = 0;
            foreach ($this->input('lots', []) as $index => $lot) {
                $schoolIds = preg_split('/[\s,;]+/u', trim((string) ($lot['school_ids'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if (count(array_unique($schoolIds)) > 500) {
                    $validator->errors()->add('lots.'.$index.'.school_ids', 'A lot may contain at most 500 School IDs.');
                }
                $location = $lot;
                $locationFields = ['region_code', 'province_code', 'city_code', 'barangay_code'];
                if ($bidding instanceof ProjectInformation && isset($lot['id']) && array_intersect($locationFields, array_keys($lot)) !== []) {
                    $savedLot = $bidding->lots()->whereKey($lot['id'])->first($locationFields);
                    if ($savedLot !== null) {
                        $location = array_replace($savedLot->getAttributes(), $lot);
                    }
                }
                foreach (['province_code' => 'region_code', 'city_code' => empty($location['province_code']) ? 'region_code' : 'province_code', 'barangay_code' => 'city_code'] as $child => $parent) {
                    if (empty($location[$child])) {
                        continue;
                    }
                    if (empty($location[$parent]) || ! DB::table('psgc')->where('psgc_code', $location[$child])->where($parent, $location[$parent])->exists()) {
                        $validator->errors()->add('lots.'.$index.'.'.$child, 'Select a location belonging to its selected parent.');
                    }
                }
                $itemCount += count($lot['legacy_items'] ?? []);
                foreach ($lot['addresses'] ?? [] as $address) {
                    foreach ($address['keystages'] ?? [] as $stage) {
                        $itemCount += count($stage['items'] ?? []);
                    }
                }
            }
            if ($itemCount > 1000) {
                $validator->errors()->add('lots', 'A bidding document may contain at most 1,000 items.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'project_code_other.required' => 'Enter the other project code.',
            'project_id.unique' => 'A bidding document with this Project ID already exists.',
            'hierarchy_complete.required_if' => 'The form was truncated. Reduce its size or ask your administrator to increase the server input limit; nothing was saved.',
            '*.regex' => 'Use a nonnegative amount with at most 13 integer digits and two decimal places.',
            'reference_no.required' => 'Enter the PhilGEPS Reference Number before awarding this project.',
            'contract_amount.required' => 'Enter the awarded contract amount before awarding this project.',
            'approved_budget_contract_abc.required' => 'Enter the ABC before awarding this project.',
            'procuring_entity.required' => 'Enter the agency before awarding this project.',
            'start_date.required' => 'Enter the project start date before awarding this project.',
            'end_date.required' => 'Enter the project end date before awarding this project.',
            'notice_of_award_date.required' => 'Enter the award date before changing the bidding status to Awarded.',
        ];
    }
}
