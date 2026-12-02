<div id="lots" data-project-detail="lots" data-endpoint="{{ route('projects.lots-data', $project) }}" data-options-endpoint="{{ route('projects.detail-options', $project) }}" data-lot-scan-endpoint="{{ route('projects.lots.scan', $project) }}" data-lot-store-endpoint="{{ route('projects.lots.store', $project) }}" data-lazy="{{ $structureIsSmall ? 'false' : 'true' }}" class="tab-content hidden space-y-5">

                {{-- HEADER --}}
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">

                    <div>
                        <h2 class="text-lg font-black text-slate-900">
                            Lots
                        </h2>

                        <p class="text-xs text-slate-400 mt-1">
                            Lots assigned to this project.
                        </p>
                    </div>

                    <div class="flex items-center gap-3">

                        {{-- LOT COUNT --}}
                        <span class="px-3 py-1.5 rounded-full
                                    bg-blue-50 text-blue-700
                                    text-xs font-bold">
                            <span data-project-count="lots">{{ $lotCount }}</span> Lots
                        </span>

                        {{-- ADD LOT --}}
                        <button
                            type="button"
                            id="addNewLotButton"
                            class="inline-flex items-center gap-2
                                px-4 py-2 text-xs font-bold
                                rounded-xl bg-emerald-600
                                text-white hover:bg-emerald-700
                                transition shadow-sm">

                            <svg xmlns="http://www.w3.org/2000/svg"
                                class="w-4 h-4"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2">

                                <path stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M12 4v16m8-8H4"/>

                            </svg>

                            Add New Lot
                        </button>

                    </div>
                </div>

                <section id="createLotModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/40 p-4" aria-labelledby="createLotTitle" role="dialog" aria-modal="true">
                    <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 id="createLotTitle" class="text-lg font-extrabold text-slate-900">Add a lot</h3>
                                <p class="mt-1 text-sm text-slate-500">Enter details manually or upload a contract page to scan and fill the form.</p>
                            </div>
                            <button type="button" data-close-lot-modal class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close add lot form">&times;</button>
                        </div>

                        <div class="mt-5 space-y-2 rounded-xl border border-blue-100 bg-blue-50/60 p-4">
                            <label for="lotDocumentFile" class="block text-sm font-bold text-slate-700">Scan an image or PDF</label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input id="lotDocumentFile" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white text-sm text-slate-600 file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-slate-700">
                                <button id="scanLotDocumentButton" type="button" class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-700">Scan and fill</button>
                            </div>
                            <p class="text-xs text-slate-500">OCR runs first. If it cannot read enough lot details, the configured AI reader will try.</p>
                            <p id="lotScanStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                        </div>

                        <form id="createLotForm" method="POST" action="{{ route('projects.lots.store', $project) }}" class="mt-5 space-y-4">
                            @csrf
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="lotNameInput" class="mb-1.5 block text-xs font-bold text-slate-600">Lot number or name <span class="text-red-600" aria-hidden="true">*</span></label>
                                    <input id="lotNameInput" name="lot_name" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                                    <p id="lotNameError" class="hidden mt-1 text-xs text-red-600"></p>
                                </div>
                                <div>
                                    <label for="lotContractNumberInput" class="mb-1.5 block text-xs font-bold text-slate-600">Contract number</label>
                                    <input id="lotContractNumberInput" name="contract_no" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="lotContractPriceInput" class="mb-1.5 block text-xs font-bold text-slate-600">Contract price <span class="text-red-600" aria-hidden="true">*</span></label>
                                    <div class="flex items-center rounded-xl border border-slate-200 px-3 focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-500/20">
                                        <span class="text-sm text-slate-400">&#8369;</span>
                                        <input id="lotContractPriceInput" name="contract_price" type="number" min="0" max="9999999999999.99" step="0.01" value="0.00" required class="w-full border-0 px-2 py-2.5 text-sm text-slate-700 focus:ring-0">
                                    </div>
                                    <p id="lotContractPriceError" class="hidden mt-1 text-xs text-red-600"></p>
                                </div>
                            </div>
                            <p id="createLotStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                                <button type="button" data-close-lot-modal class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
                                <button id="saveNewLotButton" type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">Save lot</button>
                            </div>
                        </form>
                    </div>
                </section>


                {{-- LOT TABLE --}}
                <div class="bg-white border border-slate-200
                            rounded-2xl shadow-sm overflow-hidden">

                    <div class="overflow-x-auto">

                        <table class="min-w-full text-sm">

                            <thead class="border-b border-slate-100 bg-slate-50/70">

                                <tr class="text-left text-xs font-bold uppercase tracking-wide text-slate-500">

                                    <th class="px-4 py-3 text-left
                                            text-xs font-bold whitespace-nowrap">
                                        Lot Number
                                    </th>

                                    @if(($project->keystage ?? 0) == 1)

                                        <th class="px-4 py-3 text-left
                                                text-xs font-bold whitespace-nowrap">
                                            Keystage
                                        </th>

                                    @else

                                        <th class="px-4 py-3 text-left
                                                text-xs font-bold whitespace-nowrap">
                                            Cartons
                                        </th>

                                    @endif

                                    <th class="px-4 py-3 text-left
                                            text-xs font-bold whitespace-nowrap">
                                        Contract No.
                                    </th>

                                    <th class="px-4 py-3 text-left text-xs font-bold whitespace-nowrap">
                                        Contract Price
                                    </th>

                                    <th class="px-4 py-3 text-center
                                            text-xs font-bold whitespace-nowrap">
                                        Actions
                                    </th>

                                </tr>

                            </thead>


                            <tbody id="lotsTableBody" class="divide-y divide-slate-100">

                                @if($structureIsSmall)
@include('projects.partials.lots-rows')
@else
<tr><td colspan="5" class="px-6 py-12 text-center text-slate-500">Open this tab to load records.</td></tr>
@endif

                            </tbody>

                        </table>

                    </div>

                    <div class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row">
                        <p id="lotResultCount" class="text-xs text-slate-400"></p>

                        <div id="lotsPaginationButtons" class="flex items-center gap-1"></div>
                    </div>

                </div>

            </div>
            {{-- ========================================================= --}}
            {{-- DELETE LOT MODAL HELPER --}}
            {{-- ========================================================= --}}

            <script>
                function openDeleteLotModal(lotId)
                {
                    const deleteInput =
                        document.getElementById('delete_lot');

                    if (deleteInput) {
                        deleteInput.value = lotId;
                    }

                    const modal =
                        document.getElementById('deleteLotModal');

                    if (modal) {
                        modal.classList.remove('hidden');
                    }
                }
            </script>

            {{-- ========================================================= --}}
            {{-- KEYSTAGES --}}
            {{-- ========================================================= --}}
