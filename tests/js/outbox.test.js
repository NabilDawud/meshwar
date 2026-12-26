import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Outbox } from '../../resources/js/outbox.js';

const saved = { ok: true, status: 201, isRefused: false, problem: null, data: { ok: true } };
const noInternet = { ok: false, status: 0, isRefused: false, problem: 'no internet', data: null };
const signedOut = { ok: false, status: 401, isRefused: false, isSignedOut: true, problem: 'signed out', data: {} };
const serverError = { ok: false, status: 500, isRefused: false, problem: 'server error', data: {} };
const tooMany = { ok: false, status: 429, isRefused: false, problem: 'too many', data: {} };
const full = { ok: false, status: 422, isRefused: true, problem: 'full', data: {} };

/** A phone: what it stores stays when the page closes, and its server gives the answers in turn. */
function phone(...answers) {
    const stored = new Map();
    const requests = [];
    const storage = {
        getItem: (key) => stored.get(key) ?? null,
        setItem: (key, value) => stored.set(key, value),
    };

    return {
        requests,
        storage,
        openPage: () => new Outbox(storage, async (url, body) => {
            requests.push({ url, ...body });

            return answers.length > 1 ? answers.shift() : answers[0];
        }),
    };
}

const booking = (details = {}) => ({
    label: 'booking',
    url: '/api/bookings',
    body: { route_id: 7, travel_date: '2027-01-04', seats: 2, pickup_stop: 'A', dropoff_stop: 'B', ...details },
});

test('something sent at once leaves the phone', async () => {
    const page = phone(saved).openPage();

    const answer = await page.add(booking());

    assert.equal(answer.ok, true);
    assert.deepEqual(page.items, []);
});

test('a booking made without internet keeps its date, stops and seats until it is sent', async () => {
    const rider = phone(noInternet, saved);
    await rider.openPage().add(booking());

    await rider.openPage().send();

    const { client_mutation_id: first, ...asked } = rider.requests[0];
    const { client_mutation_id: second, ...sent } = rider.requests[1];
    assert.deepEqual(sent, { url: '/api/bookings', route_id: 7, travel_date: '2027-01-04', seats: 2, pickup_stop: 'A', dropoff_stop: 'B' });
    assert.deepEqual(asked, sent);
    assert.ok(first);
    assert.equal(second, first, 'the server recognises a repeat by this mark');
});

test('several bookings wait beside each other', async () => {
    const rider = phone(noInternet);
    const page = rider.openPage();

    await page.add(booking({ travel_date: '2027-01-04' }));
    await page.add(booking({ travel_date: '2027-01-05' }));

    assert.deepEqual(rider.openPage().items.map((item) => item.body.travel_date), ['2027-01-04', '2027-01-05']);
});

for (const answer of [signedOut, serverError, tooMany, noInternet]) {
    test(`a booking keeps waiting and says why after: ${answer.problem}`, async () => {
        const rider = phone(noInternet, answer);
        await rider.openPage().add(booking());

        const page = rider.openPage();
        await page.send();

        assert.equal(page.items.length, 1);
        assert.equal(page.items[0].problem, answer.problem);
        assert.equal(page.items[0].isRefused, false);
    });
}

test('a waiting booking that the server refuses shows the reason, is not sent again and can be removed', async () => {
    const rider = phone(noInternet, full);
    const page = rider.openPage();
    await page.add(booking());

    await page.send();
    await page.send();

    assert.equal(rider.requests.length, 2);
    assert.equal(page.items[0].problem, 'full');
    assert.equal(page.items[0].isRefused, true);

    page.remove(page.items[0].id);

    assert.deepEqual(rider.openPage().items, []);
});

test('a refusal at the first try goes to the page that asked, and nothing stays behind', async () => {
    const page = phone(full).openPage();

    const answer = await page.add(booking());

    assert.equal(answer.isRefused, true);
    assert.deepEqual(page.items, []);
});

test('one item that keeps failing does not hold back the next one', async () => {
    const rider = phone(noInternet, noInternet, serverError, saved);
    const page = rider.openPage();
    await page.add(booking({ route_id: 1 }));
    await page.add(booking({ route_id: 2 }));

    await page.send();

    assert.deepEqual(page.items.map((item) => item.body.route_id), [1]);
});

test('without internet the rest is not tried, but everything is shown as waiting', async () => {
    const rider = phone(noInternet);
    rider.storage.setItem('mishwar_outbox', JSON.stringify([
        { ...booking(), id: '1', stamp: '1' },
        { ...booking(), id: '2', stamp: '2' },
    ]));
    const page = rider.openPage();

    await page.send();

    assert.equal(rider.requests.length, 1);
    assert.deepEqual(page.items.map((item) => item.problem), ['no internet', 'no internet']);
});

test('sending twice at the same moment asks the server once', async () => {
    const rider = phone(noInternet, saved);
    const page = rider.openPage();
    await page.add(booking());

    await Promise.all([page.send(), page.send()]);

    assert.equal(rider.requests.length, 2);
    assert.deepEqual(page.items, []);
});

