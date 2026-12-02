const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname,
    '../../resources/views/medcare/menu/pembelianPenerimaan/penerimaan/jsMain.blade.php'), 'utf8');

function pricing() {
    const context = vm.createContext({
        Intl, Number, Math, Map,
        window: { matchMedia: () => ({ matches: true }) },
    });
    for (const name of ['roundMoney', 'formatRupiah', 'formatDecimal', 'escapeHtml',
        'receiptSellingPrice', 'receiptSellingPricePayload', 'renderHargaJualPreview']) {
        const start = source.indexOf(`        function ${name}(`);
        assert.ok(start >= 0, `Function ${name} exists`);
        const end = source.indexOf('\n        }', start) + '\n        }'.length;
        vm.runInContext(source.slice(start, end), context);
    }
    return context;
}

const item = {
    detail_id: 7, nama_obat: 'Obat Uji', satuan_terkecil: 'PCS', satuan_beli: 'BOX',
    harga_jual: 11438.6, total_harga_jual: 114386, qty_satuan_terkecil: 10,
};
const preview = { header: { jenis_pembelian: 'urgent', diskon_untuk: 'pasien' }, details: [item] };
const plain = value => JSON.parse(JSON.stringify(value));

test('margin mode always uses the current calculated price and ignores a manual draft', () => {
    const context = pricing();
    const selected = context.receiptSellingPrice(item, { mode: 'margin', harga_jual: '1' });
    assert.equal(selected.price, 11438.6);
    assert.equal(selected.total, 114386);
    assert.deepEqual(plain(context.receiptSellingPricePayload(preview, {})), {
        selling_prices: [{ detail_id: 7, mode: 'margin' }],
    });
});

test('manual price is final per stock unit, including cents and zero', () => {
    const context = pricing();
    assert.deepEqual(plain(context.receiptSellingPrice(item, { mode: 'manual', harga_jual: '12500.25' })), {
        mode: 'manual', price: 12500.25, total: 125002.5, valid: true,
    });
    assert.equal(context.receiptSellingPrice(item, { mode: 'manual', harga_jual: '0' }).valid, true);
    assert.equal(context.receiptSellingPrice(item, { mode: 'manual', harga_jual: '123.455' }).price, 123.46);
});

test('posting rejects an empty, negative, nonnumeric, infinite or oversized manual price', () => {
    const context = pricing();
    for (const value of ['', ' ', null, undefined, '-1', 'NaN', 'Infinity', '10000000000000']) {
        assert.throws(() => context.receiptSellingPricePayload(preview, {
            7: { mode: 'manual', harga_jual: value },
        }), /Isi harga jual manual yang valid untuk Obat Uji/);
    }
});

test('mixed price choices submit only manual amounts and retain the latest margin calculation', () => {
    const context = pricing();
    const mixed = { ...preview, details: [item, { ...item, detail_id: 8 }] };
    assert.deepEqual(plain(context.receiptSellingPricePayload(mixed, {
        7: { mode: 'manual', harga_jual: '12500.25' }, 8: { mode: 'margin', harga_jual: '1' },
    })), { selling_prices: [
        { detail_id: 7, mode: 'manual', harga_jual: 12500.25 }, { detail_id: 8, mode: 'margin' },
    ] });
    const updated = { ...item, harga_jual: 15000, total_harga_jual: 150000 };
    assert.equal(context.receiptSellingPrice(updated, { mode: 'manual', harga_jual: '12500.25' }).price, 12500.25);
    assert.equal(context.receiptSellingPrice(updated, { mode: 'margin', harga_jual: '1' }).price, 15000);
});

test('urgent preview displays editable choices, stock unit and the selected manual total', () => {
    const context = pricing();
    const html = context.renderHargaJualPreview(preview, { 7: { mode: 'manual', harga_jual: '12500.25' } });
    assert.match(html, /value="manual" selected/);
    assert.match(html, /value="12500.25" required/);
    assert.match(html, /per PCS/);
    assert.match(html, /Harga final diisi manual/);
    assert.match(html, /125\.002,5/);
    assert.match(html, /<details class="receive-posting-details" open>/);
    const escaped = context.renderHargaJualPreview(preview, { 7: { mode: 'manual', harga_jual: '\"><script>' } });
    assert.doesNotMatch(escaped, /<script>/);
    assert.match(escaped, /Lengkapi harga jual manual/);
});

test('regular PO receipt keeps its existing preview and sends no price overrides', () => {
    const context = pricing();
    const regular = { ...preview, header: { ...preview.header, jenis_pembelian: 'purchase_order' } };
    assert.deepEqual(plain(context.receiptSellingPricePayload(regular, {
        7: { mode: 'manual', harga_jual: '1' },
    })), {});
    assert.doesNotMatch(context.renderHargaJualPreview(regular), /receive-selling-mode|receive-selling-manual/);
});
