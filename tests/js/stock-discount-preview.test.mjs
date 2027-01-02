import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const main = fs.readFileSync(new URL('../../resources/views/medcare/menu/stok/jsMain.blade.php', import.meta.url), 'utf8');
const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/stok/jsDiscount.blade.php', import.meta.url), 'utf8');
const formatters = main.slice(main.indexOf('function formatNumber('), main.indexOf('function formatDate('));
const helpers = main.slice(main.indexOf('function otherCostAddition('), main.indexOf('let StockTable ='));
const renderer = source.slice(source.indexOf('function stockDiscountPreviewRows('), source.indexOf("$('#stockDiscountReferences').select2"));

function render(row) {
    const context = vm.createContext({
        Intl,
        escapeHtml: value => String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        })[character]),
    });
    vm.runInContext(formatters + helpers + renderer, context);
    return context.stockDiscountPreviewRows([row]);
}

const row = {
    nama_obat: 'ONEMED LANCETS', kode_obat: 'DISC-001', no_batch: 'BATCH-001', nomor_penerimaan: 'PB-001',
    satuan: 'Pieces', manual_price: true, changed: true,
    before: { qty: 100, diskon_untuk: 'pasien', harga_beli: 76.5, harga_jual: 500 },
    after: { qty: 100, diskon_untuk: 'apotek', harga_beli: 85, harga_jual: 500 },
    units_after: [
        { nama: 'Pieces', is_stock: true, konversi: 1, harga_jual: 500 },
        { nama: 'Box', is_stock: false, konversi: 100, harga_jual: 9660 },
    ],
};

test('posted discount preview shows both recipients, changed HPP and preserved independent unit prices', () => {
    const html = render(row);
    assert.match(html, /Pasien/);
    assert.match(html, /Apotek/);
    assert.match(html, /76,50/);
    assert.match(html, /&rarr; <strong>Rp\s*85<\/strong>/);
    assert.match(html, /<strong>Pieces: Rp\s*500<\/strong>/);
    assert.match(html, /<strong>Box: Rp\s*9\.660<\/strong>/);
    assert.match(html, /Harga manual dipertahankan/);
    assert.doesNotMatch(html, /Sebelumnya/);
});

test('automatic repricing is explicit while already matching rows are marked unchanged', () => {
    const html = render({ ...row, manual_price: false, changed: true,
        before: { ...row.before, harga_jual: 96.6 }, after: { ...row.after, harga_jual: 106.8 },
        units_after: [{ ...row.units_after[0], harga_jual: 106.8 }],
    });
    assert.doesNotMatch(html, /Sudah sesuai/);
    assert.match(html, /Sebelumnya Rp\s*96,60/);
    assert.match(html, /106,80/);
    assert.doesNotMatch(html, /Harga manual dipertahankan/);
    const unchanged = render({ ...row, changed: false, after: { ...row.before } });
    assert.match(unchanged, /Sudah sesuai/);
    assert.doesNotMatch(unchanged, /Sebelumnya/);
});

test('medicine names, batch references and unit names are escaped in the preview', () => {
    const html = render({ ...row, nama_obat: '<img src=x onerror=alert(1)>', no_batch: '<script>bad()</script>',
        units_after: [{ ...row.units_after[0], nama: '<b>Pieces</b>' }],
    });
    assert.doesNotMatch(html, /<img|<script|<b>Pieces/);
    assert.match(html, /&lt;img/);
    assert.match(html, /&lt;script/);
});
