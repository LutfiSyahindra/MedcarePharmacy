import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/pembelianPenerimaan/pembelian/jsMain.blade.php', import.meta.url), 'utf8');

function numberingForm() {
    const fields = new Map();
    function $(selector) {
        if (!fields.has(selector)) {
            fields.set(selector, {
                value: '', attributes: {}, properties: {}, label: '',
                val(value) { if (!arguments.length) return this.value; this.value = value; return this; },
                attr(name, value) { this.attributes[name] = value; return this; },
                prop(name, value) { this.properties[name] = value; return this; },
                text(value) { this.label = value; return this; }
            });
        }
        return fields.get(selector);
    }
    const state = {
        $, kind: 'purchase_order', distributor: '12', manual: '0', editMode: false,
        currentPoNumberMode: null, currentPoDistributorId: null, poNumberRequestSequence: 0,
        requests: [],
        isUrgentPurchase() { return state.kind === 'urgent'; },
        DistributorSelect: {
            val: () => state.distributor,
            find: () => ({ data: () => state.manual })
        }
    };
    $.get = (url, data) => new Promise(resolve => state.requests.push({ data, resolve }));
    const functions = source.slice(source.indexOf('        function selectedDistributorUsesManualPoNumber()'),
        source.indexOf('        // --- Setup CSRF'));
    Object.assign(state, new Function('environment', `with (environment) { ${functions}; return {
        update: updatePurchaseOrderNumberMode, generate: generateAutomaticPurchaseOrderNumber
    }; }`)(state));
    state.field = $('#pembelianForm input[name="no_po"]');
    return state;
}

const settle = () => new Promise(resolve => setImmediate(resolve));

test('urgent purchases request a PEM preview and ignore a distributor manual-number setting', async () => {
    const form = numberingForm();
    form.kind = 'urgent';
    form.manual = '1';
    form.update();
    assert.equal(form.field.properties.readonly, true);
    assert.deepEqual(form.requests[0].data, { jenis_pembelian: 'urgent' });
    assert.match(form.$('#purchaseNumberModeDescription').label, /PEM/);
    form.requests[0].resolve('PEM-2026-10-0001');
    await settle();
    assert.equal(form.field.value, 'PEM-2026-10-0001');
    form.editMode = true;
    form.update();
    assert.equal(form.requests.length, 1);
    assert.equal(form.field.value, 'PEM-2026-10-0001');
});

test('switching purchase type rejects a late PO preview and retains manual numbering for regular PO', async () => {
    const form = numberingForm();
    form.update();
    assert.deepEqual(form.requests[0].data, { jenis_pembelian: 'purchase_order' });
    form.kind = 'urgent';
    form.update();
    assert.equal(form.requests.length, 2);
    form.requests[1].resolve('PEM-2026-10-0001');
    await settle();
    form.requests[0].resolve('PO-2026-10-0001');
    await settle();
    assert.equal(form.field.value, 'PEM-2026-10-0001');
    form.kind = 'purchase_order';
    form.manual = '1';
    form.update();
    assert.equal(form.field.properties.readonly, false);
    assert.equal(form.field.value, '');
    assert.equal(form.requests.length, 2);
});

test('purchase kind and status filters compose in AJAX requests and reset together', () => {
    const handlers = new Map();
    const state = {
        purchaseKindFilter: '', purchaseMedicineId: '7', purchaseMedicineSearch: 'Obat',
        purchaseDateStart: '2026-10-01', purchaseDateEnd: '2026-10-31',
        purchaseSearchTimer: null, status: '', searchValue: '', requests: [], clearTimeout,
        clearPurchaseDateFilter() { state.purchaseDateStart = ''; state.purchaseDateEnd = ''; },
        $(selector) {
            return {
                on(event, ...args) { handlers.set(`${selector}:${event}`, args.at(-1)); return this; },
                removeClass() { return this; }, addClass() { return this; }, attr() { return this; },
                val() { return this; }, trigger() { return this; }, closest() { return this; },
                data(key) { return selector[key]; }
            };
        }
    };
    const ajaxStart = source.indexOf('                data: function(request) {') + '                data: function(request) {'.length;
    const ajaxBody = source.slice(ajaxStart, source.indexOf('                },', ajaxStart));
    const requestData = new Function('environment', `with (environment) { return function(request) { ${ajaxBody} }; }`)(state);
    const table = {
        ajax: { reload() { const request = {}; requestData(request); state.requests.push(request); } },
        search(value) { state.searchValue = value; return this; },
        column() { return { search(value) { state.status = value; return table; } }; },
        draw() { this.ajax.reload(); }
    };
    state.PembelianTable = table;
    const events = source.slice(source.indexOf("        $('#resetPurchaseFilters').on('click'"),
        source.indexOf('        function formatDateParameter('));
    new Function('environment', `with (environment) { ${events} }`)(state);
    const kindClick = handlers.get('.purchase-filter-chip[data-purchase-kind]:click');
    const statusClick = handlers.get('.purchase-filter-chip[data-status]:click');
    kindClick.call({ 'purchase-kind': 'urgent' });
    statusClick.call({ status: 'draft' });
    assert.equal(state.purchaseKindFilter, 'urgent');
    assert.equal(state.status, 'draft');
    assert.deepEqual(state.requests.at(-1), {
        jenis_pembelian: 'urgent', medicine_id: '7', date_start: '2026-10-01', date_end: '2026-10-31'
    });
    kindClick.call({ 'purchase-kind': 'purchase_order' });
    assert.equal(state.status, 'draft');
    assert.equal(state.requests.at(-1).jenis_pembelian, 'purchase_order');
    handlers.get('#resetPurchaseFilters:click')();
    assert.equal(state.status, '');
    assert.deepEqual(state.requests.at(-1), { jenis_pembelian: '', medicine_id: '', date_start: '', date_end: '' });
});
