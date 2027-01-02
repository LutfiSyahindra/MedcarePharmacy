import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/penjualan/pos/historyJs.blade.php', import.meta.url), 'utf8');

function fragment(start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first);
    return source.slice(first, last);
}

function rendering() {
    const context = vm.createContext({
        Intl,
        paymentMethods: { tunai: 'Tunai', transfer: 'Transfer', instansi: 'Instansi' },
        formatNumber: value => String(value),
    });
    vm.runInContext(fragment('function escapeHtml(', 'function formatCurrency('), context);
    vm.runInContext(fragment('function correctionCurrency(', "$(document).on('click', '[data-edit-payments]'"), context);
    return context;
}

test('only original POS payments have editable methods and amounts remain display text', () => {
    const context = rendering();
    const html = context.paymentCorrectionForm({
        id: 9, can_correct_payments: true, cashier_shift: { shift_number: 'KS-001' },
        payments: [
            { id: 1, amount: 100000, metode: 'instansi', can_correct: true },
            { id: 2, amount: 20000, metode: 'transfer', can_correct: false },
            { id: 3, amount: 0, metode: 'instansi', can_correct: false },
        ],
    });
    assert.match(html, /data-payment-id="1" data-expected-method="instansi"/);
    assert.match(html, /value="instansi" selected/);
    assert.match(html, /maxlength="1000" required/);
    assert.doesNotMatch(html, /correctPayment2|correctPayment3|type="number"/);
    assert.equal(context.paymentCorrectionForm({ can_correct_payments: false }), '');
});

test('correction history escapes user text and preserves fractional currency', () => {
    const context = rendering();
    const html = context.paymentCorrectionHistory({ payment_corrections: [{
        corrected_by: '<img src=x onerror=alert(1)>', corrected_at: '01/01/2027 20:00',
        reason: '<script>alert(1)</script>',
        changes: [{ from_method: 'instansi', to_method: 'tunai', amount: 100000 }],
        shift_before: { expected_cash: 520908.64 }, shift_after: { expected_cash: 620908.64 },
    }] });
    assert.doesNotMatch(html, /<img|<script>/);
    assert.match(html, /&lt;script&gt;/);
    assert.match(html, /520\.908,64/);
    assert.match(html, /620\.908,64/);
    assert.equal(context.paymentCorrectionHistory({}), '');
});

function submission({ reason = 'Salah metode', methods = ['tunai', 'transfer'] } = {}) {
    const state = { sent: [], errors: '', disabled: false, reloads: 0, rendered: [], reason };
    const selects = methods.map((value, index) => ({
        value, dataset: { paymentId: String(index + 1), expectedMethod: ['instansi', 'transfer'][index] },
    }));
    const error = {
        prop() { return this; },
        text(value) { state.errors = value; return this; },
    };
    const controls = { prop(name, value) { state.disabled = value; return this; } };
    const button = { text() { return this; }, html() { return this; } };
    const form = {
        data() { return 9; },
        find(selector) {
            if (selector === '[data-payment-id]') return { toArray: () => selects };
            if (selector === '#paymentCorrectionError') return error;
            if (selector === 'button, select, textarea') return controls;
            if (selector === '[type="submit"]') return button;
            throw new Error(`Unexpected form selector: ${selector}`);
        },
    };
    const document = {};
    let submit;
    const $ = selector => {
        if (selector === document) return { on(event, target, handler) { submit = handler; } };
        if (selector === form) return form;
        if (selector === '#paymentCorrectionReason') return { val: () => state.reason };
        if (selector === '[data-edit-payments]') return { trigger() {} };
        throw new Error(`Unexpected selector: ${selector}`);
    };
    $.ajax = options => {
        state.sent.push(JSON.parse(JSON.stringify(options)));
        const deferred = {};
        for (const name of ['done', 'fail', 'always']) {
            deferred[name] = handler => { state[name] = handler; return deferred; };
        }
        return deferred;
    };
    const context = vm.createContext({
        $, document, paymentCorrectionPending: false, selectedTransaction: { id: 9 },
        urls: { correctPayments: '/pos/:id/payments' },
        renderTransactionDetail: transaction => state.rendered.push(transaction),
        HistoryTable: { ajax: { reload() { state.reloads++; } } }, Swal: { fire() {} },
    });
    vm.runInContext(fragment("$(document).on('submit', '#paymentCorrectionForm'", 'function renderTransactionDetail('), context);
    return { state, context, submit: () => submit.call(form, { preventDefault() {} }) };
}

test('saving sends only changed payment methods, their original values and the reason', () => {
    const h = submission();
    h.submit();
    assert.deepEqual(h.state.sent, [{
        url: '/pos/9/payments', type: 'PUT',
        data: { reason: 'Salah metode', payments: [{ id: 1, expected_metode: 'instansi', metode: 'tunai' }] },
    }]);
    assert.equal(h.state.disabled, true);
});

test('blank reasons and unchanged forms do not send a correction', () => {
    for (const options of [{ reason: '  ' }, { methods: ['instansi', 'transfer'] }]) {
        const h = submission(options);
        h.submit();
        assert.equal(h.state.sent.length, 0);
        assert.ok(h.state.errors.length > 0);
        assert.equal(h.state.disabled, false);
    }
});

test('duplicate submissions are blocked and failures preserve the form for a retry', () => {
    const h = submission();
    h.submit();
    h.submit();
    assert.equal(h.state.sent.length, 1);
    h.state.fail({ responseJSON: { errors: { payments: ['Metode sudah berubah.'] } } });
    h.state.always();
    assert.equal(h.state.disabled, false);
    assert.equal(h.state.errors, 'Metode sudah berubah.');
    assert.equal(h.state.reason, 'Salah metode');
    h.submit();
    assert.deepEqual(h.state.sent[1], h.state.sent[0]);
});

test('success replaces the open detail with server totals and reloads history once', () => {
    const h = submission();
    h.submit();
    const transaction = { id: 9, cashier_shift: { expected_cash: 620908.64 } };
    h.state.done({ transaction, message: 'Tersimpan' });
    h.state.always();
    assert.equal(h.state.rendered[0], transaction);
    assert.equal(h.context.selectedTransaction, transaction);
    assert.equal(h.state.reloads, 1);
    assert.equal(h.state.disabled, false);
});

test('a delayed save does not replace another transaction opened while saving', () => {
    const h = submission();
    h.submit();
    h.context.selectedTransaction = { id: 10 };
    h.state.done({ transaction: { id: 9 }, message: 'Tersimpan' });
    h.state.always();
    assert.equal(h.state.rendered.length, 0);
    assert.equal(h.context.selectedTransaction.id, 10);
    assert.equal(h.state.reloads, 1);
});
