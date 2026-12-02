<div id="packages" data-project-detail="packages" data-endpoint="{{ route('projects.packages-data', $project) }}" data-options-endpoint="{{ route('projects.detail-options', $project) }}" data-package-store-endpoint="{{ route('projects.packages.store', $project) }}" data-package-scan-endpoint="{{ route('projects.packages.scan', $project) }}" data-lazy="true" class="tab-content hidden space-y-4">

                {{-- HEADER --}}
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">

                    <div>
                        <h2 class="text-lg font-black text-slate-900">
                            Packages
                        </h2>

                        <p class="text-xs text-slate-400">
                            Packages associated with this project.
                        </p>
                    </div>

                    <div class="flex items-center gap-3">

                        <span class="px-3 py-1 rounded-full
                                    bg-blue-50 text-blue-700
                                    text-xs font-bold">
                            <span data-project-count="packages">{{ $packageCount }}</span> Packages
                        </span>

                        <button type="button" id="addProjectPackagesButton"
                        class="inline-flex items-center gap-2
                                px-4 py-2 text-xs font-bold
                                rounded-xl
                                bg-cyan-600 text-white
                                hover:bg-cyan-700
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

                            Upload Packages
                        </button>

                    </div>

                </div>

                <section id="projectPackagesModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/40 p-4" aria-labelledby="projectPackagesModalTitle" role="dialog" aria-modal="true">
                    <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 id="projectPackagesModalTitle" class="text-lg font-extrabold text-slate-900">Add project packages</h3>
                                <p class="mt-1 text-sm text-slate-500">Enter packages manually or upload an image or PDF to scan and fill the rows.</p>
                            </div>
                            <button type="button" data-close-project-packages-modal class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close package form">&times;</button>
                        </div>

                        <div class="mt-5 space-y-2 rounded-xl border border-cyan-100 bg-cyan-50/50 p-4">
                            <label for="projectPackageDocumentFile" class="block text-sm font-bold text-slate-700">Upload an image or PDF</label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input id="projectPackageDocumentFile" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white text-sm text-slate-600 file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-slate-700">
                                <button id="scanProjectPackagesButton" type="button" class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-700">Scan and fill rows</button>
                            </div>
                            <p class="text-xs text-slate-500">OCR runs first. If it cannot identify package numbers and lots, the configured AI reader will scan the document.</p>
                            <p id="projectPackagesScanStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                        </div>

                        <form id="projectPackagesForm" class="mt-5 space-y-4">
                            @csrf
                            <div class="flex items-center justify-between gap-3">
                                <h4 class="text-sm font-bold text-slate-700">Packages to add</h4>
                                <button type="button" id="addProjectPackageRowButton" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-cyan-700 hover:bg-cyan-50">+ Add row</button>
                            </div>
                            <div id="projectPackagesRows" class="space-y-3"></div>
                            <p id="projectPackagesSaveStatus" class="hidden text-sm" role="status" aria-live="polite"></p>
                            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                                <button type="button" data-close-project-packages-modal class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
                                <button id="saveProjectPackagesButton" type="submit" class="rounded-xl bg-cyan-600 px-4 py-2 text-sm font-bold text-white hover:bg-cyan-700">Save packages</button>
                            </div>
                        </form>
                    </div>
                </section>


                {{-- SEARCH / FILTERS --}}
                <div class="bg-white border border-slate-200
                            rounded-2xl p-4 shadow-sm">

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

                        {{-- SEARCH --}}
                        <div class="md:col-span-2 relative">

                            <input
                                type="text"
                                id="packageSearch"
                                placeholder="Search package name, code..."
                                class="w-full pl-10 pr-4 py-2.5
                                    text-sm rounded-xl
                                    border border-slate-200
                                    focus:ring-2 focus:ring-cyan-500
                                    focus:border-cyan-500">

                            <svg xmlns="http://www.w3.org/2000/svg"
                                class="absolute left-3 top-3 w-4 h-4
                                        text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0z"/>
                            </svg>

                        </div>


                        {{-- PACKAGE TYPE --}}
                        <select
                            id="packageTypeFilter"
                            class="w-full py-2.5 px-3
                                text-sm rounded-xl
                                border border-slate-200
                                focus:ring-2 focus:ring-cyan-500
                                focus:border-cyan-500">

                            <option value="">
                                All Packages
                            </option>



                        </select>

                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3">
                        <select id="packageLotFilter" aria-label="Filter packages by lot" class="w-full py-2.5 px-3 text-sm rounded-xl border border-slate-200"><option value="">All Lots</option></select>
                        <select id="packageKeystageFilter" aria-label="Filter packages by keystage" class="w-full py-2.5 px-3 text-sm rounded-xl border border-slate-200"><option value="">All Keystages</option></select>
                    </div>
                </div>

                {{-- PACKAGES TABLE --}}
                <div class="bg-white border border-slate-200
                            rounded-2xl shadow-sm overflow-hidden">

                    <div class="overflow-x-auto">

                        <table class="min-w-full text-sm">

                            <thead class="border-b border-slate-100 bg-slate-50/70">

                                <tr class="text-left text-xs font-bold
                                        text-slate-500 uppercase tracking-wide">

                                    <th class="px-5 py-3">
                                        #
                                    </th>

                                    <th class="px-5 py-3">
                                        Package
                                    </th>

                                    <th class="px-5 py-3">Lot</th>
                                    <th class="px-5 py-3">Key Stage</th>
                                    <th class="px-5 py-3">Description</th>

                                    <th class="px-5 py-3">
                                        Code
                                    </th>

                                    <th class="px-5 py-3">
                                        Type
                                    </th>

                                    <th class="px-5 py-3 text-right">
                                        Action
                                    </th>

                                </tr>

                            </thead>


                            <tbody id="packagesTableBody"
                                class="divide-y divide-slate-100">

                                <tr><td colspan="8" class="px-6 py-12 text-center text-slate-500">Open this tab to load records.</td></tr>

                            </tbody>

                        </table>

                    </div>


                    {{-- ===================================================== --}}
                    {{-- PAGINATION --}}
                    {{-- ===================================================== --}}

                    <div id="packagesPagination"
                        class="flex flex-col sm:flex-row
                                items-center justify-between
                                gap-3 px-5 py-4
                                border-t border-slate-200
                                bg-slate-50">


                        {{-- RESULT INFORMATION --}}
                        <div class="text-xs text-slate-500">

                            Showing

                            <span id="packagesShowingStart"
                                class="font-bold text-slate-700">
                                0
                            </span>

                            -

                            <span id="packagesShowingEnd"
                                class="font-bold text-slate-700">
                                0
                            </span>

                            of

                            <span id="packagesTotal"
                                class="font-bold text-slate-700">
                                0
                            </span>

                            packages

                        </div>


                        {{-- PAGINATION BUTTONS --}}
                        <div id="packagesPaginationButtons"
                            class="flex items-center gap-1">
                        </div>

                    </div>

                </div>

            </div>

            {{-- ========================================================= --}}
            {{-- PACKAGES SEARCH / FILTER / PAGINATION --}}
            {{-- ========================================================= --}}


            {{-- ========================================================= --}}
            {{-- PROJECT SETTINGS --}}
            {{-- ========================================================= --}}


