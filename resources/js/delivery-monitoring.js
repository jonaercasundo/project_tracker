const monitoring = document.getElementById('delivery-monitoring');

if (monitoring) {
    const syncBillingDialog = document.getElementById('sync-billing-dialog');
    const syncBillingForm = document.getElementById('sync-billing-confirmation');
    const syncSpreadsheetDialog = document.getElementById('sync-spreadsheet-dialog');
    const syncSpreadsheetForm = document.getElementById('sync-spreadsheet-form');
    const spreadsheetSchoolIdInput = document.getElementById('spreadsheet-school-id');
    const spreadsheetSchoolFields = document.getElementById('spreadsheet-school-fields');
    const spreadsheetSchoolRowCount = document.getElementById('spreadsheet-school-row-count');
    const spreadsheetModalFeedback = syncSpreadsheetForm.querySelector('[data-spreadsheet-modal-feedback]');
    const spreadsheetSubmitButton = syncSpreadsheetForm.querySelector('[data-submit-spreadsheet]');
    const spreadsheetDryRun = document.getElementById('spreadsheet-dry-run');
    let pendingSyncBillingButton;
    let pendingSyncSpreadsheetButton;
    const form = document.getElementById('monitoring-filters');
    const region = form.elements.region;
    const division = form.elements.division;
    const municipality = form.elements.municipality;
    const apply = document.getElementById('monitoring-apply');
    const error = document.getElementById('monitoring-error');
    const loadingStatus = document.getElementById('monitoring-loading-status');
    const loadingProgress = document.getElementById('monitoring-loading-progress');
    const loadingProgressBar = document.getElementById('monitoring-loading-progress-bar');
    const retry = document.getElementById('monitoring-retry');
    const table = document.getElementById('monitoring-table');
    const reports = new Map();
    let lastReportUrl;
    let lastReportUpdatesHistory = false;
    let currentReportKey;
    let displayedReportKey;
    let currentRequest;
    let locationRequest;
    const lotBillingRequests = new Map();
    const returnRequests = new Map();
    const projectBillingPanels = new Map();

    function setLoadingProgress(value, isError = false) {
        const progress = Math.max(0, Math.min(100, value));
        loadingProgress.hidden = false;
        loadingProgress.classList.toggle('is-error', isError);
        loadingProgress.setAttribute('aria-valuenow', String(progress));
        loadingProgressBar.style.width = `${progress}%`;
    }

    async function loadLotBilling(panel) {
        lotBillingRequests.get(panel)?.abort();
        const request = new AbortController();
        lotBillingRequests.set(panel, request);
        panel.dataset.loaded = '';
        panel.setAttribute('aria-busy', 'true');
        panel.textContent = 'Loading Billing by Lot...';
        try {
            const response = await fetch(panel.dataset.endpoint, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: request.signal,
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Your session has expired. Sign in again to load lot billing.');
            }
            const result = await response.json();
            if (!response.ok) {
                throw new Error(Object.values(result.errors ?? {}).flat()[0] ?? 'Lot billing could not be loaded. Expand details again to retry.');
            }
            panel.innerHTML = result.html || '<p class="text-sm text-slate-500">No lot billing records are available.</p>';
            panel.dataset.loaded = 'true';
        } catch (exception) {
            if (exception.name !== 'AbortError') {
                panel.textContent = exception.message;
            }
        } finally {
            if (lotBillingRequests.get(panel) === request) {
                lotBillingRequests.delete(panel);
                panel.removeAttribute('aria-busy');
            }
        }
    }

    async function loadReturns(panel) {
        returnRequests.get(panel)?.abort();
        const request = new AbortController();
        returnRequests.set(panel, request);
        panel.setAttribute('aria-busy', 'true');
        panel.textContent = 'Loading return monitoring...';
        try {
            const filters = panel.dataset.filters ?? '';
            const response = await fetch(`${panel.dataset.endpoint}${filters ? `?${filters}` : ''}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: request.signal,
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(Object.values(result.errors ?? {}).flat()[0] ?? 'Return monitoring could not be loaded.');
            }
            panel.innerHTML = result.html;
            panel.dataset.loaded = 'true';
            initializeReturnPanel(panel);
            const filter = panel.querySelector('[data-return-filter]');
            for (const [name, value] of new URLSearchParams(panel.dataset.filters ?? '')) {
                if (filter.elements[name]) filter.elements[name].value = value;
            }
        } catch (exception) {
            if (exception.name !== 'AbortError') panel.textContent = exception.message;
        } finally {
            if (returnRequests.get(panel) === request) {
                returnRequests.delete(panel);
                panel.removeAttribute('aria-busy');
            }
        }
    }

    async function submitReturnForm(form, method, url, panel) {
        const feedback = form.closest('[data-return-panel]')?.querySelector('[data-return-feedback]');
        const fields = Object.fromEntries(new FormData(form));
        try {
            const response = await fetch(url, {
                method,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
                body: JSON.stringify(fields),
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message ?? Object.values(result.errors ?? {}).flat()[0] ?? 'Return could not be saved.');
            if (feedback) feedback.textContent = result.message;
            panel.dataset.loaded = '';
            await loadReturns(panel);
        } catch (exception) {
            if (feedback) feedback.textContent = exception.message;
        }
    }

    function fillLocations(select, field, values, selected = '') {
        const allLabel = field === 'municipality' ? 'All municipalities' : `All ${field}s`;
        select.replaceChildren(new Option(allLabel, ''));
        for (const value of values) {
            select.add(new Option(value, value));
        }
        if (selected && !values.includes(selected)) {
            select.add(new Option(selected, selected));
        }
        select.value = selected;
    }

    async function updateLocations(resetDivision = false, resetMunicipality = false) {
        locationRequest?.abort();
        const request = new AbortController();
        locationRequest = request;
        const selectedDivision = resetDivision ? '' : division.value;
        const selectedMunicipality = resetMunicipality ? '' : municipality.value;
        const selectedRegion = region.value;
        if (resetDivision) fillLocations(division, 'division', []);
        if (resetMunicipality) fillLocations(municipality, 'municipality', []);
        apply.disabled = true;
        try {
            const options = await Promise.all(['division', 'municipality'].map(async level => {
                const url = new URL(monitoring.dataset.locationsEndpoint);
                url.searchParams.set('level', level);
                if (selectedRegion) url.searchParams.set('region', selectedRegion);
                if (level === 'municipality' && selectedDivision) url.searchParams.set('division', selectedDivision);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: request.signal });
                if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                    throw new Error('Location choices could not be loaded. Refresh the page to retry.');
                }
                return (await response.json()).options;
            }));
            if (locationRequest === request) {
                fillLocations(division, 'division', options[0], selectedDivision);
                fillLocations(municipality, 'municipality', options[1], selectedMunicipality);
            }
        } catch (exception) {
            if (exception.name !== 'AbortError') {
                error.textContent = exception.message;
                error.classList.remove('hidden');
            }
        } finally {
            if (locationRequest === request) {
                locationRequest = undefined;
                apply.disabled = Boolean(currentRequest);
            }
        }
    }

    region.addEventListener('change', () => updateLocations(true, true));
    division.addEventListener('change', () => updateLocations(false, true));
    function reportKey(url) {
        const params = new URLSearchParams(url.search);
        params.sort();
        return `${monitoring.dataset.cacheScope}:${url.pathname}?${params}`;
    }

    function readCachedReport(key) {
        if (reports.has(key)) return reports.get(key);
        try {
            const cached = JSON.parse(sessionStorage.getItem(`monitoring:v1:${key}`));
            if (cached && Date.now() - cached.savedAt < 300000) return cached.report;
        } catch { /* Storage may be unavailable. */ }
        return null;
    }

    function showReport(report, key) {
        lotBillingRequests.forEach(request => request.abort());
        lotBillingRequests.clear();
        projectBillingPanels.clear();
        returnRequests.forEach(request => request.abort());
        returnRequests.clear();
        document.getElementById('monitoring-results').innerHTML = report.summary_html;
        table.innerHTML = report.projects_html;
        document.getElementById('monitoring-project-count').textContent = `${report.summary.projects_count} projects`;
        displayedReportKey = key;
        animateProgressNumbers();
    }

    let optionsRequest;
    async function loadOptions() {
        if (optionsRequest) return;
        optionsRequest = true;
        const status = document.getElementById('monitoring-options-status');
        const retryOptions = document.getElementById('monitoring-options-retry');
        status.textContent = 'Loading filter choices…';
        retryOptions.hidden = true;
        try {
            const response = await fetch(monitoring.dataset.optionsEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: AbortSignal.timeout(30000) });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Filter choices could not be loaded. Retry, or sign in again if your session expired.');
            const options = await response.json();
            const dropdown = document.getElementById('monitoring-project-trigger').closest('[x-data]');
            window.Alpine.$data(dropdown).options = options.projects.map(project => ({ id: String(project.project_id), name: project.project_name, code: '' }));
            fillLocations(region, 'region', options.regions, region.value);
            const year = form.elements.year;
            const selectedYear = year.value;
            year.replaceChildren(new Option('All years', ''));
            for (const value of options.years) year.add(new Option(value, value));
            if (selectedYear && !options.years.map(String).includes(selectedYear)) year.add(new Option(selectedYear, selectedYear));
            year.value = selectedYear;
            status.textContent = 'Filter choices loaded.';
        } catch (exception) {
            status.textContent = exception.message;
            retryOptions.hidden = false;
        } finally {
            optionsRequest = false;
        }
    }
    document.getElementById('monitoring-options-retry').addEventListener('click', loadOptions);
    document.addEventListener('alpine:initialized', loadOptions, { once: true });
    if (region.value || division.value || municipality.value) updateLocations();

    retry.addEventListener('click', () => loadReport(lastReportUrl, lastReportUpdatesHistory));

    function animateProgressNumbers(root = table) {
        root.querySelectorAll('[data-progress-count]').forEach(element => {
            const target = Number(element.dataset.progressCount);
            if (!Number.isFinite(target)) return;
            const decimals = Number(element.dataset.progressDecimals ?? 0);
            const startedAt = performance.now();
            const duration = 700;
            const update = now => {
                const fraction = Math.min((now - startedAt) / duration, 1);
                const eased = 1 - (1 - fraction) ** 3;
                element.textContent = (target * eased).toLocaleString(undefined, {
                    minimumFractionDigits: decimals,
                    maximumFractionDigits: decimals,
                });
                if (fraction < 1) requestAnimationFrame(update);
            };
            requestAnimationFrame(update);
        });
    }

    function showOverview(report, key) {
        const overview = document.createElement('div');
        overview.className = 'overflow-x-auto';
        overview.innerHTML = '<table class="w-full min-w-[1060px] table-fixed text-left text-sm"><thead class="bg-slate-50 text-xs font-semibold text-slate-500"><tr><th class="px-4 py-3">Project / Contract</th><th class="px-4 py-3">Operational Progress</th><th class="px-3 py-3">Last Activity</th><th class="px-3 py-3">Actions</th></tr></thead><tbody class="divide-y divide-slate-100"></tbody></table>';
        const body = overview.querySelector('tbody');
        for (const project of report.projects ?? []) {
            const row = document.createElement('tr');
            row.className = 'align-top';
            const projectCell = document.createElement('td');
            projectCell.className = 'px-4 py-5';
            const projectName = document.createElement('p');
            projectName.className = 'font-bold text-slate-900';
            projectName.textContent = project.project_name;
            const projectReference = document.createElement('p');
            projectReference.className = 'mt-2 text-xs text-slate-500';
            projectReference.textContent = project.ref_no || 'No reference recorded';
            projectCell.append(projectName, projectReference);
            const progressCell = document.createElement('td');
            progressCell.className = 'px-4 py-5 text-sm text-slate-600';
            const delivered = Number(project.completed_deliveries_count ?? 0);
            const total = Number(project.total_deliveries_count ?? 0);
            const packages = Number(project.delivered_packages_count ?? 0) + Number(project.accepted_packages_count ?? 0);
            const allPackages = Number(project.total_packages_count ?? 0);
            progressCell.innerHTML = `Deliveries <span data-progress-count="${delivered}">${delivered.toLocaleString()}</span> / <span data-progress-count="${total}">${total.toLocaleString()}</span> · Packages <span data-progress-count="${packages}">${packages.toLocaleString()}</span> / <span data-progress-count="${allPackages}">${allPackages.toLocaleString()}</span><p class="mt-2 text-xs text-slate-500">Loading warehouse, delivery and billing stages…</p>`;
            const activityCell = document.createElement('td');
            activityCell.className = 'px-3 py-5 text-xs text-slate-500';
            activityCell.textContent = project.last_activity?.type || 'No dated activity';
            const actionCell = document.createElement('td');
            actionCell.className = 'px-3 py-5 text-xs text-slate-500';
            actionCell.textContent = 'Loading…';
            row.append(projectCell, progressCell, activityCell, actionCell);
            body.append(row);
        }
        table.replaceChildren(overview);
        document.getElementById('monitoring-project-count').textContent = `${report.summary?.projects_count ?? report.projects?.length ?? 0} projects`;
        displayedReportKey = key;
        animateProgressNumbers();
    }

    const initialReportUrl = new URL(window.location.href);
    if (table.querySelector('[data-project-row]')) {
        displayedReportKey = reportKey(initialReportUrl);
        animateProgressNumbers();
    }

    async function loadReport(url, updateHistory = true) {
        const key = reportKey(url);
        if (currentRequest && currentReportKey === key) return false;
        lastReportUrl = new URL(url);
        lastReportUpdatesHistory = updateHistory;
        retry.hidden = true;
        if (!url.searchParams.get('project_id')) {
            currentRequest?.abort();
            currentRequest = undefined;
            displayedReportKey = undefined;
            loadingStatus.textContent = 'Choose a project above to load operational progress.';
            loadingProgress.hidden = true;
            loadingProgress.classList.remove('is-error');
            loadingProgressBar.style.width = '0%';
            table.removeAttribute('aria-busy');
            apply.disabled = Boolean(locationRequest);
            apply.textContent = 'Apply Filters';
            monitoring.removeAttribute('aria-busy');
            error.classList.add('hidden');
            document.getElementById('monitoring-results').replaceChildren();
            document.getElementById('monitoring-table').innerHTML = '<p class="p-8 text-center text-slate-500">Choose a project above to load operational progress.</p>';
            document.getElementById('monitoring-project-count').textContent = 'Choose a project';
            if (updateHistory) {
                window.history.pushState({}, '', url);
            }

            return false;
        }

        currentRequest?.abort();
        const request = new AbortController();
        currentRequest = request;
        currentReportKey = key;
        const cached = readCachedReport(key);
        if (cached) {
            showReport(cached, key);
        } else if (displayedReportKey !== key) {
            if (!table.textContent.trim()) {
                table.innerHTML = '<p class="p-8 text-center text-slate-500">Operational Progress</p>';
            }
        }
        loadingStatus.textContent = 'Operational Progress';
        setLoadingProgress(12);
        table.setAttribute('aria-busy', 'true');
        const startTimeout = () => setTimeout(() => request.abort(new Error('Operational progress timed out. Retry loading progress in a moment.')), 60000);
        let timeout = startTimeout();
        apply.disabled = true;
        apply.textContent = 'Applying…';
        monitoring.setAttribute('aria-busy', 'true');
        error.classList.add('hidden');
        try {
            if (displayedReportKey !== key) {
                const overviewUrl = new URL(url);
                overviewUrl.searchParams.set('phase', 'overview');
                const overviewResponse = await fetch(overviewUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: request.signal,
                });
                if (!overviewResponse.headers.get('content-type')?.includes('application/json')) {
                    throw new Error('Operational progress overview could not be loaded. Retry in a moment.');
                }
                const overview = await overviewResponse.json();
                if (currentRequest !== request) return false;
                if (!overviewResponse.ok) {
                    throw new Error(Object.values(overview.errors ?? {}).flat()[0] ?? 'Operational progress overview could not be loaded.');
                }
                clearTimeout(timeout);
                timeout = startTimeout();
                showOverview(overview, key);
                loadingStatus.textContent = 'Operational Progress · Loading detailed stages…';
                setLoadingProgress(58);
            } else {
                setLoadingProgress(58);
            }

            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: request.signal,
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error(response.status === 504
                    ? 'Operational progress refresh timed out. Try applying the filters again in a moment.'
                    : response.redirected || response.status === 401
                        ? 'Your session has expired. Sign in again to refresh progress.'
                        : 'Operational progress could not be loaded. Retry loading progress in a moment.');
            }
            const report = await response.json();
            if (currentRequest !== request) return false;
            if (!response.ok) {
                throw new Error(Object.values(report.errors ?? {}).flat()[0] ?? 'Progress could not be refreshed. Please try again.');
            }
            showReport(report, key);
            const cachedReport = { summary_html: report.summary_html, projects_html: report.projects_html, summary: { projects_count: report.summary.projects_count } };
            reports.set(key, cachedReport);
            if (reports.size > 10) reports.delete(reports.keys().next().value);
            try {
                sessionStorage.setItem(`monitoring:v1:${key}`, JSON.stringify({ savedAt: Date.now(), report: cachedReport }));
            } catch { /* Keep working when browser storage is full or disabled. */ }
            loadingStatus.textContent = 'Operational progress updated.';
            setLoadingProgress(100);
            window.setTimeout(() => {
                if (!currentRequest && loadingProgress.getAttribute('aria-valuenow') === '100') {
                    loadingProgress.hidden = true;
                    loadingProgressBar.style.width = '0%';
                }
            }, 650);
            if (updateHistory) {
                window.history.pushState({}, '', url);
            }
            return true;
        } catch (exception) {
            if (exception.name !== 'AbortError' && currentRequest === request) {
                error.textContent = exception.message;
                error.classList.remove('hidden');
                loadingStatus.textContent = displayedReportKey === key ? 'Refresh failed. Showing previously loaded progress.' : 'Operational progress could not be loaded.';
                setLoadingProgress(100, true);
                retry.hidden = false;
                if (displayedReportKey !== key) table.textContent = 'No progress is available for these filters. Use Retry loading progress to try again.';
            }

            return false;
        } finally {
            clearTimeout(timeout);
            if (currentRequest === request) {
                currentRequest = undefined;
                apply.disabled = Boolean(locationRequest);
                apply.textContent = 'Apply Filters';
                monitoring.removeAttribute('aria-busy');
                table.removeAttribute('aria-busy');
                if (loadingProgress.classList.contains('is-error')) {
                    window.setTimeout(() => {
                        if (!currentRequest && loadingProgress.classList.contains('is-error')) {
                            loadingProgress.hidden = true;
                            loadingProgress.classList.remove('is-error');
                            loadingProgressBar.style.width = '0%';
                        }
                    }, 2500);
                }
            }
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        const url = new URL(monitoring.dataset.endpoint);
        const filters = Object.fromEntries(new FormData(form));
        for (const [name, value] of Object.entries(filters)) {
            if (value !== '') {
                url.searchParams.set(name, value);
            }
        }
        loadReport(url);
    });

    function restoreFilters(url) {
        const filters = new URL(url).searchParams;
        for (const name of ['year', 'delivery_status', 'region', 'search', 'sort']) {
            form.elements[name].value = filters.get(name) ?? '';
        }
        form.elements.project_id.value = filters.get('project_id') ?? '';
        form.elements.project_id.dispatchEvent(new Event('change', { bubbles: true }));
        form.elements.direction.value = filters.get('direction') ?? 'asc';
        document.getElementById('monitoring-active').checked = filters.get('active_only') === '1';
        fillLocations(division, 'division', [], filters.get('division') ?? '');
        fillLocations(municipality, 'municipality', [], filters.get('municipality') ?? '');
        updateLocations();
    }

    document.getElementById('monitoring-reset').addEventListener('click', event => {
        event.preventDefault();
        const url = new URL(monitoring.dataset.endpoint);
        restoreFilters(url);
        loadReport(url);
    });
    window.addEventListener('popstate', () => {
        restoreFilters(window.location.href);
        loadReport(new URL(window.location.href), false);
    });
    loadReport(new URL(window.location.href), false);
    monitoring.addEventListener('click', event => {
        const returnPageLink = event.target.closest('[data-return-records] a');
        if (returnPageLink) {
            event.preventDefault();
            const panel = event.target.closest('[data-return-panel]');
            const params = new URL(returnPageLink.href).searchParams;
            const filters = new URLSearchParams(panel.dataset.filters ?? '');
            if (params.has('page')) filters.set('page', params.get('page'));
            panel.dataset.filters = filters.toString();
            panel.dataset.loaded = '';
            loadReturns(panel);
            return;
        }
        const spreadsheetButton = event.target.closest('[data-sync-spreadsheet]');
        if (spreadsheetButton) {
            event.preventDefault();
            pendingSyncSpreadsheetButton = spreadsheetButton;
            syncSpreadsheetDialog.showModal();
            prepareSpreadsheetSync();
            return;
        }

        const syncButton = event.target.closest('[data-sync-billing]');
        if (syncButton) {
            event.preventDefault();
            pendingSyncBillingButton = syncButton;
            syncBillingDialog.showModal();
            return;
        }

        const button = event.target.closest('[data-expand-project]');
        if (!button) {
            return;
        }
        const details = document.getElementById(button.getAttribute('aria-controls'));
        details.hidden = !details.hidden;
        const billingPanel = details.querySelector('[data-lazy-lot-billing]');
        if (!details.hidden && billingPanel) {
            const previousBillingPanel = projectBillingPanels.get(billingPanel.dataset.projectId);
            if (previousBillingPanel && previousBillingPanel !== billingPanel) {
                lotBillingRequests.get(previousBillingPanel)?.abort();
                billingPanel.replaceChildren(...previousBillingPanel.childNodes);
                billingPanel.dataset.loaded = previousBillingPanel.dataset.loaded;
                previousBillingPanel.dataset.loaded = '';
            }
            projectBillingPanels.set(billingPanel.dataset.projectId, billingPanel);
            if (!billingPanel.dataset.loaded) {
                loadLotBilling(billingPanel);
            }
        }
        const returnsPanel = details.querySelector('[data-lazy-returns]');
        if (!details.hidden && returnsPanel && !returnsPanel.dataset.loaded) {
            loadReturns(returnsPanel);
        }
        for (const control of monitoring.querySelectorAll('[data-expand-project]')) {
            if (control.getAttribute('aria-controls') === details.id) {
                control.setAttribute('aria-expanded', String(!details.hidden));
                const chevron = control.querySelector('[data-chevron]');
                if (chevron) {
                    chevron.textContent = details.hidden ? '\u25B8' : '\u25BE';
                }
            }
        }
        button.closest('[data-actions-menu]')?.removeAttribute('open');
    });

    monitoring.addEventListener('submit', event => {
        const createForm = event.target.closest('[data-return-create]');
        const updateForm = event.target.closest('[data-return-update]');
        const filterForm = event.target.closest('[data-return-filter]');
        if (!createForm && !updateForm && !filterForm) return;
        event.preventDefault();
        const panel = event.target.closest('[data-return-panel]') ?? event.target.closest('[data-lazy-returns]');
        if (filterForm) {
            const params = new URLSearchParams(new FormData(filterForm));
            for (const [name, value] of [...params.entries()]) if (!value) params.delete(name);
            panel.dataset.filters = params.toString();
            panel.dataset.loaded = '';
            loadReturns(panel);
            return;
        }
        if (createForm) {
            const fields = createForm.querySelectorAll('[data-return-item-field]');
            const isItemReturn = createForm.elements.return_type.value === 'Item Return';
            fields.forEach(field => {
                field.hidden = !isItemReturn;
                field.querySelector('select, input').required = isItemReturn;
            });
            const url = panel.dataset.storeUrl;
            submitReturnForm(createForm, 'POST', url, panel);
            return;
        }
        submitReturnForm(updateForm, 'PATCH', updateForm.dataset.url, panel);
    });

    syncBillingForm.addEventListener('submit', event => {
        event.preventDefault();
        if (!pendingSyncBillingButton) {
            return;
        }

        const button = pendingSyncBillingButton;
        const projectId = button.dataset.syncBilling;
        const originalLabel = button.textContent;
        const setFeedback = (message, isError = false) => {
            monitoring.querySelectorAll(`[data-sync-billing-feedback="${projectId}"]`).forEach(feedback => {
                feedback.textContent = message;
                feedback.classList.toggle('text-rose-700', isError);
                feedback.classList.toggle('text-emerald-700', !isError);
            });
        };

        pendingSyncBillingButton = undefined;
        syncBillingDialog.close();
        button.disabled = true;
        button.textContent = 'Syncing…';
        setFeedback('Syncing billing deliveries and inventory…');
        trySyncBilling(button, originalLabel, setFeedback);
    });

    syncBillingDialog.addEventListener('click', event => {
        if (event.target.closest('[data-cancel-sync-billing]')) {
            pendingSyncBillingButton = undefined;
            syncBillingDialog.close();
        }
    });

    syncSpreadsheetForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!pendingSyncSpreadsheetButton) {
            return;
        }

        const button = pendingSyncSpreadsheetButton;
        const projectId = button.dataset.syncSpreadsheet;
        const feedback = [...monitoring.querySelectorAll(`[data-sync-spreadsheet-feedback="${projectId}"]`)];
        const setFeedback = (message, isError = false) => {
            spreadsheetModalFeedback.textContent = message;
            spreadsheetModalFeedback.classList.toggle('text-rose-700', isError);
            spreadsheetModalFeedback.classList.toggle('text-emerald-700', !isError);
            feedback.forEach(element => {
                element.textContent = message;
                element.classList.toggle('text-rose-700', isError);
                element.classList.toggle('text-emerald-700', !isError);
            });
        };
        const modeInput = syncSpreadsheetForm.elements.mode;
        const previewTokenInput = syncSpreadsheetForm.elements.preview_token;
        const isPreview = modeInput.value !== 'confirm';
        if (!validateSpreadsheetDates()) {
            syncSpreadsheetForm.reportValidity();
            return;
        }
        const payload = Object.fromEntries(new FormData(syncSpreadsheetForm).entries());
        payload.school_id = spreadsheetSchoolIdInput.value.trim();
        ['date_received', 'date_checking', 'date_encoding'].forEach(name => {
            payload[name] = parseDisplayDate(payload[name]);
        });

        spreadsheetSubmitButton.disabled = true;
        spreadsheetSchoolIdInput.disabled = true;
        setFeedback(`${isPreview ? 'Preparing a read-only preview for' : 'Syncing'} ${spreadsheetSchoolIdInput.value.trim()}...`);

        try {
            const response = await fetch(button.dataset.endpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const result = await response.json();
            const issueDetails = Array.isArray(result.issues) && result.issues.length ? ` ${result.issues.join(' ')}` : '';
            if (!response.ok) {
                throw new Error(`${result.message ?? `Spreadsheet sync failed (HTTP ${response.status}).`}${issueDetails}`);
            }

            if (isPreview) {
                renderSpreadsheetDryRun(result.preview ?? []);
                previewTokenInput.value = result.preview_token ?? '';
                modeInput.value = 'confirm';
                spreadsheetSubmitButton.textContent = 'Confirm Spreadsheet Sync';
                setFeedback(`${result.message} No spreadsheet cells have been changed.`);
            } else {
                setFeedback(`${result.message}${result.skipped_count ? ` ${result.skipped_count} row(s) without a 3PL received date were skipped.` : ''}`);
                syncSpreadsheetDialog.close();
                pendingSyncSpreadsheetButton = undefined;
            }
        } catch (exception) {
            if (!isPreview) {
                modeInput.value = 'preview';
                previewTokenInput.value = '';
                spreadsheetSubmitButton.textContent = 'Preview Changes';
                spreadsheetDryRun.replaceChildren();
                spreadsheetDryRun.hidden = true;
            }
            setFeedback(exception.message, true);
        } finally {
            spreadsheetSubmitButton.disabled = !spreadsheetSchoolIdInput.value;
            spreadsheetSchoolIdInput.disabled = false;
        }
    });

    function renderSpreadsheetDryRun(rows) {
        spreadsheetDryRun.replaceChildren();
        spreadsheetDryRun.hidden = rows.length === 0;
        const heading = document.createElement('p');
        heading.className = 'font-semibold text-slate-900';
        heading.textContent = 'Preview — no cells changed';
        spreadsheetDryRun.append(heading);
        for (const row of rows) {
            const entry = document.createElement('p');
            const mapping = row.mapping
                ? ` · ID mapping ${row.mapping.tracker_school_id} → ${row.mapping.sheet_school_id} (${row.mapping.mapping_id})`
                : '';
            entry.textContent = `${row.school_name || 'School'} · DR ${row.dr} · ${row.package_code} · Lot ${row.lot} · ${row.billing_status} · ${row.compliance_status} · Sheet row ${row.sheet_row} · Cells: ${(row.target_cells ?? []).join(', ') || 'no changes'} · Total ${row.amount}${mapping}`;
            spreadsheetDryRun.append(entry);

            const detailsTable = document.createElement('table');
            detailsTable.className = 'mt-2 w-full table-fixed border-collapse text-left';
            const headerRow = document.createElement('tr');
            const valueRow = document.createElement('tr');
            [
                ['Contact Person', row.contact_person],
            ].forEach(([label, value]) => {
                const heading = document.createElement('th');
                heading.className = 'border border-slate-200 bg-white px-2 py-1 font-semibold';
                heading.textContent = label;
                headerRow.append(heading);

                const cell = document.createElement('td');
                cell.className = 'break-words border border-slate-200 px-2 py-1';
                cell.textContent = value || '—';
                valueRow.append(cell);
            });

            const tableHead = document.createElement('thead');
            tableHead.append(headerRow);
            const tableBody = document.createElement('tbody');
            tableBody.append(valueRow);
            detailsTable.append(tableHead, tableBody);
            spreadsheetDryRun.append(detailsTable);
        }
    }

    function localTodayDate() {
        const today = new Date();
        const month = String(today.getMonth() + 1).padStart(2, '0');
        const day = String(today.getDate()).padStart(2, '0');

        return `${today.getFullYear()}-${month}-${day}`;
    }

    function displayDate(dateValue) {
        const [year, month, day] = dateValue.split('-');

        return `${month}/${day}/${year}`;
    }

    function parseDisplayDate(dateValue) {
        const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(dateValue.trim());
        if (!match) {
            return null;
        }

        const [, month, day, year] = match;
        const date = new Date(Number(year), Number(month) - 1, Number(day));
        if (date.getFullYear() !== Number(year) || date.getMonth() !== Number(month) - 1 || date.getDate() !== Number(day)) {
            return null;
        }

        return `${year}-${month}-${day}`;
    }

    function validateSpreadsheetDates() {
        let isValid = true;
        ['date_received', 'date_checking', 'date_encoding'].forEach(name => {
            const input = syncSpreadsheetForm.elements[name];
            const error = document.getElementById(`${input.id}-error`);
            const parsedDate = parseDisplayDate(input.value);
            const message = input.value.trim() === ''
                ? 'Enter a date in MM/DD/YYYY format.'
                : parsedDate === null
                    ? 'Enter a valid date in MM/DD/YYYY format.'
                    : '';

            input.setCustomValidity(message);
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            error.textContent = message;
            error.hidden = !message;
            isValid = isValid && message === '';
        });

        return isValid;
    }

    function resetSpreadsheetFields(enabled) {
        const today = localTodayDate();
        const defaultValues = {
            date_checking: displayDate(today),
            date_encoding: displayDate(today),
        };
        spreadsheetSchoolFields.querySelectorAll('input, select').forEach(control => {
            control.disabled = !enabled;
            control.value = defaultValues[control.name] ?? '';
        });
        spreadsheetSchoolFields.querySelectorAll('[data-open-date-picker]').forEach(button => {
            button.disabled = !enabled;
        });
    }

    spreadsheetSchoolIdInput.addEventListener('input', () => {
        const hasSchool = spreadsheetSchoolIdInput.value.trim() !== '';
        spreadsheetSchoolFields.hidden = !hasSchool;
        resetSpreadsheetFields(hasSchool);
        spreadsheetSubmitButton.disabled = !hasSchool;
        syncSpreadsheetForm.elements.mode.value = 'preview';
        syncSpreadsheetForm.elements.preview_token.value = '';
        spreadsheetSubmitButton.textContent = 'Preview Changes';
        spreadsheetDryRun.replaceChildren();
        spreadsheetDryRun.hidden = true;
        spreadsheetSchoolRowCount.textContent = hasSchool
            ? 'Enter the Lot details. Preview will verify the tracker DR and exact package against the spreadsheet.'
            : 'Enter a School ID to prepare a preview of matching DR/package rows.';
        spreadsheetModalFeedback.textContent = '';
    });

    syncSpreadsheetForm.querySelectorAll('input:not([type="hidden"]), select').forEach(control => {
        control.addEventListener(control.tagName === 'SELECT' ? 'change' : 'input', () => {
            if (syncSpreadsheetForm.elements.mode.value === 'confirm') {
                syncSpreadsheetForm.elements.mode.value = 'preview';
                syncSpreadsheetForm.elements.preview_token.value = '';
                spreadsheetSubmitButton.textContent = 'Preview Changes';
                spreadsheetDryRun.replaceChildren();
                spreadsheetDryRun.hidden = true;
                spreadsheetModalFeedback.textContent = 'Details changed. Run a new preview before syncing.';
            }
        });
    });

    ['date_received', 'date_checking', 'date_encoding'].forEach(name => {
        const input = syncSpreadsheetForm.elements[name];
        input.addEventListener('input', validateSpreadsheetDates);
        input.addEventListener('change', validateSpreadsheetDates);
        const picker = syncSpreadsheetForm.querySelector(`[data-date-picker-for="${input.id}"]`);
        picker.addEventListener('change', () => {
            if (picker.value) {
                input.value = displayDate(picker.value);
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
        syncSpreadsheetForm.querySelector(`[data-open-date-picker="${input.id}"]`).addEventListener('click', () => {
            if (!picker.value) {
                picker.value = parseDisplayDate(input.value) ?? localTodayDate();
            }
            picker.showPicker?.();
        });
    });

    ['received_by'].forEach(name => {
        const control = syncSpreadsheetForm.elements[name];
        control.addEventListener('input', () => {
            const cursorStart = control.selectionStart;
            const cursorEnd = control.selectionEnd;
            const uppercaseValue = control.value.toLocaleUpperCase();
            if (control.value !== uppercaseValue) {
                control.value = uppercaseValue;
                control.setSelectionRange(cursorStart, cursorEnd);
            }
        });
    });

    syncSpreadsheetDialog.addEventListener('click', event => {
        if (event.target.closest('[data-cancel-sync-spreadsheet]')) {
            pendingSyncSpreadsheetButton = undefined;
            syncSpreadsheetDialog.close();
        }
    });

    function prepareSpreadsheetSync() {
        spreadsheetSchoolIdInput.value = '';
        spreadsheetSchoolIdInput.disabled = false;
        spreadsheetSchoolFields.hidden = true;
        resetSpreadsheetFields(false);
        spreadsheetSubmitButton.disabled = true;
        syncSpreadsheetForm.elements.mode.value = 'preview';
        syncSpreadsheetForm.elements.preview_token.value = '';
        spreadsheetSubmitButton.textContent = 'Preview Changes';
        spreadsheetDryRun.replaceChildren();
        spreadsheetDryRun.hidden = true;
        spreadsheetSchoolRowCount.textContent = 'Enter a School ID to prepare a preview of matching DR/package rows.';
        spreadsheetModalFeedback.textContent = '';
        document.getElementById('spreadsheet-preview-issues').textContent = '';
    }

    async function trySyncBilling(button, originalLabel, setFeedback) {
        try {
            const response = await fetch(button.dataset.endpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
                body: JSON.stringify({}),
            });
            const contentType = response.headers.get('content-type') ?? '';
            if (!contentType.includes('application/json')) {
                throw new Error(`Sync Billing received an unexpected server response (HTTP ${response.status}). Check the queue worker and Laravel logs.`);
            }

            let result = await response.json();
            if (!response.ok) {
                throw new Error(result.message ?? `Sync Billing could not be queued (HTTP ${response.status}).`);
            }

            if (response.status === 202 && !result.status_url) {
                throw new Error('Sync Billing was queued, but this page cannot track its completion. Reload the latest app version and check the sync status before trying again; it may still be running.');
            }

            if (result.status_url) {
                setFeedback(result.message);
                result = await waitForBillingSync(result.status_url, setFeedback);
            }

            const refreshed = await loadReport(new URL(window.location.href), false);
            if (!refreshed) {
                throw new Error(`${result.message} The sync completed, but pipeline counts could not refresh. Reload the page.`);
            }

            setFeedback(`${result.message} Pipeline counts refreshed.`);
        } catch (exception) {
            setFeedback(exception.message, true);
        } finally {
            if (button.isConnected) {
                button.disabled = false;
                button.textContent = originalLabel;
            }
        }
    }

    async function waitForBillingSync(statusUrl, setFeedback) {
        const startedAt = Date.now();

        while (Date.now() - startedAt < 35 * 60 * 1000) {
            await new Promise(resolve => window.setTimeout(resolve, 2000));

            const response = await fetch(statusUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const contentType = response.headers.get('content-type') ?? '';
            if (!contentType.includes('application/json')) {
                throw new Error(`Could not check Sync Billing status (HTTP ${response.status}). The job may still be running; check again before starting another sync.`);
            }

            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.message ?? `Could not check Sync Billing status (HTTP ${response.status}).`);
            }

            if (result.status === 'completed') {
                return result;
            }
            if (result.status === 'failed') {
                throw new Error(result.message ?? 'Sync Billing failed.');
            }

            setFeedback(result.status === 'running' ? 'Sync Billing is processing inventory and delivery stages…' : 'Sync Billing is waiting for a database queue worker…');
        }

        throw new Error('Sync Billing is still processing. Check the project again before starting another sync.');
    }
    monitoring.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            monitoring.querySelectorAll('[data-actions-menu][open]').forEach(menu => menu.removeAttribute('open'));
        }
    });
    monitoring.addEventListener('toggle', event => {
        const menu = event.target;
        if (!menu.matches('[data-actions-menu]') || !menu.open) {
            return;
        }
        monitoring.querySelectorAll('[data-actions-menu][open]').forEach(other => {
            if (other !== menu) {
                other.removeAttribute('open');
            }
        });
        const bounds = menu.querySelector('summary').getBoundingClientRect();
        const popover = menu.querySelector('[data-actions-popover]');
        popover.style.position = 'fixed';
        popover.style.right = 'auto';
        popover.style.left = `${Math.max(8, Math.min(bounds.right - 160, window.innerWidth - 168))}px`;
        popover.style.top = `${Math.max(8, Math.min(bounds.bottom, window.innerHeight - popover.offsetHeight - 8))}px`;
    }, true);
    document.addEventListener('click', event => {
        if (!event.target.closest('[data-actions-menu]')) {
            monitoring.querySelectorAll('[data-actions-menu][open]').forEach(menu => menu.removeAttribute('open'));
        }
    });
}

function initializeReturnPanel(panel) {
    const createForm = panel.querySelector('[data-return-create]');
    if (createForm) {
        const isItemReturn = createForm.elements.return_type.value === 'Item Return';
        createForm.querySelectorAll('[data-return-item-field]').forEach(field => {
            field.hidden = !isItemReturn;
            field.querySelector('select, input').required = isItemReturn;
        });
    }

    panel.querySelectorAll('[data-return-update]').forEach(form => {
        const status = form.elements.status.value;
        const fields = form.querySelector('[data-return-receipt-fields]');
        fields.hidden = status !== 'Received';
        fields.querySelectorAll('input, select').forEach(input => {
            input.required = status === 'Received';
        });
    });
}

document.querySelectorAll('[data-return-panel]').forEach(initializeReturnPanel);
document.addEventListener('change', event => {
    if (event.target.matches('[data-return-create] [name="return_type"]')) {
        initializeReturnPanel(event.target.closest('[data-return-panel]'));
    }
    if (event.target.matches('[data-return-update] [name="status"]')) {
        const form = event.target.closest('[data-return-update]');
        const fields = form.querySelector('[data-return-receipt-fields]');
        const isReceived = event.target.value === 'Received';
        fields.hidden = !isReceived;
        fields.querySelectorAll('input, select').forEach(input => {
            input.required = isReceived;
        });
        if (isReceived) {
            const today = new Date();
            const localToday = new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
            form.querySelector('[name="received_date"]').value = localToday;
        }
    }
});
