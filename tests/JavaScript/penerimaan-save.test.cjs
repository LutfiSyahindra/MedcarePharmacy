const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname,
    '../../resources/views/medcare/menu/pembelianPenerimaan/penerimaan/jsMain.blade.php'), 'utf8');

function receiptSave({ mode = 'single', id = '', serialized = 'nomor_faktur=INV-TEST', purchaseType = 'purchase_order' } = {}) {
    const fields = new Map(Object.entries({
        '#penerimaan_id': id,
        '#purchase_order_id': '60',
        'input[name="nomor_faktur"]': 'INV-TEST',
        'input[name="tanggal_faktur"]': '21-10-2026',
    }));
    const alerts = [];
    const hiddenCallbacks = [];
    const requests = [];
    let submit;
    let hide;
    let closed = 0;
    let nextInvoices = 0;
    let reloads = 0;
    let buttonsDisabled = false;
    let dialogResult = { isConfirmed: true };
    const context = vm.createContext({
        URLSearchParams, JSON, Number, String, Object,
        document: { activeElement: {}, getElementById: () => null },
        currentReceiptPo: { jenis_pembelian: purchaseType },
        receiptSaving: false,
        receiptDirty: false,
        receiptAllowClose: false,
        receiptInvoiceMode: mode,
        editMode: Boolean(id),
        recalculateReceiveTotals() {},
        collectReceiveStats: () => ({ itemCount: 1, invalidRows: 0 }),
        updateFormProgress() {},
        serializePenerimaanForm: () => serialized,
        openNextInvoice(poId) { assert.equal(poId, '60'); nextInvoices++; },
        PenerimaanTable: { ajax: { reload() { reloads++; } } },
        Swal: { DismissReason: { cancel: 'cancel' }, fire(...args) { alerts.push(args); return Promise.resolve(dialogResult); } },
        $(selector) {
            const element = {
                val(value) {
                    if (value === undefined) return fields.get(selector) || '';
                    fields.set(selector, value);
                    return element;
                },
                filter() { return element; },
                trigger() { return element; },
                text() { return element; },
                addClass() { return element; },
                removeClass() { return element; },
                prop(name, value) {
                    if (selector === '#submitPenerimaanForm, #submitPenerimaanNextInvoice') buttonsDisabled = value;
                    return element;
                },
                on(event, handler) {
                    if (selector === '#penerimaanForm' && event === 'submit') submit = handler;
                    if (selector === '#penerimaanModal' && event === 'hide.bs.modal') hide = handler;
                    return element;
                },
                one(event, handler) { hiddenCallbacks.push(handler); return element; },
                modal(action) {
                    if (action === 'hide') {
                        let prevented = false;
                        hide?.({ preventDefault() { prevented = true; } });
                        if (!prevented) closed++;
                    }
                    return element;
                },
            };
            return element;
        },
    });
    context.$.ajax = options => requests.push(options);
    for (const name of ['isUrgentReceipt', 'penerimaanJsonPayload', 'showReceiptSaveError']) {
        const start = source.indexOf(`        function ${name}(`);
        if (start < 0) continue;
        const end = source.indexOf('\n        }', start) + '\n        }'.length;
        vm.runInContext(source.slice(start, end), context);
    }
    const start = source.indexOf("        $('#penerimaanForm').on('submit'");
    const end = source.indexOf('\n\n        window.editPenerimaan', start);
    vm.runInContext(source.slice(start, end), context);
    const hideStart = source.indexOf("        $('#penerimaanModal').on('hide.bs.modal'");
    if (hideStart >= 0) {
        const hideEnd = source.indexOf('\n        });', hideStart) + '\n        });'.length;
        vm.runInContext(source.slice(hideStart, hideEnd), context);
    }

    return {
        context, fields, alerts, requests,
        dialogResult(value) { dialogResult = value; },
        submit(submitter = 'submitPenerimaanForm') {
            submit({ preventDefault() {}, originalEvent: { submitter: { id: submitter } } });
        },
        finish() {
            requests.at(-1).complete();
            hiddenCallbacks.splice(0).forEach(callback => callback());
        },
        finishDialog() {
            alerts.at(-1)[0].didClose?.();
        },
        tryClose() {
            let prevented = false;
            hide?.({ preventDefault() { prevented = true; } });
            return prevented;
        },
        closed: () => closed,
        nextInvoices: () => nextInvoices,
        reloads: () => reloads,
        buttonsDisabled: () => buttonsDisabled,
    };
}

