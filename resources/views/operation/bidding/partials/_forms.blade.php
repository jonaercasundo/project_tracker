@php
    $fieldValue = static function (string $key, mixed $default = ''): string {
        $value = old($key, $default);
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        return is_scalar($value) ? (string) $value : '';
    };
    $projectCodes = ['SME', 'SFP', 'MT', 'Textbook', 'DCP'];
    $projectCode = $fieldValue('project_code', $project->project_code ?? '');
    $currentStatus = $fieldValue('status', $project->status ?? 'Draft');
    $isOtherProjectCode = $projectCode !== '' && !in_array($projectCode, $projectCodes, true);
    $otherProjectCode = $fieldValue('project_code_other', $isOtherProjectCode && !session()->hasOldInput('project_code') ? $projectCode : '');
    $formLots = session()->hasOldInput('hierarchy_present') ? old('lots', []) : ($biddingLots ?? [['lot_no' => '1', 'country_code' => 'PH', 'addresses' => []]]);
    $formLots = is_array($formLots) ? $formLots : [];
    $legacyOriginals = [];
    $savedLotSnapshots = [];
    foreach ($biddingLots ?? [] as $savedLot) {
        if (is_scalar($savedLot['id'] ?? null)) {
            $savedLotSnapshots[(string) $savedLot['id']] = $savedLot;
        }
        foreach ($savedLot['legacy_items'] ?? [] as $savedItem) {
            $legacyOriginals[$savedItem['id']] = $savedItem;
        }
    }
