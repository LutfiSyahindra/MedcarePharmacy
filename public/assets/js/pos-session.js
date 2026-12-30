(function (root) {
    'use strict';

    function create({ userId, token, refreshRequest, sendRequest, intervalMs = 60000,
        onToken = () => {}, onState = () => {}, now = Date.now }) {
        let state = 'checking';
        let lastRefresh = -Infinity;
        let pendingRefresh = null;

        function setState(value) {
            if (state === value) return;
            state = value;
            onState(value);
        }

        function recordFailure(error) {
            if (error.code === 'account_changed') setState('account_changed');
            else if (error.status === 401) setState('expired');
            else if (error.status === 419) setState('stale');
            else if (!error.status || error.status >= 500 || error.statusText === 'parsererror') setState('unavailable');
        }

        function refresh() {
            if (pendingRefresh) return pendingRefresh;

            pendingRefresh = Promise.resolve().then(refreshRequest).then(session => {
                if (session?.user_id == null || typeof session?.token !== 'string' || !session.token) {
                    throw { status: 0, statusText: 'parsererror' };
                }
                if (String(session?.user_id) !== String(userId)) {
                    throw { status: 403, code: 'account_changed', responseJSON: {
                        message: 'Akun login berubah. Masuk kembali dengan akun kasir semula untuk melanjutkan.'
                    } };
                }
                token = session.token;
                onToken(token);
                lastRefresh = now();
                setState('ready');
                return session;
            }).catch(error => {
                recordFailure(error);
                throw error;
            }).finally(() => { pendingRefresh = null; });

            return pendingRefresh;
        }

        function send(options) {
            return sendRequest({
                ...options,
                dataType: 'json',
                headers: { ...options.headers, Accept: 'application/json', 'X-CSRF-TOKEN': token }
            });
        }

        async function request(options) {
            if (state !== 'ready' || now() - lastRefresh >= intervalMs) await refresh();

            try {
                return await send(options);
            } catch (error) {
                // A 419 is rejected before the controller runs. Never replay a
                // payment after a timeout, lost connection, or server error.
                if (error.status === 419) {
                    await refresh();
                    try {
                        return await send(options);
                    } catch (retryError) {
                        recordFailure(retryError);
                        throw retryError;
                    }
                }
                recordFailure(error);
                throw error;
            }
        }

        return { refresh, request, get state() { return state; } };
    }

    root.PosSession = { create };
})(globalThis);
