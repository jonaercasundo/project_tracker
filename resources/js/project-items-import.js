document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('items');
    const modal = document.getElementById('projectItemsModal');
    const form = document.getElementById('projectItemsForm');
    if (!container || !modal || !form) return;

    const openButton = document.getElementById('addProjectItemsButton');
    const rowsContainer = document.getElementById('projectItemsRows');
    const fileInput = document.getElementById('projectItemDocumentFile');
    const scanButton = document.getElementById('scanProjectItemsButton');
    const scanStatus = document.getElementById('projectItemsScanStatus');
    const saveStatus = document.getElementById('projectItemsSaveStatus');
    const saveButton = document.getElementById('saveProjectItemsButton');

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
    const rowMarkup = (index) => `
        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4" data-project-item-row>
            <div class="mb-3 flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-500" data-item-row-title>Item ${index + 1}</span>
                <button type="button" data-remove-project-item-row class="rounded-md px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block text-xs font-semibold text-slate-600 lg:col-span-2">Item name <span class="text-red-600">*</span><input required maxlength="255" data-field="item_name" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Type / category<input maxlength="255" data-field="item_type" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Unit<input maxlength="255" data-field="unit" placeholder="Each, box, set…" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Selling price<input type="number" min="0" max="9999999999999.99" step="0.01" data-field="price" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600">Supplier price<input type="number" min="0" max="9999999999999.99" step="0.01" data-field="supplier_price" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></label>
                <label class="block text-xs font-semibold text-slate-600 sm:col-span-2 lg:col-span-3">Description<textarea maxlength="10000" rows="2" data-field="description" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800"></textarea></label>
            </div>
        </div>`;
    const appendRow = (item = {}) => {
        const index = rowsContainer.children.length;
        const wrapper = document.createElement('div');
        wrapper.innerHTML = rowMarkup(index).trim();
        const row = wrapper.firstElementChild;
        row.querySelectorAll('[data-field]').forEach((input) => {
            input.name = `items[${index}][${input.dataset.field}]`;
            input.value = item[input.dataset.field] ?? '';
        });
        row.querySelector('[data-remove-project-item-row]').addEventListener('click', () => {
            if (rowsContainer.children.length === 1) {
                row.querySelectorAll('[data-field]').forEach((input) => { input.value = ''; });
                return;
            }
            row.remove();
            [...rowsContainer.children].forEach((remainingRow, rowIndex) => {
                remainingRow.querySelector('[data-item-row-title]').textContent = `Item ${rowIndex + 1}`;
                remainingRow.querySelectorAll('[data-field]').forEach((input) => {
                    input.name = `items[${rowIndex}][${input.dataset.field}]`;
                });
            });
        });
        rowsContainer.append(row);
    };
    const readRows = () => [...rowsContainer.children].map((row) => {
        const item = {};
        row.querySelectorAll('[data-field]').forEach((input) => { item[input.dataset.field] = input.value; });
        return item;
    });
    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        form.reset();
        rowsContainer.replaceChildren();
        appendRow();
        scanStatus.classList.add('hidden');
        saveStatus.classList.add('hidden');
        openButton.focus();
    };

    appendRow();
    openButton.addEventListener('click', () => {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        rowsContainer.querySelector('[data-field="item_name"]')?.focus();
    });
    document.getElementById('addProjectItemRowButton').addEventListener('click', () => appendRow());
    modal.querySelectorAll('[data-close-project-items-modal]').forEach((button) => button.addEventListener('click', close));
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
            const payload = new FormData();
            payload.append('file', file);
            const response = await fetch(container.dataset.itemScanEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: payload,
            });
            const result = await parseResponse(response);
            rowsContainer.replaceChildren();
            result.items.forEach((item) => appendRow(item));
            showMessage(scanStatus, result.reader === 'ocr'
                ? `OCR found ${result.items.length} item${result.items.length === 1 ? '' : 's'}. Review and edit the rows before saving.`
                : `OCR could not identify item names, so the AI reader found ${result.items.length} item${result.items.length === 1 ? '' : 's'}. Review and edit the rows before saving.`);
            rowsContainer.querySelector('[data-field="item_name"]')?.focus();
        } catch (error) {
            showMessage(scanStatus, error.message, true);
        } finally {
            scanButton.disabled = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        saveButton.disabled = true;
        showMessage(saveStatus, 'Saving items…');
        try {
            const response = await fetch(container.dataset.itemStoreEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({ items: readRows() }),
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
