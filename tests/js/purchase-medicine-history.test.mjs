import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import '../../public/assets/js/purchase-order-entry.js';

const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/pembelianPenerimaan/pembelian/partials/historyScript.blade.php', import.meta.url), 'utf8');
const main = fs.readFileSync(new URL('../../resources/views/medcare/menu/pembelianPenerimaan/pembelian/jsMain.blade.php', import.meta.url), 'utf8');
const escaping = main.slice(main.indexOf('function escapeHtml('), main.indexOf('function getInitials('));
const example = {
    medicine_id: 1, medicine_name: 'Obat Riwayat', medicine_code: 'MED-01',
    supplier_id: 7, can_create_po: true, conversion: 100,
    id: 1, supplier: 'Distributor Sehat', branch: 'Cabang Utama', date: '2026-10-01',
    quantity: 2.5, purchase_unit: 'Box', stock_unit: 'Tablet', price: 1500.5,
    discounts: [10, 5, 2], effective_discount: 16.21, discount_per_unit: 243.23,
    discount_total: 608.08, net_price: 1257.27, net_stock_price: 12.57, tax_percent: 11,
    receipt_number: 'PB-001', invoice_number: 'INV-001', po_number: 'PO-001', batch: 'B-001',
};

function harness() {
    const nodes = new Map();
    const requests = [];
    const transfers = [];
    const home = { appendChild(element) { element.parentElement = this; } };
    const body = { scrollTop: 20 };
    const dialog = {
        parentElement: home, open: false, events: {},
        showModal() { this.open = true; },
        close() { this.open = false; this.events.close(); },
        addEventListener(event, handler) { this.events[event] = handler; },
        querySelector() { return body; },
    };
    const document = { getElementById: () => dialog };
    function $(selector) {
        if (selector?.val) return selector;
        if (!nodes.has(selector)) {
            const node = {
                value: '', content: '', options: [], properties: {}, attributes: {}, classes: new Set(), events: {},
                val(value) { if (arguments.length === 0) return this.value; this.value = value; return this; },
                text(value) { this.content = value; return this; },
                html(value) { this.content = value; return this; },
                empty() { this.content = ''; this.options = []; this.value = ''; return this; },
                append(option) { this.options.push(option); if (option.selected) this.value = option.value; return this; },
                trigger(event) { this.events[event]?.call(this); return this; },
                select2(options) { if (typeof options === 'object') this.select2Options = options; else this.select2Action = options; return this; },
                hasClass(value) { return this.classes.has(value); },
                find() { return { length: this.options.length }; },
                one(event, handler) { this.events[event] = handler; return this; },
                modal(action) {
                    this.classes[action === 'show' ? 'add' : 'delete']('show');
                    if (action === 'show') this.events['show.bs.modal']?.();
                    this.events[action === 'show' ? 'shown.bs.modal' : 'hidden.bs.modal']?.();
                    return this;
                },
                attr(key, value) { this.attributes[key] = value; return this; },
                prop(key, value) { this.properties[key] = value; return this; },
                addClass(value) { this.classes.add(value); return this; },
                removeClass(value) { this.classes.delete(value); return this; },
                toggleClass(value, active) { this.classes[active ? 'add' : 'delete'](value); return this; },
                on(event, ...args) { this.events[event] = args.at(-1); return this; },
            };
            nodes.set(selector, node);
        }
        return nodes.get(selector);
    }
    $.ajax = options => {
        const request = {
            options, aborted: false,
            abort() { this.aborted = true; options.error({}, 'abort'); options.complete(); },
            succeed(response) { options.success(response); options.complete(); },
            fail(status = 500) { options.error({ status }, 'error'); options.complete(); },
        };
        requests.push(request);
        return request;
    };
    const distributor = $('#poDistributor');
    distributor.options = [{ value: '7' }];
    const context = vm.createContext({
        $, document, Intl, purchaseSaveInProgress: false, medicineCatalogById: new Map(), medicineUnitCache: new Map(),
        purchaseAddingItems: false, purchaseLoadingDetails: false, purchaseEntrySession: 1,
        purchaseHistoryOpening: false, editMode: false, purchaseCreateKind: 'purchase_order',
        purchaseRecoveryStore: { read: () => null }, purchaseDistributorsRequest: Promise.resolve(),
        DistributorSelect: distributor, isUrgentPurchase: () => false,
        getMedicineCatalog: async () => {}, preloadMedicineUnits: async () => {}, currentDetailMedicineIds: () => new Set(),
        appendPurchaseEntries: async entries => { transfers.push(entries); },
        Swal: { fire: options => { transfers.push(options); } },
        formatRupiah: globalThis.PurchaseOrderEntry.formatMoney,
        Option: class { constructor(text, value, defaultSelected = false, selected = false) { Object.assign(this, { text, value, defaultSelected, selected }); } },
    });
    vm.runInContext(escaping + source, context);
    const opener = {
        isConnected: true, focused: false,
        closest: () => null,
        focus() { this.focused = true; },
    };
    const response = (data = [example], pagination = {}) => ({
        medicine: { id: 1, name: 'Obat Riwayat', code: 'MED-01' }, data,
        pagination: { current_page: 1, last_page: 2, total: 11, from: 1, to: 10, ...pagination },
    });
    return { context, $, dialog, requests, opener, home, response, body, transfers, distributor };
}