test('sending again while the first item is on its way does not start the next one early', async () => {
    const device = phone(saved);
    const page = device.openPage();
    page.keep(booking({ route_id: 1 }));
    page.keep(booking({ route_id: 2 }));

    const first = page.send();
    const second = page.send();

    assert.deepEqual(device.requests.map((request) => request.route_id), [1]);
    await Promise.all([first, second]);
    assert.deepEqual(device.requests.map((request) => request.route_id), [1, 2]);
});

test('after signing out the rest is not tried, but everything keeps waiting', async () => {
    const device = phone(signedOut);
    const page = device.openPage();
    page.keep(booking({ route_id: 1 }));
    page.keep(booking({ route_id: 2 }));

    await page.send();

    assert.equal(device.requests.length, 1);
    assert.deepEqual(page.items.map((item) => item.problem), ['signed out', 'signed out']);
});

test('something still on its first try is not sent a second time', async () => {
    const rider = phone(saved);
    const page = rider.openPage();

    await Promise.all([page.add(booking()), page.send()]);

    assert.equal(rider.requests.length, 1);
});

test('a newer choice with the same id replaces the one that was waiting', async () => {
    const rider = phone(noInternet, noInternet, saved);
    const page = rider.openPage();
    await page.add({ id: 'status', label: 'status', url: '/status', body: { status: 'off_route' } });
    await page.add({ id: 'status', label: 'status', url: '/status', body: { status: 'on_route' } });

    await page.send();

    assert.equal(rider.requests.length, 3);
    assert.equal(rider.requests[2].status, 'on_route');
});

test('a newer choice made while the older one is on its way is not lost', async () => {
    const answers = [];
    const page = new Outbox(phone().storage, () => new Promise((resolve) => answers.push(resolve)));
    const older = page.add({ id: 'status', label: 'status', url: '/status', body: { status: 'off_route' } });
    const newer = page.add({ id: 'status', label: 'status', url: '/status', body: { status: 'on_route' } });

    answers[0](saved);
    await older;

    assert.deepEqual(page.items.map((item) => item.body.status), ['on_route']);

    answers[1](saved);
    await newer;

    assert.deepEqual(page.items, []);
});

test('something added in another tab is not overwritten', async () => {
    const rider = phone(noInternet);
    const [first, second] = [rider.openPage(), rider.openPage()];

    await first.add(booking({ route_id: 1 }));
    await second.add(booking({ route_id: 2 }));

    assert.deepEqual(rider.openPage().items.map((item) => item.body.route_id), [1, 2]);
});

test('pages hear what was sent in the background', async () => {
    const page = phone(noInternet, saved).openPage();
    const heard = [];
    page.addEventListener('sent', (event) => heard.push(event.detail.item.label));
    await page.add(booking());

    await page.send();

    assert.deepEqual(heard, ['booking']);
});

test('when the phone blocks its storage, things wait as long as the page is open', async () => {
    const blocked = () => {
        throw new Error('blocked');
    };
    const answers = [noInternet, saved];
    const page = new Outbox({ getItem: blocked, setItem: blocked }, async () => answers.shift());
    await page.add(booking());

    assert.equal(page.items.length, 1);

    await page.send();

    assert.deepEqual(page.items, []);
});

const question = { ok: false, status: 409, isRefused: true, problem: '2 riders are booked. Go on?', data: { needs_confirmation: true } };
const dayOff = { id: 'weekly_schedule', label: 'plan', url: '/api/driver/schedules', body: { schedules: [] } };

test('a change the server asks about is sent again with the yes of the person', async () => {
    const { openPage, requests } = phone(question, saved);
    const page = openPage();
    const asked = [];

    const answer = await page.addOrAsk(dayOff, (text) => asked.push(text));

    assert.equal(answer.ok, true);
    assert.deepEqual(asked, ['2 riders are booked. Go on?']);
    assert.deepEqual(requests.map((request) => request.confirmed), [undefined, true]);
    assert.equal(page.items.length, 0);
});

test('nothing is sent again and nothing waits when the person says no', async () => {
    const { openPage, requests } = phone(question);
    const page = openPage();

    const answer = await page.addOrAsk(dayOff, () => false);

    assert.equal(answer.isDeclined, true);
    assert.equal(requests.length, 1);
    assert.equal(page.items.length, 0);
});

test('a refusal without a question is not asked about', async () => {
    const page = phone(full).openPage();

    const answer = await page.addOrAsk(dayOff, () => assert.fail('asked'));

    assert.equal(answer.isRefused, true);
});

test('something refused can be sent again, and is saved only once', async () => {
    const { openPage, requests, storage } = phone(noInternet, full, saved);
    const page = openPage();
    await page.add(dayOff);
    await page.send();
    const [refused] = page.items;

    await page.sendAgain(refused.id);

    assert.equal(refused.isRefused, true);
    assert.equal(requests.length, 3);
    assert.equal(new Set(requests.map((request) => request.client_mutation_id)).size, 1);
    assert.equal(new Outbox(storage).items.length, 0);
});

test('something refused twice stays on the phone with the reason', async () => {
    const page = phone(noInternet, full).openPage();
    await page.add(dayOff);
    await page.send();

    await page.sendAgain(page.items[0].id);

    assert.equal(page.items.length, 1);
    assert.equal(page.items[0].isRefused, true);
    assert.equal(page.items[0].problem, 'full');
});