for (const id of ['', '17']) {
    test(`urgent receipt ${id ? 'update' : 'creation'} can submit without an invoice`, () => {
        const form = receiptSave({ id, purchaseType: 'urgent', serialized: 'nomor_faktur=&tanggal_faktur=' });
        form.fields.set('input[name="nomor_faktur"]', '');
        form.fields.set('input[name="tanggal_faktur"]', '');
        form.submit();
        assert.equal(form.requests.length, 1);
        assert.equal(form.requests[0].type, id ? 'PUT' : 'POST');
        assert.equal(form.alerts.length, 0);
        assert.equal(JSON.parse(form.requests[0].data).nomor_faktur, '');
    });

    test(`regular receipt ${id ? 'update' : 'creation'} still requires invoice number and date`, () => {
        for (const field of ['nomor_faktur', 'tanggal_faktur']) {
            const form = receiptSave({ id });
            form.fields.set(`input[name="${field}"]`, '');
            form.submit();
            assert.equal(form.requests.length, 0);
            assert.equal(form.alerts[0][0].title, 'Faktur belum lengkap');
        }
    });
}

test('invoice requirements and progress follow the selected purchase type', () => {
    const state = new Map();
    const steps = new Map();
    const context = vm.createContext({
        currentReceiptPo: { jenis_pembelian: 'urgent' },
        supplierCompensationAvailable: 0,
        collectReceiveStats: () => ({ itemCount: 1, invalidRows: 0 }),
        setProgressStep(selector, status, label) { steps.set(selector, { status, label }); },
        setInvoiceLockState() {}, invoiceLockMessage() {}, updateReceiveGuidance() {},
        $(selector) {
            const element = {
                val: () => selector === '#purchase_order_id' ? '60' : '',
                is: () => false,
                prop(name, value) { state.set(`${selector}:${name}`, value); return element; },
                text(value) { state.set(`${selector}:text`, value); return element; },
                toggleClass(name, value) { state.set(`${selector}:${name}`, value); return element; },
            };
            return element;
        },
    });
    for (const name of ['isUrgentReceipt', 'updateInvoiceRequirement', 'updateFormProgress']) {
        const start = source.indexOf(`        function ${name}(`);
        const end = source.indexOf('\n        }', start) + '\n        }'.length;
        vm.runInContext(source.slice(start, end), context);
    }

    context.updateInvoiceRequirement();
    context.updateFormProgress();
    assert.equal(state.get('#receiveInvoiceNumber, #receiveInvoiceDateInput:required'), false);
    assert.equal(state.get('#receiveInvoiceOptionalNotice:d-none'), false);
    assert.equal(steps.get('#receiveStepInvoice').status, 'is-complete');
    assert.equal(steps.get('#receiveStepInvoice').label, 'Faktur opsional');

    context.currentReceiptPo = { jenis_pembelian: 'purchase_order' };
    context.updateInvoiceRequirement();
    context.updateFormProgress();
    assert.equal(state.get('#receiveInvoiceNumber, #receiveInvoiceDateInput:required'), true);
    assert.equal(state.get('#receiveInvoiceOptionalNotice:d-none'), true);
    assert.equal(steps.get('#receiveStepInvoice').status, 'is-active');
});