test('cards escape stored text and show Indonesian currency, units and sequential discounts', () => {
    const { context } = harness();
    const html = context.medicineHistoryCard({
        ...example, supplier: '<img src=x onerror=alert(1)>', invoice_number: '<script>alert(1)</script>',
        medicine_name: '<script>medicine</script>', medicine_code: '<img src=x>',
        purchase_unit: '"><svg onload=alert(1)>', stock_unit: '<b>Tablet</b>',
    });
    assert.doesNotMatch(html, /<img|<script>|<svg|<b>Tablet/);
    assert.match(html, /&lt;img/);
    assert.match(html, /&lt;script&gt;/);
    assert.match(html, /&lt;script&gt;medicine/);
    assert.match(html, /Rp\s1\.500,50/);
    assert.match(html, /Rp\s1\.257,27/);
    assert.match(html, /Rp\s12,57/);
    assert.match(html, /<b>10%<\/b>.*&rarr;.*<b>5%<\/b>.*&rarr;.*<b>2%<\/b>/);
    assert.match(html, /2,5/);
    assert.match(html, /Belum termasuk PPN 11%/);
});

test('free items and purchases without discount stay visible without duplicate stock unit prices', () => {
    const { context } = harness();
    const html = context.medicineHistoryCard({ ...example, price: 0, net_price: 0, discounts: [0, 0, 0], stock_unit: 'Box' });
    assert.match(html, /Tanpa diskon/);
    assert.match(html, /Rp\s0/);
    assert.doesNotMatch(html, /Setara/);
});

test('opening inside a purchase modal preserves its focus boundary and close aborts pending requests', () => {
    const { context, $, dialog, home, opener, requests, response } = harness();
    const modal = { appendChild(element) { element.parentElement = this; } };
    opener.closest = () => modal;
    context.openMedicineHistory(1, opener);
    assert.equal(dialog.parentElement, modal);
    assert.equal(dialog.open, true);
    assert.equal(requests[0].options.data.medicine_id, '1');
    assert.equal(requests[0].options.data.page, 1);
    dialog.close();
    assert.equal(requests[0].aborted, true);
    assert.equal(dialog.parentElement, home);
    assert.equal(opener.focused, true);
    requests[0].succeed(response());
    assert.equal($('#medicineHistoryList').content, '');
});

test('Escape stays within history so the underlying purchase form remains open', () => {
    const { dialog } = harness();
    let stopped = false;
    let prevented = false;
    dialog.events.keydown({
        key: 'Escape', stopPropagation() { stopped = true; }, preventDefault() { prevented = true; },
    });
    assert.equal(stopped, true);
    assert.equal(prevented, false);
});

