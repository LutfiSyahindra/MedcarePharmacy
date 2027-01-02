import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/penjualan/pos/jsMain.blade.php', import.meta.url), 'utf8');
const start = source.indexOf('function itemDiscount(');
const end = source.indexOf('function itemUnitOptions(', start);
assert.ok(start >= 0 && end > start);
const context = vm.createContext({
    Intl,
    formatNumber: value => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(value),
    escapeHtml: value => String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]),
});
vm.runInContext(source.slice(start, end), context);

function render(item) {
    const before = JSON.stringify(item);
    const html = context.cartPriceHtml(item);
    assert.equal(JSON.stringify(item), before, 'Displaying a discount must not change the cart or apply it again.');
    return html;
}

test('ordinary items show their price without a misleading strike or discount badge', () => {
    const html = render({ subtotal_gross: 2000, allocations: [{ subtotal_gross: 2000, subtotal_sebelum_diskon: 2000, diskon_persen: 0 }] });
    assert.match(html, /Rp\s*2\.000/);
    assert.doesNotMatch(html, /<del|<small/);
});

test('customer discounts show the original total, actual price and saving without applying the discount twice', () => {
    const item = { subtotal_gross: 19181, allocations: [{ qty_stok: 2, subtotal_gross: 19181, subtotal_sebelum_diskon: 22400, diskon_persen: 14.5, diskon_untuk: 'pasien' }] };
    const html = render(item);
    assert.match(html, /<del[^>]*>Rp\s*22\.400<\/del>/);
    assert.match(html, /pos-line-total">Rp\s*19\.181/);
    assert.match(html, /Diskon produk 14,5%/);
    assert.match(html, /Hemat Rp\s*3\.219/);
    assert.equal(context.itemNet(item), 19181);
});

test('pharmacy purchase discounts are not advertised as customer discounts', () => {
    const html = render({ subtotal_gross: 11200, allocations: [{ subtotal_gross: 11200, subtotal_sebelum_diskon: 11200, diskon_persen: 14.5, diskon_untuk: 'apotek' }] });
    assert.doesNotMatch(html, /<del|Diskon produk|Hemat/);
});

test('manual percentage and nominal reductions use the actual capped discount', () => {
    const html = render({ subtotal_gross: 1000, diskon_percent: 10, diskon_nominal: 50 });
    assert.match(html, /<del[^>]*>Rp\s*1\.000<\/del>/);
    assert.match(html, /pos-line-total">Rp\s*850/);
    assert.match(html, /Hemat Rp\s*150/);
    const capped = render({ subtotal_gross: 1000, diskon_percent: 100, diskon_nominal: 500 });
    assert.match(capped, /pos-line-total">Rp\s*0/);
    assert.match(capped, /Hemat Rp\s*1\.000/);
});

test('a product discount and an extra cart discount show their combined monetary saving', () => {
    const item = { subtotal_gross: 1600, diskon_percent: 10, allocations: [{ subtotal_gross: 1600, subtotal_sebelum_diskon: 2000, diskon_persen: 20, diskon_untuk: 'pasien' }] };
    const html = render(item);
    assert.match(html, /Diskon produk 20% \+ Diskon tambahan/);
    assert.match(html, /pos-line-total">Rp\s*1\.440/);
    assert.match(html, /Hemat Rp\s*560/);
    assert.equal(context.itemNet(item), 1440);
});

test('mixed batch discounts do not display one rate for the whole line', () => {
    const html = render({ subtotal_gross: 2800, allocations: [
        { subtotal_gross: 800, subtotal_sebelum_diskon: 1000, diskon_persen: 20 },
        { subtotal_gross: 2000, subtotal_sebelum_diskon: 2000, diskon_persen: 0 },
    ] });
    assert.match(html, /Diskon produk per batch/);
    assert.match(html, /Hemat Rp\s*200/);
    assert.doesNotMatch(html, /Diskon produk 20%/);
});

test('unrecoverable original prices at 100 percent discount never invent a crossed price', () => {
    const html = render({ subtotal_gross: 100, allocations: [{ subtotal_gross: 100, subtotal_sebelum_diskon: null, diskon_persen: 100 }] });
    assert.match(html, /Diskon produk 100%/);
    assert.doesNotMatch(html, /<del|Hemat|NaN|Infinity/);
});

test('legacy cart allocations still support manual discount and fractional currency', () => {
    const html = render({ subtotal_gross: 9590.5, diskon_percent: 10, allocations: [{ subtotal_gross: 9590.5 }] });
    assert.match(html, /<del[^>]*>Rp\s*9\.590,5<\/del>/);
    assert.match(html, /pos-line-total">Rp\s*8\.631,45/);
    assert.match(html, /Diskon 10%/);
    assert.match(html, /Hemat Rp\s*959,05/);
});
