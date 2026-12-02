document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('lots');
    const modal = document.getElementById('createLotModal');
    const form = document.getElementById('createLotForm');
    if (!container || !modal || !form) return;

    const fileInput = document.getElementById('lotDocumentFile');
    const scanButton = document.getElementById('scanLotDocumentButton');
    const scanStatus = document.getElementById('lotScanStatus');
    const saveButton = document.getElementById('saveNewLotButton');
    const lotNameInput = document.getElementById('lotNameInput');
    const contractNumberInput = document.getElementById('lotContractNumberInput');
    const contractPriceInput = document.getElementById('lotContractPriceInput');
    const saveStatus = document.getElementById('createLotStatus');
    const openButton = document.getElementById('addNewLotButton');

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
        contractPriceInput.value = '0.00';
        scanStatus.classList.add('hidden');
        saveStatus.classList.add('hidden');
        document.getElementById('lotNameError').classList.add('hidden');
        document.getElementById('lotContractPriceError').classList.add('hidden');
        openButton.focus();
    };

    openButton.addEventListener('click', () => {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        lotNameInput.focus();
    });
    modal.querySelectorAll('[data-close-lot-modal]').forEach((button) => button.addEventListener('click', close));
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
        showMessage(scanStatus, 'Scanning the document with OCR…');
        try {
            const payload = new FormData();
            payload.append('file', file);
            const response = await fetch(container.dataset.lotScanEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: payload,
            });
            const result = await parseResponse(response);
            lotNameInput.value = result.fields.lot_name ?? '';
            contractNumberInput.value = result.fields.contract_no ?? '';
            contractPriceInput.value = result.fields.contract_price ?? '';
            showMessage(scanStatus, result.reader === 'ocr'
                ? 'OCR found these details. Review and correct them before saving.'
                : 'OCR could not read enough, so the AI reader filled these details. Review and correct them before saving.');
            lotNameInput.focus();
        } catch (error) {
            showMessage(scanStatus, error.message, true);
        } finally {
            scanButton.disabled = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        document.getElementById('lotNameError').classList.add('hidden');
        document.getElementById('lotContractPriceError').classList.add('hidden');
        saveButton.disabled = true;
        showMessage(saveStatus, 'Saving the lot…');

        try {
            const response = await fetch(container.dataset.lotStoreEndpoint, {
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
