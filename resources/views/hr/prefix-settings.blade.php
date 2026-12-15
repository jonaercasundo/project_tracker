<x-modal name="attendance-prefixes" maxWidth="lg" :show="$errors->has('mappings') || $errors->has('mappings.*')" focusable>
    <form method="POST" action="{{ route('hr.attendance.prefixes.update') }}" role="dialog" aria-modal="true" aria-labelledby="prefix-title"
          x-data="{ rows: @js(old('mappings', $mappings)) }"
          x-on:open-modal.window="if ($event.detail === 'attendance-prefixes') rows = @js($mappings)">
        @csrf
        @method('PUT')
        <div class="space-y-4 p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 id="prefix-title" class="text-lg font-bold text-slate-900">Company prefixes</h2>
                <button type="button" @click="$dispatch('close')" class="p-2 text-slate-500 hover:text-slate-900" aria-label="Close settings">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M6 18L18 6"/></svg>
                </button>
            </div>
            <p class="text-sm text-slate-600">Assign the first three digits of each bio_ID to a company. The remaining digits keep their leading zeros.</p>
            @if ($errors->has('mappings') || $errors->has('mappings.*'))
                <p role="alert" class="text-sm text-rose-700">{{ $errors->first('mappings') ?: $errors->first('mappings.*') }}</p>
            @endif
            <template x-for="(row, index) in rows" :key="index">
                <div class="flex items-end gap-3">
                    <label class="min-w-0 flex-1 text-xs font-semibold text-slate-700">Prefix
                        <input type="text" inputmode="numeric" maxlength="3" pattern="[0-9]{3}" required x-model="row.prefix" :name="'mappings[' + index + '][prefix]'"
                               class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                    </label>
                    <label class="min-w-0 flex-1 text-xs font-semibold text-slate-700">Company
                        <select x-model="row.company" :name="'mappings[' + index + '][company]'" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                            @foreach ($companies as $company)
                                <option value="{{ $company }}">{{ $company }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="button" @click="rows.splice(index, 1)" :disabled="rows.length === 1" class="p-2 text-slate-500 hover:text-rose-700 disabled:opacity-50" :aria-label="'Remove prefix ' + row.prefix">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7"/></svg>
                    </button>
                </div>
            </template>
            <button type="button" @click="rows.push({prefix: '', company: 'MMC'})" :disabled="rows.length >= 50" class="text-sm font-bold text-blue-700">+ Add prefix</button>
            <p class="rounded-xl bg-blue-50 p-3 text-sm text-blue-900" x-show="rows.length && /^[0-9]{3}$/.test(rows[0].prefix)">
                Example <strong x-text="rows[0]?.prefix + '053'"></strong> → <strong x-text="rows[0]?.company + ' - 053'"></strong>
            </p>
        </div>
        <div class="flex justify-end gap-3 border-t border-slate-100 bg-slate-50 px-6 py-4">
            <button type="button" @click="$dispatch('close')" class="px-4 py-2 text-sm font-bold text-slate-600">Cancel</button>
            <button class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Save settings</button>
        </div>
    </form>
</x-modal>
