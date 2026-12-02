document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('keystage');
    const modal = document.getElementById('createKeystageModal');
    const form = document.getElementById('createKeystageForm');
    if (!container || !modal || !form) return;

    const openButton = document.getElementById('addKeystageButton');
    const fileInput = document.getElementById('keystageDocumentFile');
    const scanButton = document.getElementById('scanKeystageDocumentButton');
    const scanStatus = document.getElementById('keystageScanStatus');
    const saveStatus = document.getElementById('createKeystageStatus');
    const saveButton = document.getElementById('saveNewKeystageButton');
    const lotSelect = document.getElementById('createKeystageLotId');
    const numberInput = document.getElementById('createKeystageNumber');
    const descriptionInput = document.getElementById('createKeystageDescription');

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
    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        form.reset();
        scanStatus.classList.add('hidden');
        saveStatus.classList.add('hidden');
        openButton.focus();
    };
    const normalizeLotName = (name) => name.toLocaleLowerCase().replace(/^lot\s*/, '').trim();

    openButton.addEventListener('click', () => {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        lotSelect.focus();
    });
    modal.querySelectorAll('[data-close-keystage-modal]').forEach((button) => button.addEventListener('click', close));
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
            const response = await fetch(container.dataset.keystageScanEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: payload,
            });
            const result = await parseResponse(response);
            const fields = result.fields ?? {};
            numberInput.value = fields.keystage_num ?? '';
            descriptionInput.value = fields.description ?? '';
            if (fields.lot_name) {
                const requestedLot = normalizeLotName(fields.lot_name);
                const matchingLot = [...lotSelect.options].find((option) => normalizeLotName(option.textContent) === requestedLot);
                if (matchingLot) lotSelect.value = matchingLot.value;
            }
            showMessage(scanStatus, result.reader === 'ocr'
                ? 'OCR found these details. Review and correct them before saving.'
                : 'OCR could not read enough, so the AI reader filled these details. Review and correct them before saving.');
            numberInput.focus();
        } catch (error) {
            showMessage(scanStatus, error.message, true);
        } finally {
            scanButton.disabled = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        saveButton.disabled = true;
        showMessage(saveStatus, 'Saving the keystage…');
        try {
            const response = await fetch(container.dataset.keystageStoreEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: new FormData(form),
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