test('switching medicines ignores delayed success and error responses from the old request', () => {
    const { context, $, opener, requests, response } = harness();
    context.openMedicineHistory(1, opener);
    context.openMedicineHistory(2, opener);
    assert.equal(requests[0].aborted, true);
    const current = response([{ ...example, supplier: 'Pemasok Kedua' }]);
    current.medicine.name = 'Obat Kedua';
    requests[1].succeed(current);
    requests[0].succeed(response());
    requests[0].fail();
    assert.equal($('#medicinePurchaseHistoryTitle').content, 'Obat Kedua');
    assert.match($('#medicineHistoryList').content, /Pemasok Kedua/);
    assert.equal($('#medicineHistoryStatus').content, '');
    assert.equal($('#medicineHistoryList').attributes['aria-busy'], 'false');
});

test('empty results, request failures, retry and pagination update the current medicine', () => {
    const { context, $, opener, requests, response, body } = harness();
    context.openMedicineHistory(1, opener);
    requests[0].fail();
    assert.match($('#medicineHistoryStatus').content, /gagal dimuat/);
    $('#retryMedicineHistory').events.click();
    assert.equal(requests[1].options.data.page, 1);
    requests[1].succeed(response());
    assert.equal($('#previousMedicineHistory').properties.disabled, true);
    assert.equal($('#nextMedicineHistory').properties.disabled, false);
    assert.equal(body.scrollTop, 0);
    $('#nextMedicineHistory').events.click();
    assert.equal(requests[2].options.data.page, 2);
    assert.equal(requests[2].options.data.medicine_id, '1');
    requests[2].succeed(response([example], { current_page: 2, from: 11, to: 11 }));
    assert.equal($('#nextMedicineHistory').properties.disabled, true);
    assert.match($('#medicineHistoryCount').content, /11-11 dari 11/);
    $('#previousMedicineHistory').events.click();
    requests[3].succeed(response([], { total: 0, last_page: 1, from: null, to: null }));
    assert.match($('#medicineHistoryStatus').content, /Tidak ada riwayat pembelian yang cocok/);
    assert.equal($('#medicineHistoryCount').content, '0 hasil');
});

test('the main entry opens all medicines immediately and resets earlier filters', () => {
    const { context, $, opener, requests, response } = harness();
    $('#openMedicinePurchaseHistory').events.click.call(opener);
    assert.equal(requests[0].options.data.medicine_id, undefined);
    assert.equal(requests[0].options.data.page, 1);
    const allMedicines = response([example, { ...example, id: 2, medicine_name: 'Obat Kedua', supplier: 'Distributor Kedua' }]);
    allMedicines.medicine = null;
    requests[0].succeed(allMedicines);
    assert.match($('#medicinePurchaseHistoryTitle').content, /Semua Obat/);
    assert.match($('#medicineHistoryList').content, /Obat Riwayat/);
    assert.match($('#medicineHistoryList').content, /Obat Kedua/);
    assert.match($('#medicineHistoryList').content, /Distributor Kedua/);
    context.openMedicineHistory(1, opener);
    $('#medicineHistoryDistributor').val('9').trigger('change');
    $('#openMedicinePurchaseHistory').events.click.call(opener);
    assert.equal(requests.at(-1).options.data.distributor_id, undefined);
    assert.equal($('#medicineHistoryDistributor').value, null);
    context.openMedicineHistory(1, opener);
    $('#showAllMedicineHistory').events.click();
    assert.equal(requests.at(-1).options.data.medicine_id, undefined);
    assert.equal($('#medicineHistorySearch').value, null);
});

