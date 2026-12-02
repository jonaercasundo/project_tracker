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
                <div class="block text-xs font-semibold text-slate-600 lg:col-span-2">
                    <label for="project-item-name-${index}">Item name <span class="text-red-600">*</span></label>
                    <div class="relative mt-1" data-item-combobox>
                        <input id="project-item-name-${index}" required maxlength="255" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="project-item-options-${index}" autocomplete="off" placeholder="Search the item catalog or enter a new name" data-field="item_name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 pr-10 text-sm font-normal text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-4 focus:ring-blue-500/10">
                        <button type="button" data-toggle-item-options aria-label="Show item catalog suggestions" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-xl text-slate-400 transition hover:text-blue-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-500">
                            <svg class="h-4 w-4 transition-transform" data-item-chevron fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div id="project-item-options-${index}" data-item-suggestions role="listbox" class="absolute left-0 right-0 top-full z-30 mt-2 hidden max-h-64 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10"></div>
                    </div>
                </div>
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
        setupItemCombobox(row);
    };
    const setupItemCombobox = (row) => {
        const input = row.querySelector('[data-field="item_name"]');
        const listbox = row.querySelector('[data-item-suggestions]');
        const toggle = row.querySelector('[data-toggle-item-options]');
        const chevron = row.querySelector('[data-item-chevron]');
        let activeIndex = -1;
        let requestNumber = 0;
        let searchTimer;
        let suggestions = [];

        const closeList = () => {
            listbox.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            chevron.classList.remove('rotate-180');
            activeIndex = -1;
        };
        const choose = (item) => {
            input.value = item.item_name ?? '';
            row.querySelector('[data-field="item_type"]').value = item.item_type ?? '';
            row.querySelector('[data-field="description"]').value = item.description ?? '';
            row.querySelector('[data-field="unit"]').value = item.unit ?? '';
            row.querySelector('[data-field="price"]').value = item.price ?? '';
            row.querySelector('[data-field="supplier_price"]').value = item.supplier_price ?? '';
            closeList();
            input.focus();
        };
        const render = (items, currentRequest) => {
            if (currentRequest !== requestNumber) return;
            suggestions = items;
            listbox.replaceChildren();
            if (items.length === 0) {
                const emptyMessage = document.createElement('p');
                emptyMessage.className = 'px-3 py-2.5 text-xs text-slate-500';
                emptyMessage.textContent = input.value.trim() ? 'No catalog match. Keep typing to add this as a new item.' : 'No active catalog items found.';
                listbox.append(emptyMessage);
            } else {
                items.forEach((item, index) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.role = 'option';
                    option.id = `${input.id}-option-${index}`;
                    option.dataset.optionIndex = String(index);
                    option.setAttribute('aria-selected', 'false');
                    option.className = 'flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left transition hover:bg-blue-50 focus:bg-blue-50 focus:outline-none';
                    const details = document.createElement('span');
                    details.className = 'min-w-0';
                    const name = document.createElement('span');
                    name.className = 'block truncate text-sm font-semibold text-slate-800';
                    name.textContent = item.item_name;
                    details.append(name);
                    const meta = [item.item_id, item.unit].filter(Boolean).join(' · ');
                    if (meta) {
                        const subtext = document.createElement('span');
                        subtext.className = 'mt-0.5 block truncate text-xs text-slate-500';
                        subtext.textContent = meta;
                        details.append(subtext);
                    }
                    const price = document.createElement('span');
                    price.className = 'shrink-0 text-xs font-semibold text-slate-600';
                    price.textContent = item.price ? `₱${Number(item.price).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '';
                    option.append(details, price);
                    option.addEventListener('pointerdown', (event) => event.preventDefault());
                    option.addEventListener('click', () => choose(item));
                    listbox.append(option);
                });
            }
            listbox.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
            chevron.classList.add('rotate-180');
        };
        const load = async () => {
            const currentRequest = ++requestNumber;
            const url = new URL(container.dataset.itemOptionsEndpoint, window.location.origin);
            if (input.value.trim()) url.searchParams.set('q', input.value.trim());
            try {
                const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const result = await parseResponse(response);
                render(result.options ?? [], currentRequest);
            } catch {
                render([], currentRequest);
            }
        };
        const highlight = (index) => {
            activeIndex = index;
            listbox.querySelectorAll('[data-option-index]').forEach((option, optionIndex) => {
                const active = optionIndex === activeIndex;
                option.classList.toggle('bg-blue-50', active);
                option.setAttribute('aria-selected', String(active));
            });
            const activeOption = listbox.querySelector(`[data-option-index="${activeIndex}"]`);
            input.setAttribute('aria-activedescendant', activeOption?.id ?? '');
            activeOption?.scrollIntoView({ block: 'nearest' });
        };

        input.addEventListener('focus', load);
        input.addEventListener('blur', () => window.setTimeout(closeList, 120));
        input.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(load, 180);
        });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' && !listbox.classList.contains('hidden')) {
                event.preventDefault();
                highlight(Math.min(activeIndex + 1, suggestions.length - 1));
            } else if (event.key === 'ArrowUp' && !listbox.classList.contains('hidden')) {
                event.preventDefault();
                highlight(Math.max(activeIndex - 1, 0));
            } else if (event.key === 'Enter' && activeIndex >= 0 && suggestions[activeIndex]) {
                event.preventDefault();
                choose(suggestions[activeIndex]);
            } else if (event.key === 'Escape') {
                closeList();
            }
        });
        toggle.addEventListener('click', () => {
            if (listbox.classList.contains('hidden')) {
                input.focus();
                load();
            } else {
                closeList();
            }
        });
        toggle.addEventListener('pointerdown', (event) => event.preventDefault());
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
