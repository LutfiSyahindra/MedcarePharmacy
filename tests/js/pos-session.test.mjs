import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import '../../public/assets/js/pos-session.js';

const { create } = globalThis.PosSession;
const payment = { url: '/pos/complete', method: 'POST', data: '{"items":[1]}' };

function harness(overrides = {}) {
    let time = 0;
    const sent = [], tokens = [], states = [];
    let refreshes = 0;
    const session = create({
        userId: 7,
        token: 'page-token',
        now: () => time,
        refreshRequest: async () => { refreshes++; return { user_id: 7, token: `token-${refreshes}` }; },
        sendRequest: async options => { sent.push(options); return { transaction: { id: 12 } }; },
        onToken: token => tokens.push(token),
        onState: state => states.push(state),
        ...overrides
    });
    return { session, sent, tokens, states, advance: ms => { time += ms; }, refreshes: () => refreshes };
}

test('refresh before saving after a long pause, and share concurrent session checks', async () => {
    const h = harness();
    await Promise.all([h.session.refresh(), h.session.refresh(), h.session.request(payment)]);
    assert.equal(h.refreshes(), 1);
    assert.equal(h.sent[0].headers['X-CSRF-TOKEN'], 'token-1');
    assert.equal(h.sent[0].headers.Accept, 'application/json');
    assert.equal(h.sent[0].dataType, 'json');
    h.advance(3 * 60 * 60 * 1000);
    await h.session.request(payment);
    assert.equal(h.refreshes(), 2);
    assert.equal(h.sent[1].headers['X-CSRF-TOKEN'], 'token-2');
});

test('a CSRF rejection refreshes the token and sends the identical payment once more', async () => {
    const sent = [];
    const h = harness({ sendRequest: async options => {
        sent.push(options);
        if (sent.length === 1) throw { status: 419 };
        return { transaction: { id: 12 } };
    } });
    await h.session.request(payment);
    assert.equal(h.refreshes(), 2);
    assert.equal(sent.length, 2);
    assert.equal(sent[0].data, sent[1].data);
    assert.equal(sent[0].url, sent[1].url);
    assert.equal(sent[0].headers['X-CSRF-TOKEN'], 'token-1');
    assert.equal(sent[1].headers['X-CSRF-TOKEN'], 'token-2');
});

test('a repeated CSRF rejection stops after one replay', async () => {
    let sent = 0;
    const h = harness({ sendRequest: async () => { sent++; throw { status: 419 }; } });
    await assert.rejects(h.session.request(payment), error => error.status === 419);
    assert.equal(sent, 2);
    assert.equal(h.session.state, 'stale');
});

test('network errors, timeouts, expired login and server errors never replay a payment', async () => {
    for (const status of [0, 401, 403, 422, 500, 502, 504]) {
        let sent = 0;
        const h = harness({ sendRequest: async () => { sent++; throw { status }; } });
        await assert.rejects(h.session.request(payment), error => error.status === status);
        assert.equal(sent, 1);
        assert.equal(h.refreshes(), 1);
        if (status === 401) assert.equal(h.session.state, 'expired');
    }
});

test('expired sessions prevent saving, and the same cashier can resume after login', async () => {
    let loggedIn = false;
    const h = harness({ refreshRequest: async () => {
        if (!loggedIn) throw { status: 401 };
        return { user_id: 7, token: 'new-login-token' };
    } });
    await assert.rejects(h.session.request(payment), error => error.status === 401);
    assert.equal(h.session.state, 'expired');
    assert.equal(h.sent.length, 0);
    loggedIn = true;
    await h.session.refresh();
    await h.session.request(payment);
    assert.equal(h.session.state, 'ready');
    assert.equal(h.sent[0].headers['X-CSRF-TOKEN'], 'new-login-token');
});

test('logging into a different account never installs its token or sends the pending payment', async () => {
    const h = harness({ refreshRequest: async () => ({ user_id: 8, token: 'other-account' }) });
    await assert.rejects(h.session.request(payment), error => error.code === 'account_changed');
    assert.equal(h.session.state, 'account_changed');
    assert.deepEqual(h.tokens, []);
    assert.equal(h.sent.length, 0);
});

test('login expiry or an account change during CSRF recovery prevents replay', async () => {
    for (const accountChanged of [false, true]) {
        let sent = 0, refreshes = 0;
        const h = harness({
            refreshRequest: async () => {
                if (++refreshes === 1) return { user_id: 7, token: 'initial' };
                if (accountChanged) return { user_id: 8, token: 'other-account' };
                throw { status: 401 };
            },
            sendRequest: async () => { sent++; throw { status: 419 }; }
        });
        await assert.rejects(h.session.request(payment), error => error.status === (accountChanged ? 403 : 401));
        assert.equal(sent, 1);
    }
});

test('a malformed refresh response or lost connection can recover on the next heartbeat', async () => {
    let refreshes = 0;
    const h = harness({ refreshRequest: async () => {
        if (++refreshes === 1) return '<html>login</html>';
        if (refreshes === 2) throw { status: 0, statusText: 'timeout' };
        return { user_id: 7, token: 'reconnected' };
    } });
    await assert.rejects(h.session.refresh());
    assert.equal(h.session.state, 'unavailable');
    await assert.rejects(h.session.refresh());
    assert.equal(h.sent.length, 0);
    await h.session.refresh();
    assert.equal(h.session.state, 'ready');
});

test('the POS renews on its timer, focus, visibility and reconnect without resubmitting payments', async () => {
    const source = fs.readFileSync(new URL('../../resources/views/medcare/menu/penjualan/pos/jsMain.blade.php', import.meta.url), 'utf8');
    const start = source.indexOf('        function keepPosSessionAlive(');
    const end = source.indexOf('        function posAjax(', start);
    const events = {}, intervals = [];
    let refreshes = 0;
    const context = {
        posSession: { refresh: async () => { refreshes++; } },
        posSessionInterval: 60000,
        navigator: { onLine: true },
        window: { addEventListener: (event, handler) => { events[event] = handler; } },
        document: { visibilityState: 'hidden', addEventListener: (event, handler) => { events[event] = handler; } },
        setInterval: (handler, delay) => intervals.push({ handler, delay }),
        $: () => ({ on() {} })
    };
    vm.runInNewContext(source.slice(start, end), context);
    assert.equal(refreshes, 1);
    assert.equal(intervals[0].delay, 60000);
    for (let minute = 0; minute < 180; minute++) intervals[0].handler();
    assert.equal(refreshes, 181);
    events.visibilitychange();
    assert.equal(refreshes, 181);
    context.document.visibilityState = 'visible';
    events.visibilitychange();
    events.focus();
    events.online();
    assert.equal(refreshes, 184);
    context.navigator.onLine = false;
    intervals[0].handler();
    assert.equal(refreshes, 184);
});