@endphp
<input type="hidden" name="hierarchy_present" value="1">
<div class="space-y-6">
    @if($errors->any())
        <div role="alert" tabindex="-1" data-bidding-errors class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold">Please correct these fields before saving.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>@endif
    <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Project information</h2><p class="mt-1 text-xs text-slate-500">Identifiers, budget and bidding schedule.</p></div>
        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
            <div class="flex flex-col gap-1.5">
                <label for="bidding-project_code" class="text-xs font-semibold text-slate-600">Project code <span class="text-red-600" aria-hidden="true">*</span></label>
                <select id="bidding-project_code" name="project_code" data-project-code required class="w-full rounded-lg border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Select project code</option>
                    @foreach($projectCodes as $code)<option value="{{ $code }}" @selected($projectCode === $code)>{{ $code }}</option>@endforeach
                    <option value="Others" @selected($isOtherProjectCode)>Others</option>
                </select>
                <x-input-error :messages="$errors->get('project_code')" class="text-xs" />
                <div data-project-code-other @if(!$isOtherProjectCode) hidden @endif>
                    <div class="flex flex-col gap-1.5">
                        <label for="bidding-project_code_other" class="text-xs font-semibold text-slate-600">Other project code <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="bidding-project_code_other" name="project_code_other" type="text" value="{{ $otherProjectCode }}" maxlength="255" placeholder="Enter project code" @required($isOtherProjectCode) @disabled(!$isOtherProjectCode) class="w-full rounded-lg border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <x-input-error :messages="$errors->get('project_code_other')" class="text-xs" />
                    </div>
                </div>
            </div>
                @include('operation.bidding.partials._field', ['field' => ['key' => 'project_id', 'label' => 'Project Number / Project ID', 'required' => true]])
            <div class="flex flex-col gap-1.5">
                <label for="bidding-status" class="text-xs font-semibold text-slate-600">Status</label>
                <select id="bidding-status" name="status" data-bidding-status required class="w-full rounded-lg border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                    @foreach(['Draft', 'For Review', 'Published', 'Awarded', 'Cancelled', 'Completed'] as $status)<option value="{{ $status }}" @selected($currentStatus === $status)>{{ $status }}</option>@endforeach
                </select>
                <x-input-error :messages="$errors->get('status')" class="text-xs" />
                <div class="space-y-1 text-xs text-slate-500" aria-live="polite">
                    @foreach([
                        'Draft' => 'Enter the project details and lots. Add the bid schedule when dates are known.',
                        'For Review' => 'Confirm the bid schedule and enter the verifier in Document control.',
                        'Published' => 'Record the published pre-bid and bid-opening dates in Bid schedule.',
                        'Awarded' => 'Complete Award and implementation below before saving.',
                        'Cancelled' => 'Add the cancellation context in Notes / special conditions.',
                        'Completed' => 'Add any close-out context in Notes / special conditions.',
                    ] as $status => $guidance)
                        <p data-status-guidance="{{ $status }}" @if($currentStatus !== $status) hidden @endif>{{ $guidance }}</p>
                    @endforeach
                </div>
            </div>
            @include('operation.bidding.partials._field', ['field' => ['key' => 'project_name', 'label' => 'Project name', 'type' => 'textarea', 'max' => 1000, 'required' => true, 'wide' => true]])
        </div>
    </section>
    <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Procurement details</h2><p class="mt-1 text-xs text-slate-500">Reference, agency, and approved budget used throughout the bidding process.</p></div>
        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
            @include('operation.bidding.partials._field', ['field' => ['key' => 'reference_no', 'label' => 'PhilGEPS Reference Number', 'max' => 50]])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'procuring_entity', 'label' => 'Agency']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'approved_budget_contract_abc', 'label' => 'ABC (PHP)', 'type' => 'number']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'delivery_period', 'label' => 'Delivery period (calendar days)', 'type' => 'number', 'step' => '1', 'max' => 36500]])
        </div>
    </section>
    <section data-status-section="Draft,For Review,Published" @if(!in_array($currentStatus, ['Draft', 'For Review', 'Published'], true)) hidden @endif class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Bid schedule</h2><p class="mt-1 text-xs text-slate-500">Add the dates used to prepare and publish the bid.</p></div>
        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
            @include('operation.bidding.partials._field', ['field' => ['key' => 'date_of_pre_bid_conference', 'label' => 'Pre-bid conference', 'type' => 'date']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'date_of_bid_opening', 'label' => 'Bid opening', 'type' => 'date']])
        </div>
    </section>
    <section data-status-section="Awarded" @if($currentStatus !== 'Awarded') hidden @endif class="rounded-xl border border-blue-200 bg-blue-50/40 shadow-sm">
        <div class="border-b border-blue-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Award and implementation</h2><p class="mt-1 text-xs text-slate-600">Enter the award and project dates required to save this stage.</p></div>
        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
            @include('operation.bidding.partials._field', ['field' => ['key' => 'contract_amount', 'label' => 'Awarded contract amount (PHP)', 'type' => 'number', 'required_for_status' => 'Awarded']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'notice_of_award_date', 'label' => 'Award date', 'type' => 'date', 'required_for_status' => 'Awarded']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'start_date', 'label' => 'Project start date', 'type' => 'date', 'required_for_status' => 'Awarded']])
            @include('operation.bidding.partials._field', ['field' => ['key' => 'end_date', 'label' => 'Project end date', 'type' => 'date', 'required_for_status' => 'Awarded']])
        </div>
    </section>
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-sm font-semibold text-slate-900">Lots &amp; school IDs</h2><p class="mt-1 text-xs text-slate-500">For each lot, upload a PDF for OCR/AI reading or enter School IDs in bulk.</p></div><button type="button" data-bidding-action="add-lot" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">+ Add lot</button></div>
        @if(!empty($projectSchoolsWithoutLot))
            <details class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
                <summary class="cursor-pointer font-semibold text-slate-700">Project schools without a matching bidding lot ({{ number_format(count($projectSchoolsWithoutLot)) }})</summary>
                <ul class="mt-3 max-h-60 space-y-1 overflow-y-auto text-slate-600">
                    @foreach($projectSchoolsWithoutLot as $school)
                        <li>{{ $school['school_id'] }} {{ $school['school_name'] }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
        <div data-bidding-lots data-collection="lots" data-name-prefix="lots" class="space-y-4">
            @foreach($formLots as $index => $lot)
                @continue(!is_array($lot))
                @include('operation.bidding.partials._lot', ['index' => $index, 'lot' => is_array($lot) ? $lot : [], 'namePrefix' => 'lots['.$index.']', 'dotPrefix' => 'lots.'.$index, 'uid' => 'lot-'.$index])
            @endforeach
        </div>
        <p data-bidding-empty-lots @if(count($formLots)) hidden @endif class="rounded-xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-500">Add a lot to continue.</p>
        <p data-bidding-feedback role="status" aria-live="polite" class="text-sm text-red-700"></p>
    </section>
    <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Document control</h2></div>
        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
            <div data-status-section="Draft,For Review" @if(!in_array($currentStatus, ['Draft', 'For Review'], true)) hidden @endif class="contents">
                @include('operation.bidding.partials._field', ['field' => ['key' => 'prepared_by', 'label' => 'Prepared by', 'default' => auth()->user()?->name ?? '']])
                @include('operation.bidding.partials._field', ['field' => ['key' => 'prepared_date', 'label' => 'Prepared date', 'type' => 'date']])
            </div>
            <div data-status-section="For Review,Published" @if(!in_array($currentStatus, ['For Review', 'Published'], true)) hidden @endif class="contents">
                @include('operation.bidding.partials._field', ['field' => ['key' => 'verified_by', 'label' => 'Verified by']])
            </div>
            @include('operation.bidding.partials._field', ['field' => ['key' => 'notes_special_condition', 'label' => 'Notes / special conditions', 'type' => 'textarea', 'max' => 10000, 'wide' => true, 'rows' => 3]])
        </div>
    </section>
    <input type="hidden" name="hierarchy_complete" value="1">
    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 pt-5"><span data-bidding-save-status role="status" class="text-xs text-slate-500"></span><a href="{{ route($biddingRoutePrefix.'.index') }}" class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</a><button type="submit" data-bidding-save class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-wait disabled:opacity-60">{{ isset($project) ? 'Save changes' : 'Save bidding document' }}</button></div>
</div>
<template data-bidding-template="lot">@include('operation.bidding.partials._lot', ['index' => '__INDEX__', 'lot' => [], 'namePrefix' => '__PREFIX__', 'dotPrefix' => '__DOT__', 'uid' => '__UID__'])</template>
<template data-bidding-template="address">@include('operation.bidding.partials._address', ['index' => '__INDEX__', 'address' => [], 'namePrefix' => '__PREFIX__', 'dotPrefix' => '__DOT__', 'uid' => '__UID__'])</template>
<template data-bidding-template="stage">@include('operation.bidding.partials._keystage', ['index' => '__INDEX__', 'stage' => [], 'namePrefix' => '__PREFIX__', 'dotPrefix' => '__DOT__', 'uid' => '__UID__'])</template>
<template data-bidding-template="item">@include('operation.bidding.partials._items', ['index' => '__INDEX__', 'item' => [], 'legacy' => false, 'namePrefix' => '__PREFIX__', 'dotPrefix' => '__DOT__', 'uid' => '__UID__'])</template>
