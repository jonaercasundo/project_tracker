const MAX_DECIMAL = 999999999999999n;

function decimalUnits(value) {
    const text = String(value ?? '').trim();
    if (!/^\d{1,13}(?:\.\d{1,2})?$/.test(text)) return null;
    const [whole, fraction = ''] = text.split('.');
    const units = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
    return units <= MAX_DECIMAL ? units : null;
}

function decimalString(units) {
    return `${units / 100n}.${String(units % 100n).padStart(2, '0')}`;
}

function initializeBidding(form) {
    if (form.dataset.biddingInitialized) return;
    form.dataset.biddingInitialized = 'true';
    const requestStates = new WeakMap();
    const catalogStates = new WeakMap();
    const schoolTableStates = new WeakMap();
    let regionsPromise;
    const feedback = form.querySelector('[data-bidding-feedback]');
    const message = (text = '') => { if (feedback) feedback.textContent = text; };
    const allLots = () => [...form.querySelectorAll('[data-bidding-lot]')];
    form.addEventListener('input', event => {
        if (event.target.matches('[data-lot-number]')) {
            event.target.value = event.target.value.replace(/\D/g, '');
        }
    });

    function syncProjectCode(focus = false) {
        const select = form.querySelector('[data-project-code]');
        const container = form.querySelector('[data-project-code-other]');
        const input = container?.querySelector('input');
        if (!select || !container || !input) return;
        const isOther = select.value === 'Others';
        container.hidden = !isOther;
        input.disabled = !isOther;
        input.required = isOther;
        if (isOther && focus) input.focus();
    }

    function syncStatusSections() {
        const status = form.querySelector('[data-bidding-status]')?.value;
        if (!status) return;

        for (const section of form.querySelectorAll('[data-status-section]')) {
            const visibleStatuses = section.dataset.statusSection.split(',').map(value => value.trim());
            section.hidden = !visibleStatuses.includes(status);
            for (const input of section.querySelectorAll('[data-required-in-status]')) {
                input.required = input.dataset.requiredInStatus === status;
            }
            for (const input of section.querySelectorAll('[data-disabled-when-hidden]')) {
                input.disabled = section.hidden;
            }
        }

        for (const marker of form.querySelectorAll('[data-required-marker]')) {
            marker.hidden = marker.dataset.requiredMarker !== status;
        }

        for (const guidance of form.querySelectorAll('[data-status-guidance]')) {
            guidance.hidden = guidance.dataset.statusGuidance !== status;
        }
    }

    async function getJson(url, signal) {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Your session has expired. Sign in and reload this page.');
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'The lookup could not be loaded. Try again.');
        return data;
    }

    function initializeCounter(container) {
        if (!container.dataset.nextIndex) {
            const used = [...container.children].map(row => Number(row.dataset.entryIndex)).filter(Number.isInteger);
            container.dataset.nextIndex = String(used.length ? Math.max(...used) + 1 : 0);
        }
    }

    function nextIndex(container) {
        initializeCounter(container);
        const index = Number(container.dataset.nextIndex);
        container.dataset.nextIndex = String(index + 1);
        return index;
    }

    function appendEntry(type, container) {
        const maximum = { lot: 20, address: 20, stage: 20, item: 100 }[type];
        if (container.children.length >= maximum) {
            message(`This section supports at most ${maximum} ${type === 'stage' ? 'key stages' : `${type}s`}.`);
            return null;
        }
        const template = form.querySelector(`[data-bidding-template="${type}"]`);
        if (!template) return null;
        const index = nextIndex(container);
        const prefix = `${container.dataset.namePrefix}[${index}]`;
        const dot = prefix.replaceAll('[', '.').replaceAll(']', '');
        const uid = prefix.replace(/[^a-zA-Z0-9_-]/g, '-');
        const html = template.innerHTML.replaceAll('__INDEX__', String(index)).replaceAll('__PREFIX__', prefix).replaceAll('__DOT__', dot).replaceAll('__UID__', uid);
        const holder = document.createElement('template');
        holder.innerHTML = html.trim();
        const entry = holder.content.firstElementChild;
        container.append(entry);
        entry.querySelectorAll('[data-collection]').forEach(initializeCounter);
        if (type === 'lot') {
            const used = new Set(allLots().filter(lot => lot !== entry).map(lot => lot.querySelector('[data-lot-number]')?.value));
            let number = index + 1;
            while (used.has(String(number))) number++;
            entry.querySelector('[data-lot-number]').value = String(number);
            initializeSchoolTable(entry);
            restoreLocations(entry);
        }
        entry.querySelector('input:not([type="hidden"]), textarea, select')?.focus();
        message();
        recalculate();
        return entry;
    }

    function recalculateRow(row) {
        const quantity = row.querySelector('[data-item-quantity]');
        const cost = row.querySelector('[data-item-cost]');
        const total = row.querySelector('[data-item-total]');
        const priceMessage = row.querySelector('[data-item-price-message]');
        const quantityUnits = decimalUnits(quantity.value);
        const costUnits = decimalUnits(cost.value);
        const legacy = row.dataset.legacy === 'true';
        const quantityUnchanged = quantity.value === '' && row.dataset.originalQuantity === '' || quantityUnits !== null && quantityUnits === decimalUnits(row.dataset.originalQuantity);
        const costUnchanged = cost.value === '' && row.dataset.originalCost === '' || costUnits !== null && costUnits === decimalUnits(row.dataset.originalCost);
        quantity.setCustomValidity('');
        cost.setCustomValidity('');
        quantity.required = !legacy;
        cost.required = !legacy;
        const missingLegacyPrice = legacy && (row.dataset.originalQuantity === '' || row.dataset.originalCost === '');
        if (missingLegacyPrice && quantityUnchanged && costUnchanged) {
            const original = decimalUnits(row.dataset.originalTotal);
            total.value = original === null ? '' : decimalString(original);
            priceMessage.textContent = row.dataset.originalQuantity === '' && row.dataset.originalCost === '' ? 'Quantity and unit cost not provided; existing amount retained.' : row.dataset.originalQuantity === '' ? 'Quantity not provided; existing amount retained.' : 'Unit cost not provided; existing amount retained.';
            return original;
        }
        if (legacy) {
            quantity.required = true;
            cost.required = true;
            if (quantityUnits === null || costUnits === null) {
                if (quantityUnits === null) quantity.setCustomValidity('Enter a quantity before changing this existing pricing.');
                if (costUnits === null) cost.setCustomValidity('Enter a unit cost before changing this existing pricing.');
                priceMessage.textContent = 'Enter both quantity and unit cost to change the existing pricing.';
                total.value = '';
                return null;
            }
        }
        priceMessage.textContent = '';
        if (quantityUnits === null || costUnits === null) {
            total.value = '';
            return null;
        }
        const amount = (quantityUnits * costUnits + 50n) / 100n;
        if (amount > MAX_DECIMAL) {
            cost.setCustomValidity('The calculated amount exceeds the supported limit. Reduce the quantity or unit cost.');
            priceMessage.textContent = 'Calculated amount exceeds the supported limit.';
            total.value = '';
            return null;
        }
        total.value = decimalString(amount);
        return amount;
    }

    function recalculate() {
        for (const lot of allLots()) {
            for (const row of lot.querySelectorAll('[data-bidding-item]')) recalculateRow(row);
        }
        const empty = form.querySelector('[data-bidding-empty-lots]');
        if (empty) empty.hidden = allLots().length > 0;
    }

    const locationSelect = (lot, level) => lot.querySelector(`[data-location="${level}"]`);
    const locationLabel = level => level === 'city' ? 'city / municipality' : level;
    function syncLocationValue(select) {
        const mirror = select.closest('[data-bidding-lot]').querySelector(`[data-location-value="${select.dataset.location}"]`);
        if (!mirror) return;
        mirror.value = select.value;
        mirror.disabled = !select.disabled;
    }
    function resetSelect(select, level, disabled = true) {
        select.replaceChildren(new Option(`Select ${locationLabel(level)}`, ''));
        select.disabled = disabled;
        select.dataset.selected = '';
        syncLocationValue(select);
    }
    function populate(select, data, level, selected = '') {
        select.replaceChildren(new Option(`Select ${locationLabel(level)}`, ''));
        for (const entry of data) select.add(new Option(entry.name, entry.code));
        if (selected && !data.some(entry => String(entry.code) === selected)) select.add(new Option(`${selected} (previous selection)`, selected));
        select.value = selected;
        select.disabled = false;
        select.dataset.selected = selected;
        syncLocationValue(select);
    }
    function locationMessage(lot, text = '') {
        const box = lot.querySelector('[data-location-message]');
        box.querySelector('span').textContent = text;
        box.querySelector('button').hidden = !text;
    }
    function cancelLocations(lot) {
        requestStates.get(lot)?.abort();
        const controller = new AbortController();
        requestStates.set(lot, controller);
        locationMessage(lot);
        return controller;
    }
    function regions() {
        regionsPromise ??= getJson(form.dataset.regionsUrl).catch(error => { regionsPromise = undefined; throw error; });
        return regionsPromise;
    }
    async function loadChild(lot, level, parameter, value, controller, selected = '') {
        const select = locationSelect(lot, level);
        select.replaceChildren(new Option('Loading...', ''));
        if (selected) select.add(new Option(`${selected} (saved selection)`, selected, true, true));
        select.disabled = !selected;
        syncLocationValue(select);
        const endpoint = { province: form.dataset.provincesUrl, city: form.dataset.citiesUrl, barangay: form.dataset.barangaysUrl }[level];
        const url = new URL(endpoint, window.location.href);
        url.searchParams.set(parameter, value);
        const data = await getJson(url, controller.signal);
        if (controller.signal.aborted || requestStates.get(lot) !== controller) return null;
        populate(select, data, level, selected);
        return data;
    }
    function showLocationError(lot, controller, error) {
        if (error.name !== 'AbortError' && requestStates.get(lot) === controller) locationMessage(lot, error.message);
    }
    async function restoreLocations(lot) {
        if (!locationSelect(lot, 'region')) return;
        const saved = Object.fromEntries(['region', 'province', 'city', 'barangay'].map(level => [level, locationSelect(lot, level).dataset.selected || locationSelect(lot, level).value]));
        const controller = cancelLocations(lot);
        try {
            const data = await regions();
            if (controller.signal.aborted) return;
            populate(locationSelect(lot, 'region'), data, 'region', saved.region);
            if (!saved.region) return;
            const provinces = await loadChild(lot, 'province', 'region', saved.region, controller, saved.province);
            if (provinces === null) return;
            if (!provinces.length) {
                resetSelect(locationSelect(lot, 'province'), 'province');
                await loadChild(lot, 'city', 'region', saved.region, controller, saved.city);
            } else if (saved.province) {
                await loadChild(lot, 'city', 'province', saved.province, controller, saved.city);
            }
            if (saved.city) await loadChild(lot, 'barangay', 'city', saved.city, controller, saved.barangay);
        } catch (error) { showLocationError(lot, controller, error); }
    }
    async function changeLocation(select) {
        const lot = select.closest('[data-bidding-lot]');
        const level = select.dataset.location;
        const levels = ['region', 'province', 'city', 'barangay'];
        const controller = cancelLocations(lot);
        select.dataset.selected = select.value;
        syncLocationValue(select);
        for (const child of levels.slice(levels.indexOf(level) + 1)) resetSelect(locationSelect(lot, child), child);
        if (!select.value || level === 'barangay') return;
        try {
            if (level === 'region') {
                const data = await loadChild(lot, 'province', 'region', select.value, controller);
                if (data !== null && !data.length) {
                    resetSelect(locationSelect(lot, 'province'), 'province');
                    await loadChild(lot, 'city', 'region', select.value, controller);
                }
            } else if (level === 'province') await loadChild(lot, 'city', 'province', select.value, controller);
            else if (level === 'city') await loadChild(lot, 'barangay', 'city', select.value, controller);
        } catch (error) { showLocationError(lot, controller, error); }
    }

    async function searchCatalog(input) {
        const row = input.closest('[data-bidding-item]');
        const previous = catalogStates.get(row);
        previous?.controller?.abort();
        const controller = new AbortController();
        catalogStates.set(row, { controller });
        const status = row.querySelector('[data-catalog-message]');
        status.textContent = 'Searching catalog...';
        try {
            const url = new URL(form.dataset.catalogUrl, window.location.href);
            url.searchParams.set('q', input.value.trim());
            const data = await getJson(url, controller.signal);
            if (controller.signal.aborted || catalogStates.get(row)?.controller !== controller) return;
            const select = row.querySelector('[data-catalog-item]');
            const current = select.selectedOptions[0]?.value ? select.selectedOptions[0].cloneNode(true) : null;
            const placeholder = select.options[0]?.textContent || (row.dataset.legacy === 'true' ? 'Keep saved item' : 'Select catalog item');
            select.replaceChildren(new Option(placeholder, ''));
            for (const item of data.items) {
                const option = new Option(item.item_name, item.id);
                option.dataset.description = item.description || item.item_name;
                option.dataset.unit = item.unit || '';
                option.dataset.price = item.price ?? '';
                select.add(option);
            }
            if (current) {
                if (![...select.options].some(option => option.value === current.value)) select.add(current);
                select.value = current.value;
            }
            status.textContent = data.has_more ? 'More results available. Refine your search.' : `${data.items.length} catalog results.`;
        } catch (error) { if (error.name !== 'AbortError') status.textContent = error.message; }
    }

    async function scanSchoolList(button) {
        const lot = button.closest('[data-bidding-lot]');
        const fileInput = lot.querySelector('[data-school-list-file]');
        const status = lot.querySelector('[data-school-scan-message]');
        const file = fileInput.files[0];
        if (!file) {
            status.textContent = 'Choose a PDF school list first.';
            return;
        }

        const endpoint = lot.dataset.schoolScanEndpoint;
        const projectId = lot.dataset.projectId;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || form.querySelector('[name="_token"]')?.value || '';
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken };
        const readResponse = async response => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'The school list could not be read. Try again.');
            }
            return data;
        };

        button.disabled = fileInput.disabled = true;
        status.textContent = 'Starting the school-list reader…';
        try {
            const beginResponse = await fetch(endpoint, {
                method: 'POST',
                headers: { ...headers, 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'begin', ...(projectId ? { project_id: projectId } : {}) }),
                credentials: 'same-origin',
            });
            const draft = await readResponse(beginResponse);
            const upload = new FormData();
            upload.append('action', 'scan');
            upload.append('token', draft.token);
            upload.append('file', file);
            if (projectId) upload.append('project_id', projectId);
            status.textContent = 'Reading the PDF with OCR…';
            const response = await fetch(endpoint, { method: 'POST', headers, body: upload, credentials: 'same-origin' });
            const result = await readResponse(response);
            await addSchoolIds(lot, result.ids);
            fileInput.value = '';
            lot.querySelector('[data-school-file-name]').textContent = '';
            button.hidden = true;
            status.textContent = `${result.reader === 'ocr' ? 'OCR' : 'AI'} found ${result.ids.length} School IDs. Review the list before saving.`;
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = fileInput.disabled = false;
        }
    }

    function schoolIds(lot) {
        const state = schoolTableStates.get(lot);
        return state?.rows.map(row => row.schoolId) ?? [];
    }

    function syncSchoolIds(lot) {
        lot.querySelector('[data-school-ids]').value = schoolIds(lot).join('\n');
    }

    function initializeSchoolTable(lot) {
        if (schoolTableStates.has(lot)) return;
        const rows = [...lot.querySelectorAll('[data-school-row]')].map(row => ({
            schoolId: row.dataset.schoolId || '',
            schoolName: row.dataset.schoolName || '',
        })).filter(row => row.schoolId);
        if (rows.length === 0) {
            const ids = lot.querySelector('[data-school-ids]')?.value || '';
            for (const schoolId of ids.split(/[\s,;]+/).filter(Boolean)) {
                if (!rows.some(row => row.schoolId === schoolId)) rows.push({ schoolId, schoolName: '' });
            }
        }
        const linkedRows = JSON.parse(lot.querySelector('[data-school-table]').dataset.linkedSchools || '[]').map(row => ({
            schoolId: row.school_id,
            schoolName: row.school_name,
            source: row.source,
        }));
        schoolTableStates.set(lot, { rows, linkedRows, page: 1, editing: null });
        renderSchoolTable(lot);
    }

    function renderSchoolTable(lot) {
        const state = schoolTableStates.get(lot);
        const body = lot.querySelector('[data-school-table-body]');
        const query = lot.querySelector('[data-school-search]').value.trim().toLocaleLowerCase();
        const manualIds = new Set(schoolIds(lot));
        const rows = [...state.rows, ...state.linkedRows.filter(row => !manualIds.has(row.schoolId))];
        const filteredRows = rows.filter(row => `${row.schoolId} ${row.schoolName}`.toLocaleLowerCase().includes(query));
        const pageSize = 5;
        const pageCount = Math.max(1, Math.ceil(filteredRows.length / pageSize));
        state.page = Math.min(state.page, pageCount);
        const pageRows = filteredRows.slice((state.page - 1) * pageSize, state.page * pageSize);
        body.replaceChildren();
        for (const row of pageRows) {
            const tr = document.createElement('tr');
            tr.className = 'divide-y divide-slate-100';
            const idCell = document.createElement('td');
            idCell.className = 'px-4 py-3 font-medium text-slate-800';
            idCell.textContent = row.schoolId;
            const nameCell = document.createElement('td');
            nameCell.className = 'px-4 py-3 text-slate-600';
            nameCell.textContent = row.schoolName || 'Name not found in School Master';
            const actionCell = document.createElement('td');
            actionCell.className = 'px-4 py-3 text-right';
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.dataset.schoolAction = 'edit-row';
            edit.dataset.schoolId = row.schoolId;
            edit.className = 'rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50';
            edit.textContent = 'Edit';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.dataset.schoolAction = 'remove-row';
            remove.dataset.schoolId = row.schoolId;
            remove.className = 'rounded-md px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50';
            remove.textContent = 'Remove';
            if (row.source) {
                const editSchool = document.createElement('a');
                editSchool.href = lot.querySelector('[data-school-table]').dataset.schoolEditUrlTemplate
                    .replace('__SCHOOL_ID__', encodeURIComponent(row.schoolId));
                editSchool.className = 'rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50';
                editSchool.textContent = 'Edit';
                editSchool.setAttribute('aria-label', `Edit ${row.schoolName || `School ID ${row.schoolId}`} in School Master`);
                actionCell.append(editSchool);
            } else {
                actionCell.append(edit, remove);
            }
            tr.append(idCell, nameCell, actionCell);
            body.append(tr);
        }
        const empty = lot.querySelector('[data-school-empty]');
        empty.hidden = rows.length > 0;
        const pagination = lot.querySelector('[data-school-pagination]');
        pagination.hidden = filteredRows.length <= pageSize;
        lot.querySelector('[data-school-page-status]').textContent = filteredRows.length ? `Showing ${(state.page - 1) * pageSize + 1}–${Math.min(state.page * pageSize, filteredRows.length)} of ${filteredRows.length}` : 'No matching schools';
        lot.querySelector('[data-school-action="page-prev"]').disabled = state.page <= 1;
        lot.querySelector('[data-school-action="page-next"]').disabled = state.page >= pageCount;
        syncSchoolIds(lot);
    }

    async function fetchSchoolNames(lot, ids) {
        if (!ids.length) return new Map();
        const schools = new Map();
        for (let offset = 0; offset < ids.length; offset += 50) {
            const url = new URL(lot.dataset.schoolSearchEndpoint, window.location.origin);
            if (lot.dataset.projectId) url.searchParams.set('project_id', lot.dataset.projectId);
            ids.slice(offset, offset + 50).forEach(id => url.searchParams.append('ids[]', id));
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'School names could not be loaded.');
            for (const school of data.data || []) schools.set(String(school.school_id), school.school_name || '');
        }
        return schools;
    }

    async function addSchoolIds(lot, rawIds) {
        initializeSchoolTable(lot);
        const state = schoolTableStates.get(lot);
        const ids = [...new Set(rawIds.map(id => String(id).trim()).filter(Boolean))];
        const newIds = ids.filter(id => !state.rows.some(row => row.schoolId === id));
        if (newIds.length > 500 - state.rows.length) throw new Error('A lot may contain at most 500 School IDs.');
        let names = new Map();
        try {
            names = await fetchSchoolNames(lot, ids);
        } catch (error) {
            lot.querySelector('[data-school-scan-message]').textContent = error.message;
        }
        for (const schoolId of ids) {
            const existing = state.rows.find(row => row.schoolId === schoolId);
            if (existing) {
                if (names.has(schoolId)) existing.schoolName = names.get(schoolId);
            } else if (state.rows.length < 500) {
                state.rows.push({ schoolId, schoolName: names.get(schoolId) || '' });
            }
        }
        state.page = Math.max(1, Math.ceil(state.rows.length / 5));
        renderSchoolTable(lot);
    }

    form.addEventListener('click', async event => {
        const button = event.target.closest('[data-school-action]');
        if (!button || !form.contains(button)) return;
        const lot = button.closest('[data-bidding-lot]');
        if (!lot) return;
        initializeSchoolTable(lot);
        const state = schoolTableStates.get(lot);
        const action = button.dataset.schoolAction;
        if (action === 'bulk-open') {
            const panel = lot.querySelector('[data-school-bulk-panel]');
            panel.hidden = !panel.hidden;
            if (!panel.hidden) {
                lot.querySelector('[data-school-bulk-input]').value = '';
                lot.querySelector('[data-school-bulk-input]').focus();
            }
        } else if (action === 'bulk-cancel') {
            lot.querySelector('[data-school-bulk-panel]').hidden = true;
        } else if (action === 'bulk-save') {
            const ids = (lot.querySelector('[data-school-bulk-input]').value.match(/[^\s,;]+/g) || []);
            if (ids.length > 500) {
                lot.querySelector('[data-school-scan-message]').textContent = 'Enter no more than 500 School IDs for this lot.';
                return;
            }
            try {
                await addSchoolIds(lot, ids);
                lot.querySelector('[data-school-bulk-panel]').hidden = true;
                lot.querySelector('[data-school-scan-message]').textContent = `${ids.length} School IDs added to this lot.`;
            } catch (error) {
                lot.querySelector('[data-school-scan-message]').textContent = error.message;
            }
        } else if (action === 'upload-open') {
            lot.querySelector('[data-school-list-file]').click();
        } else if (action === 'edit-row') {
            const row = state.rows.find(item => item.schoolId === button.dataset.schoolId);
            if (!row) return;
            state.editing = row.schoolId;
            const panel = lot.querySelector('[data-school-edit-panel]');
            panel.hidden = false;
            panel.querySelector('[data-school-edit-id]').value = row.schoolId;
            panel.querySelector('[data-school-edit-id]').focus();
        } else if (action === 'edit-cancel') {
            state.editing = null;
            lot.querySelector('[data-school-edit-panel]').hidden = true;
        } else if (action === 'edit-save') {
            const input = lot.querySelector('[data-school-edit-id]');
            const schoolId = input.value.trim();
            if (!schoolId || state.rows.some(row => row.schoolId === schoolId && row.schoolId !== state.editing)) {
                input.setCustomValidity(schoolId ? 'This School ID is already in the lot.' : 'Enter a School ID.');
                input.reportValidity();
                return;
            }
            input.setCustomValidity('');
            const row = state.rows.find(item => item.schoolId === state.editing);
            if (row) {
                try {
                    const names = await fetchSchoolNames(lot, [schoolId]);
                    if (!names.has(schoolId)) {
                        lot.querySelector('[data-school-scan-message]').textContent = `School ID ${schoolId} was not found in School Master. Check the ID and search again.`;
                        return;
                    }
                    row.schoolId = schoolId;
                    row.schoolName = names.get(schoolId) || '';
                } catch (error) {
                    lot.querySelector('[data-school-scan-message]').textContent = error.message;
                    return;
                }
            }
            state.editing = null;
            lot.querySelector('[data-school-edit-panel]').hidden = true;
            lot.querySelector('[data-school-scan-message]').textContent = `School ID ${schoolId} found and updated.`;
            renderSchoolTable(lot);
        } else if (action === 'remove-row') {
            state.rows = state.rows.filter(row => row.schoolId !== button.dataset.schoolId);
            renderSchoolTable(lot);
        } else if (action === 'page-prev' || action === 'page-next') {
            state.page += action === 'page-prev' ? -1 : 1;
            renderSchoolTable(lot);
        }
    });

    form.addEventListener('input', event => {
        if (event.target.matches('[data-school-search]')) {
            const lot = event.target.closest('[data-bidding-lot]');
            const state = schoolTableStates.get(lot);
            if (state) {
                state.page = 1;
                renderSchoolTable(lot);
            }
        }
    });

    form.addEventListener('change', event => {
        if (event.target.matches('[data-school-list-file]')) {
            const lot = event.target.closest('[data-bidding-lot]');
            const button = lot.querySelector('[data-bidding-action="scan-school-list"]');
            button.hidden = !event.target.files.length;
            lot.querySelector('[data-school-file-name]').textContent = event.target.files[0]?.name || '';
        }
    });

    form.addEventListener('click', async event => {
        const button = event.target.closest('[data-bidding-action]');
        if (!button || !form.contains(button)) return;
        const action = button.dataset.biddingAction;
        if (action === 'add-lot') appendEntry('lot', form.querySelector('[data-bidding-lots]'));
        else if (action === 'scan-school-list') await scanSchoolList(button);
        else if (action === 'add-address') appendEntry('address', button.closest('[data-bidding-lot]').querySelector('[data-bidding-addresses]'));
        else if (action === 'add-stage') appendEntry('stage', button.closest('[data-bidding-address]').querySelector('[data-bidding-stages]'));
        else if (action === 'add-item') appendEntry('item', button.closest('[data-bidding-stage]').querySelector('[data-bidding-items]'));
        else if (action === 'retry-locations') restoreLocations(button.closest('[data-bidding-lot]'));
        else if (action.startsWith('remove-')) {
            const type = action.slice(7);
            const entry = button.closest(`[data-bidding-${type}]`);
            const saved = [...entry.querySelectorAll('input[type="hidden"]')].some(input => input.name.endsWith('[id]'));
            if (saved && !window.confirm(`Remove this ${type === 'stage' ? 'key stage' : type} and its contents when you save?`)) return;
            if (type === 'lot') requestStates.get(entry)?.abort();
            if (type === 'item') {
                clearTimeout(catalogStates.get(entry)?.timer);
                catalogStates.get(entry)?.controller?.abort();
            }
            for (const row of entry.querySelectorAll('[data-bidding-item]')) {
                clearTimeout(catalogStates.get(row)?.timer);
                catalogStates.get(row)?.controller?.abort();
            }
            entry.remove();
            recalculate();
            message();
        }
    });
    form.addEventListener('change', event => {
        const target = event.target;
        if (target.matches('[data-project-code]')) syncProjectCode(true);
        if (target.matches('[data-bidding-status]')) syncStatusSections();
        if (target.matches('[data-location]')) changeLocation(target);
        if (target.matches('[data-catalog-item]')) {
            const option = target.selectedOptions[0];
            if (!option?.value) return;
            const row = target.closest('[data-bidding-item]');
            row.querySelector('[data-item-description]').value = option.dataset.description || option.textContent;
            row.querySelector('[data-item-unit]').value = option.dataset.unit || '';
            row.querySelector('[data-item-cost]').value = option.dataset.price || '';
            recalculate();
        }
    });
    form.addEventListener('input', event => {
        if (event.target.matches('[data-item-quantity], [data-item-cost]')) recalculate();
        if (event.target.matches('[data-catalog-search]')) {
            const row = event.target.closest('[data-bidding-item]');
            const previous = catalogStates.get(row);
            clearTimeout(previous?.timer);
            previous?.controller?.abort();
            catalogStates.set(row, { timer: setTimeout(() => searchCatalog(event.target), 250) });
        }
    });
    form.addEventListener('submit', () => {
        form.querySelector('[data-bidding-save]').disabled = true;
        form.querySelector('[data-bidding-save-status]').textContent = 'Saving bidding document...';
    });
    window.addEventListener('pageshow', () => {
        syncProjectCode();
        syncStatusSections();
        const save = form.querySelector('[data-bidding-save]');
        if (save) save.disabled = false;
        const status = form.querySelector('[data-bidding-save-status]');
        if (status) status.textContent = '';
    });
    syncProjectCode();
    syncStatusSections();
    allLots().forEach(initializeSchoolTable);
    form.querySelectorAll('[data-location]').forEach(syncLocationValue);
    form.querySelectorAll('[data-collection]').forEach(initializeCounter);
    recalculate();
    for (const lot of allLots()) restoreLocations(lot);
    form.querySelector('[data-bidding-errors]')?.focus();
}