test('medicine and distributor filters combine, reset pagination, persist on later pages and clear together', () => {
    const { context, $, opener, requests, response } = harness();
    context.openMedicineHistory(null, opener);
    const allMedicines = response([example], { current_page: 2 });
    allMedicines.medicine = null;
    requests[0].succeed(allMedicines);
    $('#medicineHistoryDistributor').val('7').trigger('change');
    assert.equal(requests[1].options.data.distributor_id, '7');
    assert.equal(requests[1].options.data.page, 1);
    assert.equal(requests[1].options.data.medicine_id, undefined);
    $('#medicineHistorySearch').val('1').trigger('change');
    assert.equal(requests[2].options.data.distributor_id, '7');
    assert.equal(requests[2].options.data.medicine_id, '1');
    assert.equal(requests[2].options.data.page, 1);
    requests[2].succeed(response());
    $('#nextMedicineHistory').events.click();
    assert.equal(requests[3].options.data.distributor_id, '7');
    assert.equal(requests[3].options.data.medicine_id, '1');
    assert.equal(requests[3].options.data.page, 2);
    $('#resetMedicineHistorySearch').events.click();
    assert.equal(requests[4].options.data.distributor_id, undefined);
    assert.equal(requests[4].options.data.medicine_id, undefined);
    assert.equal(requests[4].options.data.page, 1);
    assert.equal($('#medicineHistorySearch').value, null);
    assert.equal($('#medicineHistoryDistributor').value, null);
    assert.equal($('#resetMedicineHistorySearch').properties.disabled, true);
});

test('dropdowns search names and codes with paginated options inside the dialog', () => {
    const { $ } = harness();
    for (const [selector, type] of [['#medicineHistorySearch', 'medicine'], ['#medicineHistoryDistributor', 'distributor']]) {
        const options = $(selector).select2Options;
        assert.equal(options.dropdownParent, $('#medicinePurchaseHistory'));
        assert.equal(options.allowClear, true);
        assert.equal(options.maximumInputLength, 150);
        assert.deepEqual(JSON.parse(JSON.stringify(options.ajax.data({ term: 'Nama atau kode', page: 2 }))), {
            type, search: 'Nama atau kode', page: 2,
        });
        assert.equal(options.ajax.data({}).page, 1);
        assert.equal(options.ajax.data({}).search, '');
    }
});

test('changing filters rejects stale results and closing history closes both dropdowns', () => {
    const { context, $, dialog, opener, requests, response } = harness();
    context.openMedicineHistory(null, opener);
    $('#medicineHistorySearch').val('2').trigger('change');
    assert.equal(requests[0].aborted, true);
    requests[0].succeed(response());
    assert.equal($('#medicineHistoryList').content, '');
    assert.equal(requests.length, 2);
    assert.equal(requests[1].options.data.medicine_id, '2');
    requests[1].succeed(response([], { total: 0, last_page: 1 }));
    assert.match($('#medicineHistoryStatus').content, /Tidak ada riwayat pembelian yang cocok/);
    $('#medicineHistoryDistributor').val('7').trigger('change');
    dialog.close();
    assert.equal(requests[2].aborted, true);
    assert.equal($('#medicineHistorySearch').select2Action, 'close');
    assert.equal($('#medicineHistoryDistributor').select2Action, 'close');
    assert.equal(requests.length, 3);
});

test('showing all medicines keeps the distributor filter and clearing either dropdown preserves the other', () => {
    const { context, $, opener, requests } = harness();
    context.openMedicineHistory(1, opener);
    $('#medicineHistoryDistributor').val('7').trigger('change');
    $('#showAllMedicineHistory').events.click();
    assert.equal(requests.at(-1).options.data.medicine_id, undefined);
    assert.equal(requests.at(-1).options.data.distributor_id, '7');
    $('#medicineHistorySearch').val('2').trigger('change');
    $('#medicineHistoryDistributor').val(null).trigger('change');
    assert.equal(requests.at(-1).options.data.medicine_id, '2');
    assert.equal(requests.at(-1).options.data.distributor_id, undefined);
    assert.equal($('#resetMedicineHistorySearch').properties.disabled, false);
});

test('saving blocks opening history', () => {
    const { context, dialog, opener } = harness();
    context.purchaseSaveInProgress = true;
    context.openMedicineHistory(null, opener);
    assert.equal(dialog.open, false);
});

function seedOrderCatalog(context) {
    context.medicineCatalogById.set('1', { id: 1, nama_obat: 'Obat Riwayat', harga_beli: 99999, satuan: { nama: 'Tablet' } });
    context.medicineCatalogById.set('2', { id: 2, nama_obat: 'Obat Kedua', harga_beli: 77777, satuan: { nama: 'Tablet' } });
    context.medicineUnitCache.set('1', [{ id: 31, konversi: 100, satuan: { nama: 'Box' } }]);
    context.medicineUnitCache.set('2', [{ id: 32, konversi: 100, satuan: { nama: 'Box' } }]);
}

