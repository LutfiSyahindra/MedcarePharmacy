import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/stok/jsMain.blade.php', import.meta.url), 'utf8');
const formatters = source.slice(source.indexOf('function formatNumber('), source.indexOf('function formatDate('));
const helpers = source.slice(source.indexOf('function otherCostAddition('), source.indexOf('let StockTable ='));
const editor = source.slice(source.indexOf('window.ubahHargaBatch ='), source.indexOf('const mutationModes ='));

function openEditor() {
    const elements = {};
    for (const [id, value] of Object.entries({
        swalSatuanHarga: '38', swalMetodeHarga: 'manual', swalHargaJualBaru: '500',
        swalAlasanHarga: 'Harga eceran dan box terpisah', swalHargaSekarang: '', swalMarginHargaInfo: '',
    })) {
        elements[id] = { value, textContent: '', readOnly: false, listeners: {},
            classList: { add() {}, remove() {} }, focus() {},
            addEventListener(event, callback) { this.listeners[event] = callback; },
        };
    }
    const row = {
        id: 1232, nama_obat: 'ONEMED BLOOD LANCETS', no_batch: 'T251102', satuan: 'Pieces',
        harga_jual: 500, harga_jual_margin: 96.6, margin_faktor_jual: 1.2,
        margin_harga_beli_include_ppn: 76.5, biaya_lain: 4.8, margin_has_margin: true,
        margin_reference: 'ALKES',
        selling_units: [
            { satuan_id: 38, nama: 'Pieces', konversi: 1, is_stock: true, harga_jual: 500 },
            { satuan_id: 41, nama: 'Box', konversi: 100, is_stock: false, harga_jual: 9660 },
        ],
    };
    let dialog;
    const context = vm.createContext({
        Intl, Map, window: {}, document: { getElementById: id => elements[id] },
        escapeHtml: value => String(value ?? '').replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
        BatchTable: { rows: () => ({ data: () => ({ toArray: () => [row] }) }) },
        Swal: { fire(options) { dialog = options; return { then() {} }; }, showValidationMessage() {} },
    });
    vm.runInContext(formatters + helpers + editor, context);
    context.window.ubahHargaBatch(1232);
    dialog.didOpen();
    const change = (id, value, event = 'change') => {
        elements[id].value = value;
        elements[id].listeners[event]?.call(elements[id]);
    };
    return { elements, row, dialog, change, context };
}

test('the price editor switches between independent retail and package totals', () => {
    const { elements, change, dialog } = openEditor();
    assert.equal(Number(elements.swalHargaJualBaru.value), 500);
    change('swalSatuanHarga', '41');
    assert.equal(Number(elements.swalHargaJualBaru.value), 9660);
    assert.match(elements.swalHargaSekarang.textContent, /per Box/);
    const payload = dialog.preConfirm();
    assert.equal(payload.satuan_id, '41');
    assert.equal(payload.harga_jual_baru, 9660);
    change('swalSatuanHarga', '38');
    assert.equal(Number(elements.swalHargaJualBaru.value), 500);
});

test('manual values are retained per unit when switching units or price methods', () => {
    const { elements, change } = openEditor();
    change('swalHargaJualBaru', '600', 'input');
    change('swalSatuanHarga', '41');
    change('swalHargaJualBaru', '10000', 'input');
    change('swalMetodeHarga', 'margin');
    assert.equal(Number(elements.swalHargaJualBaru.value), 9660);
    assert.equal(elements.swalHargaJualBaru.readOnly, true);
    change('swalMetodeHarga', 'manual');
    assert.equal(Number(elements.swalHargaJualBaru.value), 10000);
    change('swalSatuanHarga', '38');
    assert.equal(Number(elements.swalHargaJualBaru.value), 600);
});

test('margin requests include the chosen unit and leave price calculation to the server', () => {
    const { change, dialog } = openEditor();
    change('swalSatuanHarga', '41');
    change('swalMetodeHarga', 'margin');
    const payload = dialog.preConfirm();
    assert.equal(payload.metode_harga, 'margin');
    assert.equal(payload.satuan_id, '41');
    assert.equal(payload.harga_jual_baru, undefined);
});

test('the table labels costs as included and displays the package price separately', () => {
    const { context, row } = openEditor();
    assert.match(context.otherCostAddition(4.8), /Termasuk biaya lain Rp\s*4,80/);
    assert.doesNotMatch(context.otherCostAddition(4.8), /\+Rp/);
    const prices = context.sellingUnitPrices(row);
    assert.match(prices, /<strong>Pieces: Rp\s*500<\/strong>/);
    assert.match(prices, /<strong>Box: Rp\s*9\.660<\/strong>/);
    assert.doesNotMatch(prices, /text-muted|stock-unit-amount|<div/);
    assert.equal(context.otherCostAddition(0), '');
});

test('the stock value shows both alternatives with clear unit labels and bold amounts', () => {
    const { context } = openEditor();
    const html = context.sellingValuesCell([
        { nama: 'Pieces', is_stock: true, qty_satuan: 100, nilai_jual: 50000 },
        { nama: 'Box', is_stock: false, qty_satuan: 1, nilai_jual: 9660 },
    ]);
    assert.match(html, /<strong>Pieces: Rp\s*50\.000<\/strong>/);
    assert.match(html, /<strong>Box: Rp\s*9\.660<\/strong>/);
    assert.match(html, /Setara 1 Box/);
    assert.doesNotMatch(html, /text-muted|59\.660|stock-unit-amount|<div/);
});

test('partial packages are labelled as equivalent stock, and summary coverage is explicit', () => {
    const { context } = openEditor();
    const partial = context.sellingValuesCell([{ nama: 'Box', is_stock: false, qty_satuan: 1.5, nilai_jual: 14490 }]);
    assert.match(partial, /Setara 1,5 Box/);
    assert.match(partial, /14\.490/);
    const summary = context.sellingValuesCell([{ nama: 'Box', is_stock: false, qty_satuan: null, jumlah_barang: 2, nilai_jual: 30000 }]);
    assert.match(summary, /2 barang yang memiliki satuan Box/);
});