function initializeBiddingForms() {
    document.querySelectorAll('[data-bidding-form]').forEach(initializeBidding);
    initializeSchoolDisplayTables();
}

function initializeSchoolDisplayTables() {
    for (const table of document.querySelectorAll('[data-school-display-table]')) {
        if (table.dataset.initialized) continue;
        table.dataset.initialized = 'true';
        let schools;
        try {
            schools = JSON.parse(table.querySelector('[data-school-display-rows]')?.textContent || '[]');
        } catch {
            schools = [];
        }
        let page = 1;
        const pageSize = 5;
        const search = table.querySelector('[data-school-display-search]');
        const body = table.querySelector('[data-school-display-body]');
        const pagination = table.querySelector('[data-school-display-pagination]');
        const pageLabel = table.querySelector('[data-school-display-page]');
        const previous = table.querySelector('[data-school-display-action="prev"]');
        const next = table.querySelector('[data-school-display-action="next"]');

        const render = () => {
            const query = search.value.trim().toLocaleLowerCase();
            const filteredSchools = schools.filter(school => `${school.school_id || ''} ${school.school_name || ''}`.toLocaleLowerCase().includes(query));
            const pageCount = Math.max(1, Math.ceil(filteredSchools.length / pageSize));
            page = Math.min(page, pageCount);
            const visibleSchools = filteredSchools.slice((page - 1) * pageSize, page * pageSize);
            body.replaceChildren();
            for (const school of visibleSchools) {
                const row = document.createElement('tr');
                const lotCell = document.createElement('td');
                lotCell.className = 'px-4 py-3';
                lotCell.textContent = table.dataset.lotLabel;
                const idCell = document.createElement('td');
                idCell.className = 'px-4 py-3 font-medium text-slate-800';
                idCell.textContent = school.school_id || '';
                const nameCell = document.createElement('td');
                nameCell.className = 'px-4 py-3 text-slate-600';
                nameCell.textContent = school.school_name || 'Name not found in School Master';
                row.append(lotCell, idCell, nameCell);
                body.append(row);
            }
            pagination.hidden = filteredSchools.length <= pageSize;
            pageLabel.textContent = filteredSchools.length ? `Showing ${(page - 1) * pageSize + 1}–${Math.min(page * pageSize, filteredSchools.length)} of ${filteredSchools.length}` : (schools.length ? 'No matching schools' : 'No schools assigned');
            previous.disabled = page <= 1;
            next.disabled = page >= pageCount;
        };

        search.addEventListener('input', () => {
            page = 1;
            render();
        });
        table.addEventListener('click', event => {
            const button = event.target.closest('[data-school-display-action]');
            if (!button) return;
            page += button.dataset.schoolDisplayAction === 'prev' ? -1 : 1;
            render();
        });
        render();
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeBiddingForms);
else initializeBiddingForms();