test('selection spans pages and filters, replaces a repeated medicine and permits only one distributor per PO', () => {
    const { context, $, opener, requests, response } = harness();
    context.openMedicineHistory(null, opener);
    requests[0].succeed(response());
    context.toggleMedicineHistoryItem('1', true);
    assert.match($('#medicineHistorySelectedCount').content, /1 obat dipilih - Distributor Sehat/);
    const second = { ...example, id: 2, medicine_id: 2, medicine_name: 'Obat Kedua' };
    const replacement = { ...example, id: 3, price: 2000 };
    const otherSupplier = { ...second, id: 4, supplier_id: 8, supplier: 'Supplier Lain' };
    $('#medicineHistoryDistributor').val('7').trigger('change');
    requests[1].succeed(response([second, replacement, otherSupplier]));
    context.toggleMedicineHistoryItem('2', true);
    context.toggleMedicineHistoryItem('3', true);
    assert.match($('#medicineHistorySelectedCount').content, /2 obat dipilih/);
    context.toggleMedicineHistoryItem('4', true);
    assert.match($('#medicineHistoryOrderError').content, /satu distributor/);
    assert.match($('#medicineHistorySelectedCount').content, /2 obat dipilih/);
    assert.match(context.medicineHistoryCard(replacement), /checked/);
    assert.doesNotMatch(context.medicineHistoryCard(example), /\schecked/);
    assert.match(context.medicineHistoryCard(otherSupplier), /disabled/);
    $('#resetMedicineHistorySearch').events.click();
    assert.match($('#medicineHistorySelectedCount').content, /2 obat dipilih/);
    $('#clearMedicineHistorySelection').events.click();
    assert.equal($('#createPurchaseOrderFromHistory').properties.disabled, true);
    assert.doesNotMatch(context.medicineHistoryCard(otherSupplier), /disabled/);
});

test('history transfer uses the snapshot price, matching conversion, all discounts and tax with editable quantity one', () => {
    const { context } = harness();
    seedOrderCatalog(context);
    const [entry] = context.medicineHistoryOrderEntries([example]);
    assert.equal(entry.qty, 1);
    assert.equal(entry.price, 15.005);
    assert.equal(entry.unitId, 31);
    assert.deepEqual(Array.from(entry.discounts), [10, 5, 2]);
    assert.equal(entry.tax, 11);
    assert.equal(globalThis.PurchaseOrderEntry.calculateAmounts({ qty: entry.qty, price: entry.price, conversion: 100 }).unitPrice, example.price);
    const [free] = context.medicineHistoryOrderEntries([{ ...example, price: 0, discounts: [0, 0, 0], tax_percent: 0 }]);
    assert.equal(free.price, 0);
    assert.equal(free.tax, 0);
    assert.equal(context.medicineHistoryOrderEntries([example], new Set(['1'])).length, 0);
});

test('changed unit conversions retain the correct base price and invalid history or changed stock units block transfer', () => {
    const { context } = harness();
    seedOrderCatalog(context);
    context.medicineUnitCache.set('1', [{ id: 40, konversi: 10, satuan: { nama: 'Strip' } }]);
    const [entry] = context.medicineHistoryOrderEntries([example]);
    assert.equal(entry.unitId, undefined);
    assert.equal(entry.price, 15.005);
    assert.equal(globalThis.PurchaseOrderEntry.calculateAmounts({ qty: 1, price: entry.price, conversion: 10 }).unitPrice, 150.05);
    assert.throws(() => context.medicineHistoryOrderEntries([{ ...example, conversion: 0 }]), /konversi satuan/);
    assert.throws(() => context.medicineHistoryOrderEntries([{ ...example, price: -1 }]), /Harga/);
    assert.throws(() => context.medicineHistoryOrderEntries([{ ...example, can_create_po: false }]), /satu distributor/);
    context.medicineCatalogById.get('1').satuan.nama = 'Botol';
    assert.throws(() => context.medicineHistoryOrderEntries([example]), /Satuan dasar.*berubah/);
    context.medicineCatalogById.clear();
    assert.throws(() => context.medicineHistoryOrderEntries([example]), /master obat/);
});

