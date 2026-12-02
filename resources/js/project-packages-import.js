document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('packages');
    const modal = document.getElementById('projectPackagesModal');
    const form = document.getElementById('projectPackagesForm');
    if (!container || !modal || !form) return;

    const openButton = document.getElementById('addProjectPackagesButton');
    const rowsContainer = document.getElementById('projectPackagesRows');
    const fileInput = document.getElementById('projectPackageDocumentFile');
    const scanButton = document.getElementById('scanProjectPackagesButton');
    const scanStatus = document.getElementById('projectPackagesScanStatus');
    const saveStatus = document.getElementById('projectPackagesSaveStatus');
    const saveButton = document.getElementById('saveProjectPackagesButton');
    let projectLots = [];
    let projectKeystages = [];
    let optionsPromise;

    const showMessage = (element, message, isError = false) => {
        element.textContent = message;
        element.className = `text-sm ${isError ? 'text-red-600' : 'text-slate-600'}`;
    };
    const parseResponse = async (response) => {
        const result = await response.json();
        if (!response.ok) {
            const validationMessage = Object.values(result.errors ?? {}).flat()[0];
            throw new Error(validationMessage ?? result.message ?? 'The request could not be completed.');
        }
        return result;
    };
    const normalizeLotName = (name) => name.toLocaleLowerCase().replace(/^lot\s*/, '').trim();
    const getOptions = async (level) => {
        const options = [];
        let page = 1;
        do {
            const url = new URL(container.dataset.optionsEndpoint, window.location.origin);
            url.searchParams.set('section', 'packages');
            url.searchParams.set('level', level);
            url.searchParams.set('page', String(page));
            const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const result = await parseResponse(response);
            options.push(...(result.options ?? []));
            page = result.next_page ?? null;
        } while (page !== null);
        return options;
    };
    const loadOptions = () => {
        if (!optionsPromise) {
            optionsPromise = Promise.all([getOptions('lot'), getOptions('keystage')])
                .then(([lots, keystages]) => {
                    projectLots = lots;
                    projectKeystages = keystages.map((stage) => ({
                        ...stage,
                        lot_id: matchingLot(stage.label.split(' / ')[0])?.value ?? '',
                    }));
                })
                .catch((error) => {
                    optionsPromise = null;
                    throw error;
                });
        }
        return optionsPromise;
    };
    const matchingLot = (name) => {
        const requested = normalizeLotName(name ?? '');
        return projectLots.find((lot) => normalizeLotName(lot.label) === requested);
    };
    const rowMarkup = (index) => `
        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4" data-project-package-row>
            <div class="mb-3 flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-500" data-package-row-title>Package ${index + 1}</span>
                <button type="button" data-remove-project-package-row class="rounded-md px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block text-xs font-semibold text-slate-600">Package number <span class="text-red-600">*</span><input required type="number" min="1" max="999999" step="1" data-field="package_num" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Lot <span class="text-red-600">*</span><select required data-field="lot_id" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"><option value="">Select a lot</option></select></label>
                <label class="block text-xs font-semibold text-slate-600">Keystage<select data-field="keystage_id" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"><option value="">No keystage</option></select></label>
                <label class="block text-xs font-semibold text-slate-600">Package code<input maxlength="255" data-field="package_code" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Package type<input maxlength="255" data-field="package_type" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600 sm:col-span-2 lg:col-span-3">Description<input maxlength="255" data-field="description" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
            </div>
        </div>`;
    const populateStages = (select, lotId, selectedId = '') => {
        select.replaceChildren(new Option('No keystage', ''));
        projectKeystages.filter((stage) => !lotId || String(stage.lot_id) === String(lotId)).forEach((stage) => {
            const option = new Option(stage.label, stage.value);
            option.selected = String(stage.value) === String(selectedId);
            select.add(option);
        });
    };
    const appendRow = (packageData = {}) => {
        const index = rowsContainer.children.length;
        const wrapper = document.createElement('div');
        wrapper.innerHTML = rowMarkup(index).trim();
        const row = wrapper.firstElementChild;
        const lotSelect = row.querySelector('[data-field="lot_id"]');
        const stageSelect = row.querySelector('[data-field="keystage_id"]');
        projectLots.forEach((lot) => lotSelect.add(new Option(lot.label, lot.value)));
        projectKeystages.forEach((stage) => {
            const option = new Option(stage.label, stage.value);
            option.dataset.lotId = stage.lot_id ?? '';
            stageSelect.add(option);
        });
        row.querySelectorAll('[data-field]').forEach((input) => {
            input.name = `packages[${index}][${input.dataset.field}]`;
        });
        row.querySelector('[data-field="package_num"]').value = packageData.package_num ?? '';
        row.querySelector('[data-field="package_code"]').value = packageData.package_code ?? '';
        row.querySelector('[data-field="package_type"]').value = packageData.package_type ?? '';
        row.querySelector('[data-field="description"]').value = packageData.description ?? '';

        const lot = matchingLot(packageData.lot_name);
        if (packageData.lot_id) lotSelect.value = packageData.lot_id;
        else if (lot) lotSelect.value = lot.value;
        const stage = packageData.keystage_id
            ? projectKeystages.find((option) => String(option.value) === String(packageData.keystage_id))
            : packageData.keystage_num
            ? projectKeystages.find((option) => normalizeLotName(option.label.split(' / ')[0]) === normalizeLotName(packageData.lot_name)
                && new RegExp(`(?:key\\s*stage|keystage)\\s*${packageData.keystage_num}\\b`, 'i').test(option.label))
            : null;
        if (stage) stageSelect.value = stage.value;
        populateStages(stageSelect, lotSelect.value, stage?.value ?? '');
        lotSelect.addEventListener('change', () => {
            const selectedStage = stageSelect.value;
            populateStages(stageSelect, lotSelect.value, selectedStage);
        });
        row.querySelector('[data-remove-project-package-row]').addEventListener('click', () => {
            if (rowsContainer.children.length === 1) {
                row.querySelectorAll('[data-field]').forEach((input) => { input.value = ''; });
                return;
            }
            row.remove();
            [...rowsContainer.children].forEach((remainingRow, rowIndex) => {
                remainingRow.querySelector('[data-package-row-title]').textContent = `Package ${rowIndex + 1}`;
                remainingRow.querySelectorAll('[data-field]').forEach((input) => {
                    input.name = `packages[${rowIndex}][${input.dataset.field}]`;
                });
            });
        });
        rowsContainer.append(row);
    };
    const readRows = () => [...rowsContainer.children].map((row) => {
        const packageRow = {};
        row.querySelectorAll('[data-field]').forEach((input) => { packageRow[input.dataset.field] = input.value; });
        return packageRow;
    });
    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        form.reset();
        fileInput.value = '';
        rowsContainer.replaceChildren();
        appendRow();
        scanStatus.classList.add('hidden');
        saveStatus.classList.add('hidden');
        openButton.focus();
    };

    openButton.addEventListener('click', async () => {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (rowsContainer.children.length > 0 && projectLots.length > 0) return;
        showMessage(saveStatus, 'Loading project lots and keystages…');
        try {
            await loadOptions();
            saveStatus.classList.add('hidden');
            const existingRows = rowsContainer.children.length > 0 ? readRows() : [{}];
            rowsContainer.replaceChildren();
            existingRows.forEach((row) => appendRow(row));
            rowsContainer.querySelector('[data-field="package_num"]')?.focus();
        } catch (error) {
            showMessage(saveStatus, error.message, true);
            appendRow();
        }
    });
    document.getElementById('addProjectPackageRowButton').addEventListener('click', () => appendRow());
    modal.querySelectorAll('[data-close-project-packages-modal]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

    scanButton.addEventListener('click', async () => {
        const file = fileInput.files[0];
        if (!file) {
            showMessage(scanStatus, 'Choose an image or PDF first.', true);
            return;
        }
        if (file.size > 20 * 1024 * 1024) {
            showMessage(scanStatus, 'Choose a file no larger than 20 MB.', true);
            return;
        }
        scanButton.disabled = true;
        showMessage(scanStatus, 'Scanning with OCR…');
        try {
            await loadOptions();
            const payload = new FormData();
            payload.append('file', file);
            const response = await fetch(container.dataset.packageScanEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: payload,
            });
            const result = await parseResponse(response);
            rowsContainer.replaceChildren();
            result.packages.forEach((packageData) => appendRow(packageData));
            showMessage(scanStatus, result.reader === 'ocr'
                ? `OCR found ${result.packages.length} package${result.packages.length === 1 ? '' : 's'}. Review the lot and keystage assignments before saving.`
                : `OCR could not read enough, so the AI reader found ${result.packages.length} package${result.packages.length === 1 ? '' : 's'}. Review the assignments before saving.`);
            rowsContainer.querySelector('[data-field="package_num"]')?.focus();
        } catch (error) {
            showMessage(scanStatus, error.message, true);
        } finally {
            scanButton.disabled = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        saveButton.disabled = true;
        showMessage(saveStatus, 'Saving packages…');
        try {
            const response = await fetch(container.dataset.packageStoreEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({ packages: readRows() }),
            });
            await parseResponse(response);
            window.location.reload();
        } catch (error) {
            showMessage(saveStatus, error.message, true);
        } finally {
            saveButton.disabled = false;
        }
    });
});
