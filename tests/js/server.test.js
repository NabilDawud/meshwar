import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { ask } from '../../resources/js/server.js';

const realFetch = globalThis.fetch;

afterEach(() => {
    globalThis.fetch = realFetch;
    delete globalThis.document;
});

function serverAnswers(status, body) {
    const requests = [];
    globalThis.fetch = async (url, options) => {
        requests.push({ url, ...options });

        return new Response(typeof body === 'string' ? body : JSON.stringify(body), { status });
    };

    return requests;
}

test('a good answer carries its data and no problem', async () => {
    serverAnswers(200, { ok: true, vehicles: [] });

    const answer = await ask('GET', '/api/vehicles');

    assert.deepEqual(answer, { ok: true, status: 200, isRefused: false, isSignedOut: false, problem: null, data: { ok: true, vehicles: [] } });
});

test('a refusal carries the reason of the server', async () => {
    serverAnswers(422, { ok: false, error: 'لا توجد مقاعد' });

    const answer = await ask('POST', '/api/bookings', {});

    assert.equal(answer.isRefused, true);
    assert.equal(answer.problem, 'لا توجد مقاعد');
});

test('a wrong form carries the message of its check', async () => {
    serverAnswers(422, { message: 'التاريخ مضى', errors: {} });

    const answer = await ask('POST', '/api/bookings', {});

    assert.equal(answer.problem, 'التاريخ مضى');
});

for (const status of [401, 419]) {
    test(`an expired session (${status}) asks to sign in again and refuses nothing`, async () => {
        serverAnswers(status, { message: 'Unauthenticated.' });

        const answer = await ask('POST', '/api/bookings', {});

        assert.equal(answer.isSignedOut, true);
        assert.equal(answer.isRefused, false);
        assert.match(answer.problem, /سجّل الدخول/);
    });
}

for (const status of [408, 429, 500, 502, 503]) {
    test(`a passing problem (${status}) is no refusal and shows no English`, async () => {
        serverAnswers(status, { message: 'Server Error' });

        const answer = await ask('POST', '/api/bookings', {});

        assert.equal(answer.ok, false);
        assert.equal(answer.isRefused, false);
        assert.doesNotMatch(answer.problem, /[a-z]/i);
    });
}

test('the details of a server error are not shown to people', async () => {
    serverAnswers(500, { error: 'SQLSTATE[HY000]' });

    const answer = await ask('POST', '/api/bookings', {});

    assert.doesNotMatch(answer.problem, /[a-z]/i);
});

test('too many tries carries the advice of the server', async () => {
    serverAnswers(429, { error: 'انتظر دقيقة' });

    const answer = await ask('POST', '/api/bookings', {});

    assert.equal(answer.problem, 'انتظر دقيقة');
});

test('a page of a proxy is no answer from us, whatever its status', async () => {
    for (const status of [200, 404]) {
        serverAnswers(status, '<html>not us</html>');

        const answer = await ask('POST', '/api/bookings', {});

        assert.equal(answer.ok, false);
        assert.equal(answer.isRefused, false);
    }
});

test('something that is gone says so in Arabic', async () => {
    serverAnswers(404, { message: 'No query results for model.' });

    const answer = await ask('POST', '/api/requests/9/offers', {});

    assert.equal(answer.isRefused, true);
    assert.doesNotMatch(answer.problem, /[a-z]/i);
});

test('no internet is no refusal', async () => {
    globalThis.fetch = async () => {
        throw new TypeError('Failed to fetch');
    };

    const answer = await ask('POST', '/api/bookings', {});

    assert.equal(answer.status, 0);
    assert.equal(answer.isRefused, false);
    assert.match(answer.problem, /الإنترنت/);
});

test('a page left open since the last sign-in still sends the newest form token', async () => {
    globalThis.document = { cookie: 'a=b; XSRF-TOKEN=new%3Dtoken; c=d' };
    const requests = serverAnswers(200, { ok: true });

    await ask('POST', '/api/bookings', { seats: 1 });

    assert.equal(requests[0].headers['X-XSRF-TOKEN'], 'new=token');
    assert.equal(requests[0].headers.Accept, 'application/json');
    assert.equal(requests[0].body, '{"seats":1}');
});