test('a late PB preview cannot overwrite PBM or an existing receipt number', () => {
    const requests = [];
    const fields = new Map([['#purchase_order_id', ''], ['#penerimaan_id', '']]);
    const context = vm.createContext({
        $(selector) {
            return { val(value) {
                if (value === undefined) return fields.get(selector);
                fields.set(selector, value);
            } };
        },
    });
    context.$.get = (url, data, callback) => requests.push({ data, callback });
    const start = source.indexOf('        function previewReceiptNumber(');
    const end = source.indexOf('\n        }', start) + '\n        }'.length;
    vm.runInContext(source.slice(start, end), context);
    context.previewReceiptNumber();
    fields.set('#purchase_order_id', '60');
    context.previewReceiptNumber();
    assert.equal(requests[1].data.purchase_order_id, '60');
    requests[1].callback('PBM-2026-10-0001');
    requests[0].callback('PB-2026-10-0001');
    assert.equal(fields.get('#nomor_penerimaan'), 'PBM-2026-10-0001');
    fields.set('#penerimaan_id', '17');
    fields.set('#nomor_penerimaan', 'PBM-2026-10-0017');
    requests[1].callback('PBM-2026-10-0001');
    assert.equal(fields.get('#nomor_penerimaan'), 'PBM-2026-10-0017');
});

for (const [label, mode, button, id] of [
    ['single invoice draft', 'single', 'submitPenerimaanForm', ''],
    ['split invoice draft', 'split', 'submitPenerimaanForm', ''],
    ['split and next invoice', 'split', 'submitPenerimaanNextInvoice', ''],
    ['draft update', '', 'submitPenerimaanForm', '17'],
]) {
    test(`${label} only closes on a confirmed receipt response`, () => {
        const form = receiptSave({ mode, id });
        form.submit(button);
        assert.equal(form.requests.length, 1);
        assert.equal(form.requests[0].type, id ? 'PUT' : 'POST');
        form.requests[0].success({ status: 'success', message: 'Tersimpan',
            data: { id: id || 17, nomor_penerimaan: 'PB-2026-10-0017' } });
        form.finish();
        assert.equal(form.closed(), 1);
        assert.equal(form.reloads(), 1);
        assert.equal(form.nextInvoices(), button === 'submitPenerimaanNextInvoice' ? 1 : 0);
        assert.equal(form.alerts[0][0].icon, 'success');
        assert.equal(form.buttonsDisabled(), false);
    });

    test(`${label} retains the form for an HTML page or incomplete success response`, () => {
        for (const response of [
            '<!DOCTYPE html><html>Login or validation redirect</html>',
            null, {}, { status: 'error', message: 'Ditolak' },
            { status: 'success' }, { status: 'success', data: { id: 17 } },
            { status: 'success', data: { id: 0, nomor_penerimaan: 'PB-INVALID' } },
            { status: 'success', data: { id: 17, nomor_penerimaan: ' ' } },
            { status: 'success', data: { id: 17, nomor_penerimaan: {} } },
        ]) {
            const form = receiptSave({ mode, id });
            form.submit(button);
            form.requests[0].success(response);
            form.finish();
            assert.equal(form.closed(), 0);
            assert.equal(form.reloads(), 0);
            assert.equal(form.nextInvoices(), 0);
            assert.equal(form.alerts[0][0].icon, 'error');
            assert.equal(form.fields.get('input[name="nomor_faktur"]'), 'INV-TEST');
            assert.equal(form.buttonsDisabled(), false);
        }
    });
}

