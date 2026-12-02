<div id="items" data-project-detail="items" data-endpoint="{{ route('projects.items-data', $project) }}" data-options-endpoint="{{ route('projects.detail-options', $project) }}" data-item-options-endpoint="{{ route('projects.items.options', $project) }}" data-item-store-endpoint="{{ route('projects.items.store', $project) }}" data-item-scan-endpoint="{{ route('projects.items.scan', $project) }}" data-lazy="true" class="tab-content hidden space-y-4">

                {{-- HEADER --}}
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">

                    <div>
                        <h2 class="text-lg font-black text-slate-900">
                            Items
                        </h2>

                        <p class="text-xs text-slate-400">
                            Items assigned to this project.
                        </p>
                    </div>

                    <div class="flex items-center gap-3">

                        <span class="px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold">
                            <span data-project-count="items">{{ $itemCount }}</span> Items
                        </span>

                        <button type="button" id="addProjectItemsButton"
                        class="inline-flex items-center gap-2 px-4 py-2
                                text-xs font-bold rounded-xl
                                bg-orange-600 text-white
                                hover:bg-orange-700
                                shadow-sm transition">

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

                            Upload Items
                        </button>

                    </div>

                </div>

                <section id="projectItemsModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/40 p-4" aria-labelledby="projectItemsModalTitle" role="dialog" aria-modal="true">
                    <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 id="projectItemsModalTitle" class="text-lg font-extrabold text-slate-900">Add project items</h3>
                                <p class="mt-1 text-sm text-slate-500">Enter items manually or upload an image or PDF to scan and fill the rows.</p>
                            </div>
                            <button type="button" data-close-project-items-modal class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close item form">&times;</button>
                        </div>

                        <div class="mt-5 space-y-2 rounded-xl border border-orange-100 bg-orange-50/50 p-4">
                            <label for="projectItemDocumentFile" class="block text-sm font-bold text-slate-700">Upload an image or PDF</label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input id="projectItemDocumentFile" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white text-sm text-slate-600 file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-slate-700">
                                <button id="scanProjectItemsButton" type="button" class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-700">Scan and fill rows</button>
                            </div>
                            <p class="text-xs text-slate-500">OCR runs first. If it cannot identify item names, the configured AI reader will scan the document.</p>
                            <p id="projectItemsScanStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                        </div>

                        <form id="projectItemsForm" class="mt-5 space-y-4">
                            @csrf
                            <div class="flex items-center justify-between gap-3">
                                <h4 class="text-sm font-bold text-slate-700">Items to add</h4>
                                <button type="button" id="addProjectItemRowButton" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">+ Add row</button>
                            </div>
                            <div id="projectItemsRows" class="space-y-3"></div>
                            <p id="projectItemsSaveStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                                <button type="button" data-close-project-items-modal class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
                                <button id="saveProjectItemsButton" type="submit" class="rounded-xl bg-orange-600 px-4 py-2 text-sm font-bold text-white hover:bg-orange-700">Save items</button>
                            </div>
                        </form>
                    </div>
                </section>


                {{-- SEARCH / FILTERS --}}
                <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm">

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

                        {{-- Search --}}
                        <div class="md:col-span-2 relative">

                            <input
                                type="text"
                                id="itemSearch"
                                placeholder="Search item name, description..."
                                class="w-full pl-10 pr-4 py-2.5
                                    text-sm rounded-xl
                                    border border-slate-200
                                    focus:ring-2 focus:ring-blue-500
                                    focus:border-blue-500">

                            <svg xmlns="http://www.w3.org/2000/svg"
                                class="absolute left-3 top-3 w-4 h-4 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0z"/>
                            </svg>

                        </div>


                        {{-- Item Type / Category --}}
                        <select
                            id="itemTypeFilter"
                            class="w-full py-2.5 px-3
                                text-sm rounded-xl
                                border border-slate-200
                                focus:ring-2 focus:ring-blue-500
                                focus:border-blue-500">

                            <option value="">All Items</option>

                            

                        </select>

                    </div>

                </div>


                {{-- ITEMS TABLE --}}
                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">

                    <div class="overflow-x-auto">

                        <table class="min-w-full text-sm md:min-w-[1000px]">

                            <thead class="border-b border-slate-100 bg-slate-50/70">

                                <tr class="text-left text-xs font-bold text-slate-500 uppercase tracking-wide">

                                    <th class="px-5 py-3">
                                        #
                                    </th>

                                    <th class="px-5 py-3">
                                        Item
                                    </th>

                                    <th class="px-5 py-3">
                                        Description
                                    </th>

                                    <th class="px-5 py-3">
                                        Type
                                    </th>

                                    <th class="min-w-36 whitespace-nowrap px-5 py-3 text-right">
                                        Selling Price
                                    </th>

                                    <th class="min-w-36 whitespace-nowrap px-5 py-3 text-right">
                                        Supplier Price
                                    </th>

                                    <th class="px-5 py-3 text-right">
                                        Action
                                    </th>

                                </tr>

                            </thead>


                            <tbody id="itemsTableBody"
                                class="divide-y divide-slate-100">

                                <tr><td colspan="7" class="px-6 py-12 text-center text-slate-500">Open this tab to load records.</td></tr>

                            </tbody>

                        </table>

                    </div>


                    {{-- ========================================================= --}}
                    {{-- PAGINATION --}}
                    {{-- ========================================================= --}}

                    <div id="itemsPagination"
                        class="flex flex-col sm:flex-row
                                items-center justify-between
                                gap-3 px-5 py-4
                                border-t border-slate-200
                                bg-slate-50">

                        {{-- Result information --}}
                        <div class="text-xs text-slate-500">
                            Showing
                            <span id="itemsShowingStart"
                                class="font-bold text-slate-700">0</span>
                            -
                            <span id="itemsShowingEnd"
                                class="font-bold text-slate-700">0</span>
                            of
                            <span id="itemsTotal"
                                class="font-bold text-slate-700">0</span>
                            items
                        </div>


                        {{-- Pagination buttons --}}
                        <div id="itemsPaginationButtons"
                            class="flex items-center gap-1">
                        </div>

                    </div>

                </div>

            </div>

            {{-- ========================================================= --}}
            {{-- ITEMS SEARCH / FILTER / PAGINATION --}}
            {{-- ========================================================= --}}

            
            {{-- ========================================================= --}}
            {{-- PACKAGES --}}
            {{-- ========================================================= --}}