test('creating from history opens a new normal PO with the distributor and selected entries without submitting', async () => {
    const { context, $, dialog, opener, requests, response, transfers, distributor } = harness();
    seedOrderCatalog(context);
    context.openMedicineHistory(null, opener);
    requests[0].succeed(response());
    context.toggleMedicineHistoryItem('1', true);
    $('#pembelianModalDetail').classes.add('show');
    $('#pembelianModal').events['show.bs.modal'] = () => {
        assert.equal(context.purchaseHistoryOpening, true);
        assert.equal(context.purchaseCreateKind, 'purchase_order');
        assert.equal(context.editMode, false);
    };
    await context.createPurchaseOrderFromHistory();
    assert.equal(dialog.open, false);
    assert.equal($('#pembelianModalDetail').hasClass('show'), false);
    assert.equal($('#pembelianModal').hasClass('show'), true);
    assert.equal(context.purchaseHistoryOpening, false);
    assert.equal(distributor.value, '7');
    assert.equal(transfers.length, 1);
    assert.equal(transfers[0][0].medicine.id, 1);
    assert.equal(transfers[0][0].price, 15.005);
    assert.equal($('#createPurchaseOrderFromHistory').properties.disabled, true);
    assert.equal(requests.length, 1);
});

test('adding to an open PO preserves the form and skips medicines already present', async () => {
    const { context, $, opener, requests, response, transfers, distributor } = harness();
    seedOrderCatalog(context);
    $('#pembelianModal').classes.add('show');
    distributor.val('7');
    context.editMode = true;
    context.currentDetailMedicineIds = () => new Set(['1']);
    context.openMedicineHistory(null, opener);
    requests[0].succeed(response([example, { ...example, id: 2, medicine_id: 2 }]));
    context.toggleMedicineHistoryItem('1', true);
    context.toggleMedicineHistoryItem('2', true);
    assert.equal($('#medicineHistoryOrderAction').content, 'Tambahkan ke PO');
    await context.createPurchaseOrderFromHistory();
    assert.equal(context.editMode, true);
    assert.equal(context.purchaseEntrySession, 1);
    assert.equal(transfers.length, 1);
    assert.deepEqual(Array.from(transfers[0], entry => entry.medicine.id), [2]);
});

test('pending recovery, a mismatched distributor and urgent purchases keep the selected history and form intact', async () => {
    for (const mode of ['recovery', 'distributor', 'urgent', 'unavailable']) {
        const { context, $, dialog, opener, requests, response, transfers, distributor } = harness();
        seedOrderCatalog(context);
        if (mode === 'recovery') context.purchaseRecoveryStore.read = () => ({ form: {} });
        if (mode === 'distributor' || mode === 'urgent') $('#pembelianModal').classes.add('show');
        if (mode === 'distributor') distributor.val('8');
        if (mode === 'urgent') context.isUrgentPurchase = () => true;
        if (mode === 'unavailable') distributor.options = [];
        context.openMedicineHistory(null, opener);
        requests[0].succeed(response());
        context.toggleMedicineHistoryItem('1', true);
        await context.createPurchaseOrderFromHistory();
        assert.equal(dialog.open, true, mode);
        assert.equal(transfers.length, 0, mode);
        assert.ok($('#medicineHistoryOrderError').content.length > 0, mode);
        assert.match($('#medicineHistorySelectedCount').content, /1 obat dipilih/, mode);
        assert.equal($('#createPurchaseOrderFromHistory').properties.disabled, false, mode);
    }
});