test('99 PO rows are sent as JSON with every parallel field and the invoice fields after them', () => {
    const values = new URLSearchParams();
    const row = {
        purchase_order_detail_id: '100', obat_id: '5', qty_diterima: '1',
        stok_batch_id: '', no_batch: 'BATCH-A&B + 1', expired_date: '21-10-2027',
        harga_beli: '1234.56', diskon_1: '10', diskon_2: '5', diskon_3: '2', ppn: '11',
    };
    for (let index = 0; index < 99; index++) {
        for (const [name, value] of Object.entries(row)) values.append(`${name}[]`, value);
    }
    values.append('nomor_faktur', 'INV-99');
    values.append('tanggal_faktur', '21-10-2026');
    const form = receiptSave({ serialized: values.toString() });
    form.submit();
    const request = form.requests[0];
    assert.equal(request.contentType, 'application/json; charset=UTF-8');
    assert.equal(request.dataType, 'json');
    assert.equal(request.headers.Accept, 'application/json');
    const payload = JSON.parse(request.data);
    for (const [name, value] of Object.entries(row)) {
        assert.deepEqual(payload[name], Array(99).fill(value));
    }
    assert.equal(payload.nomor_faktur, 'INV-99');
    assert.equal(payload.tanggal_faktur, '21-10-2026');
});

test('validation, expired sessions, parser errors and network failures retain the form', () => {
    for (const [xhr, status, message] of [
        [{ status: 422, responseJSON: { errors: { no_batch: ['Nomor batch wajib diisi.'] } } }, 'error', /Nomor batch/],
        [{ status: 401 }, 'error', /sesi|masuk/i],
        [{ status: 419 }, 'error', /sesi|masuk/i],
        [{ status: 200, responseText: '<html>Redirect</html>' }, 'parsererror', /belum.*dipastikan|belum.*terkonfirmasi/i],
        [{ status: 0 }, 'error', /belum.*dipastikan|belum.*terkonfirmasi/i],
        [{ status: 500 }, 'error', /belum.*dipastikan|belum.*terkonfirmasi/i],
    ]) {
        const form = receiptSave({ mode: 'split' });
        form.submit('submitPenerimaanNextInvoice');
        form.requests[0].error(xhr, status);
        form.finish();
        assert.equal(form.closed(), 0);
        assert.equal(form.nextInvoices(), 0);
        assert.equal(form.buttonsDisabled(), false);
        assert.match(form.alerts[0][0].text, message);
    }
});

test('a pending save cannot be submitted again or closed', () => {
    const form = receiptSave();
    form.submit();
    form.submit();
    assert.equal(form.requests.length, 1);
    assert.equal(form.buttonsDisabled(), true);
    assert.equal(form.tryClose(), true);
    form.requests[0].error({ status: 422, responseJSON: { message: 'Periksa data' } }, 'error');
    form.finish();
    assert.equal(form.tryClose(), false);
});

for (const [label, id] of [['new receipt', ''], ['draft edit', '17']]) {
    test(`${label} waits for the discard dialog to release scroll before hiding its parent modal`, async () => {
        const form = receiptSave({ id });
        form.context.receiptDirty = true;
        assert.equal(form.tryClose(), true);
        await Promise.resolve();
        form.finishDialog();
        assert.equal(form.closed(), 0);
        assert.equal(form.context.receiptDirty, true);
        assert.equal(form.fields.get('input[name="nomor_faktur"]'), 'INV-TEST');

        form.dialogResult({ dismiss: 'cancel' });
        assert.equal(form.tryClose(), true);
        await Promise.resolve();
        // SweetAlert resolves its result before its closing animation and scroll cleanup finish.
        assert.equal(form.closed(), 0);
        assert.equal(form.context.receiptDirty, true);
        form.finishDialog();
        assert.equal(form.closed(), 1);
        assert.equal(form.context.receiptDirty, false);
        assert.equal(form.requests.length, 0);
    });
}

test('dismissing the unsaved dialog without choosing discard keeps the form open', async () => {
    for (const dismiss of ['backdrop', 'esc', 'close', undefined]) {
        const form = receiptSave({ id: '17' });
        form.context.receiptDirty = true;
        form.dialogResult({ dismiss });
        assert.equal(form.tryClose(), true);
        await Promise.resolve();
        form.finishDialog();
        assert.equal(form.closed(), 0);
        assert.equal(form.context.receiptDirty, true);
        assert.equal(form.fields.get('input[name="nomor_faktur"]'), 'INV-TEST');
    }
});
