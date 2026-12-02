document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('schools');
    const panel = document.getElementById('schoolUploadPanel');
    const form = document.getElementById('schoolUploadForm');
    if (!container || !panel || !form) return;

    const idsField = document.getElementById('schoolUploadIds');
    const fileField = document.getElementById('schoolUploadFile');
    const status = document.getElementById('schoolUploadStatus');
    const matches = document.getElementById('schoolUploadMatches');
    const previewButton = document.getElementById('previewSchoolUpload');
    const confirmButton = document.getElementById('confirmSchoolUpload');
    let selectableIds = [];

    const showStatus = (message, isError = false) => {
        status.textContent = message;
        status.className = `text-sm ${isError ? 'text-red-600' : 'text-slate-600'}`;
    };
    const request = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            body,
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message ?? Object.values(result.errors ?? {}).flat()[0] ?? 'The school upload could not be completed.');
        return result;
    };
    const close = () => {
        panel.classList.add('hidden');
        form.reset();
        matches.replaceChildren();
        matches.classList.add('hidden');
        confirmButton.classList.add('hidden');
        previewButton.classList.remove('hidden');
        status.classList.add('hidden');
        selectableIds = [];
    };

    document.getElementById('uploadSchoolsButton')?.addEventListener('click', () => {
        panel.classList.remove('hidden');
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        idsField.focus();
    });
    document.getElementById('closeSchoolUpload')?.addEventListener('click', close);
    document.getElementById('cancelSchoolUpload')?.addEventListener('click', close);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (idsField.value.trim() && fileField.files.length) {
            showStatus('Enter School IDs or choose a PDF, not both.', true);
            return;
        }
        if (!idsField.value.trim() && !fileField.files.length) {
            showStatus('Enter at least one School ID or choose a PDF list.', true);
            return;
        }
        const payload = new FormData();
        if (fileField.files.length) payload.append('file', fileField.files[0]);
        else payload.append('school_ids', idsField.value);

        previewButton.disabled = true;
        showStatus(fileField.files.length ? 'Reading the PDF and checking for school rows…' : 'Finding schools…');
        matches.replaceChildren();
        matches.classList.add('hidden');
        confirmButton.classList.add('hidden');
        try {
            const result = await request(container.dataset.schoolPreviewEndpoint, payload);
            selectableIds = [];
            result.schools.forEach((school) => {
                const row = document.createElement('div');
                row.className = 'flex items-start gap-3 rounded-lg border border-slate-100 p-3 text-sm';
                if (school.selectable) selectableIds.push(school.school_id);
                if (school.selectable) {
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.checked = true;
                    checkbox.value = school.school_id;
                    checkbox.className = 'mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500';
                    checkbox.setAttribute('aria-label', `Add ${school.school_name} (${school.school_id})`);
                    row.append(checkbox);
                }
                const details = document.createElement('div');
                details.className = 'min-w-0 flex-1';
                const title = document.createElement('p');
                title.className = 'font-bold text-slate-800';
                title.textContent = `${school.school_id || 'No School ID'} · ${school.school_name || 'Unknown school'}`;
                const location = document.createElement('p');
                location.className = 'text-xs text-slate-500';
                location.textContent = [school.municipality, school.division, school.region].filter(Boolean).join(' · ') || 'Location not provided';
                const label = document.createElement('p');
                label.className = school.selectable ? 'mt-1 text-xs font-semibold text-emerald-700' : 'mt-1 text-xs font-semibold text-amber-700';
                const matchMethod = school.matched_by === 'school_id' ? 'School ID' : (school.matched_by === 'location' ? 'school name and location' : null);
                label.textContent = school.status === 'matched'
                    ? `Ready to add · matched by ${matchMethod}`
                    : ({ already_added: 'Already in this project', assigned_elsewhere: 'Assigned to another project', not_found: 'No unique school match found', duplicate: 'Duplicate row in this document' })[school.status] ?? school.status;
                details.append(title, location, label);
                row.append(details);
                matches.append(row);
            });
            matches.classList.remove('hidden');
            const matchedCount = selectableIds.length;
            const readerMessage = result.reader === 'ocr'
                ? 'OCR extracted the school rows; AI was not needed. '
                : (result.reader === 'ai' ? 'OCR could not produce usable school matches, so AI read the PDF. ' : '');
            showStatus(`${readerMessage}${matchedCount} school(s) ready to add. Review the matches and select the schools to include.`);
            if (matchedCount) confirmButton.classList.remove('hidden');
            previewButton.classList.add('hidden');
        } catch (error) {
            showStatus(error.message, true);
        } finally {
            previewButton.disabled = false;
        }
    });

    confirmButton.addEventListener('click', async () => {
        const selectedIds = [...matches.querySelectorAll('input[type="checkbox"]:checked')].map((checkbox) => checkbox.value);
        if (!selectedIds.length) {
            showStatus('Select at least one matched school to add.', true);
            return;
        }
        confirmButton.disabled = true;
        showStatus('Adding selected schools…');
        try {
            const payload = new FormData();
            selectedIds.forEach((schoolId) => payload.append('school_ids[]', schoolId));
            const result = await request(container.dataset.schoolAttachEndpoint, payload);
            showStatus(`${result.added} school(s) added${result.already_added ? `; ${result.already_added} already in this project` : ''}. Refreshing the list…`);
            window.location.reload();
        } catch (error) {
            showStatus(error.message, true);
        } finally {
            confirmButton.disabled = false;
        }
    });
});