test('repeated clicks create only one populated form and Escape cannot interrupt its preparation', async () => {
    const { context, $, dialog, opener, requests, response, transfers } = harness();
    seedOrderCatalog(context);
    let finishLoading;
    context.getMedicineCatalog = () => new Promise(resolve => { finishLoading = resolve; });
    context.openMedicineHistory(null, opener);
    requests[0].succeed(response());
    context.toggleMedicineHistoryItem('1', true);
    const creating = context.createPurchaseOrderFromHistory();
    assert.equal($('#createPurchaseOrderFromHistory').properties.disabled, true);
    let prevented = false;
    dialog.events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    await context.createPurchaseOrderFromHistory();
    finishLoading();
    await creating;
    assert.equal(transfers.length, 1);
});

test('the real PO row appender writes historical prices, discounts and tax while preserving existing rows', async () => {
    const workflow = fs.readFileSync(new URL('../../resources/views/medcare/menu/pembelianPenerimaan/pembelian/partials/entryWorkflow.blade.php', import.meta.url), 'utf8');
    const appender = workflow.slice(workflow.indexOf('async function appendPurchaseEntries('), workflow.indexOf("$('#medicinePickerPrevious, #medicinePickerNext')"));
    function row(medicineId = '') {
        const item = { medicineId, fields: new Map(), metadata: new Map(), scrollIntoView() {} };
        item[0] = item;
        item.find = selector => ({
            owner: item,
            val(value) {
                if (!arguments.length) return selector === '[name="obat_id[]"]' ? item.medicineId : item.fields.get(selector);
                item.fields.set(selector, value);
                return this;
            },
            trigger() { return this; },
        });
        item.data = (key, value) => { item.metadata.set(key, value); return item; };
        return item;
    }
    const existing = row('1');
    existing.fields.set('.qty', 9);
    const blank = row();
    const rows = [existing, blank];
    let recalculations = 0;
    function $(target) {
        if (target?.find) return target;
        if (target === '#detail-wrapper .detail-item') return {
            filter(fn) { return { toArray() { return rows.filter(item => fn.call(item)); } }; },
        };
        return { prop() { return this; } };
    }
    const context = vm.createContext({
        $, purchaseAddingItems: false, purchaseSaveInProgress: false, purchaseEntrySession: 1,
        currentDetailMedicineIds: () => new Set(['1']),
        markPurchaseDirty() {}, updateUnitLoadingState() {}, clearPurchaseFilters() {}, closePurchaseAdjustments() {},
        preloadMedicineUnits: async () => {}, waitForPendingUnitRequests: async () => {},
        detailItemTemplate: () => row(),
        populateMedicineSelect(select, id, options) {
            assert.equal(options.preservePurchaseValues, true);
            select.owner.medicineId = String(id);
        },
        hitungTotal(immediate) { assert.equal(immediate, true); recalculations++; },
        document: {
            createDocumentFragment() { return { children: [], appendChild(item) { this.children.push(item); } }; },
            getElementById() { return { appendChild(fragment) { rows.push(...fragment.children); } }; },
        },
    });
    vm.runInContext(appender, context);
    await context.appendPurchaseEntries([
        { medicine: { id: 1 }, qty: 1, price: 999 },
        { medicine: { id: 2 }, qty: 1, price: 15.005, unitId: 31, discounts: [10, 5, 2], tax: 11 },
        { medicine: { id: 3 }, qty: 1, price: 0, discounts: [0, 0, 0], tax: 0 },
    ]);
    assert.equal(rows.length, 3);
    assert.equal(existing.fields.get('.qty'), 9);
    assert.equal(rows[1], blank);
    assert.equal(blank.medicineId, '2');
    assert.equal(blank.fields.get('.qty'), 1);
    assert.equal(blank.fields.get('.harga_estimasi_satuan'), 15.005);
    assert.equal(blank.metadata.get('satuan-terpilih'), 31);
    assert.deepEqual([1, 2, 3].map(index => blank.fields.get(`[name="diskon_${index}[]"]`)), [10, 5, 2]);
    assert.equal(blank.fields.get('.purchase-tax'), 11);
    assert.equal(rows[2].fields.get('.harga_estimasi_satuan'), 0);
    assert.equal(rows[2].fields.get('.purchase-tax'), 0);
    assert.equal(context.purchaseAddingItems, false);
    assert.equal(recalculations, 1);
});
