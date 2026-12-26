import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { gazaDay } from '../../resources/js/gaza-time.js';
import { Outbox } from '../../resources/js/outbox.js';
import { streetPassengers } from '../../resources/js/street-passengers.js';

const TODAY = gazaDay();
const URL = '/api/driver/street-passengers';
const noInternet = { ok: false, status: 0, isRefused: false, problem: 'no internet', data: null };
const refused = { ok: false, status: 422, isRefused: true, problem: 'too many seats', data: {} };
const stops = [{ name: 'أ', fare_from_start: 0 }, { name: 'ب', fare_from_start: 3 }, { name: 'ج', fare_from_start: 8 }];

let answerWith;
let requests;
let list;

/** The driver home with its card. The server saves what it gets, unless a test gives another answer. */
async function openCard({ isTripActive = true, storage = new Map(), today = TODAY } = {}) {
    globalThis.window = new EventTarget();
    window.outbox = new Outbox(
        { getItem: (key) => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) },
        async (url, body) => {
            requests.push(structuredClone(body));

            return answerWith(body);
        },
    );
    window.server = { get: async () => list };
    window.repeatEvery = () => {};
    globalThis.confirm = () => true;

    const card = Object.assign(streetPassengers({ url: URL, today, stops, seatCount: 7 }), { isTripActive });
    await card.init();

    return card;
}

const save = (body) => {
    const { client_mutation_id: stamp, day, is_removed: isRemoved, ...entry } = body;

    return { ok: true, status: 200, isRefused: false, problem: null, data: { passenger: isRemoved ? null : { got_off: 0, seats: 1, ...entry }, free_seats: 4, warning: null } };
};
const listOf = (...passengers) => ({
    ok: true,
    problem: null,
    data: { day: TODAY, passengers, rides: [], free_seats: 5, app: { passengers: 2, ils: 24, without_amount: 1 }, private: { trips: 1, ils: 40 } },
});
const rows = (card) => card.entries.map(({ seats, got_off: gotOff, paid_ils: paid = null }) => [seats, gotOff, paid]);

beforeEach(() => {
    answerWith = save;
    requests = [];
    list = listOf();
});

test('one tap adds a passenger with nothing else to fill in', async () => {
    const card = await openCard();

    await card.add();

    assert.deepEqual(rows(card), [[1, 0, null]]);
    assert.deepEqual([requests[0].seats, requests[0].revision, requests[0].day], [1, 1, TODAY]);
    assert.equal('name' in requests[0], false);
    assert.equal(card.freeSeats, 4);
});

test('several people get on together, and the next tap adds one again', async () => {
    const card = await openCard();
    card.count = 3;

    await card.add();
    await card.add();

    assert.deepEqual(rows(card), [[3, 0, null], [1, 0, null]]);
    assert.notEqual(requests[0].key, requests[1].key);
});

test('passenger added without internet is on the list, waits, and is sent once with everything added since', async () => {
    const storage = new Map();
    const card = await openCard({ storage });
    answerWith = () => noInternet;
    await card.add();
    await card.change(card.entries[0], { paid_ils: 8 });
    await card.change(card.entries[0], { got_off: 1 });
    const waiting = rows(card);
    const later = await openCard({ storage });
    const afterReload = rows(later);
    requests = [];
    answerWith = save;

    await window.outbox.send();

    assert.deepEqual(waiting, [[1, 1, 8]]);
    assert.deepEqual(afterReload, waiting);
    assert.equal(requests.length, 1);
    assert.deepEqual([requests[0].seats, requests[0].paid_ils, requests[0].got_off, requests[0].revision], [1, 8, 1, 3]);
    assert.deepEqual(rows(later), waiting);
});

test('answer to an older message does not undo a newer change', async () => {
    const card = await openCard();
    const answers = [];
    answerWith = (body) => new Promise((resolve) => answers.push(() => resolve(save(body))));

    const first = card.add();
    const second = card.change(card.entries[0], { paid_ils: 8 });
    answers[1]();
    await second;
    answers[0]();
    await first;

    assert.deepEqual(rows(card), [[1, 0, 8]]);
    assert.equal(window.outbox.items.length, 0);
});

test('list that was on its way while the driver tapped does not hide the new passenger', async () => {
    const card = await openCard();
    const old = listOf();
    let answer;
    let timesAsked = 0;
    window.server.get = () => {
        timesAsked += 1;

        return timesAsked === 1 ? new Promise((resolve) => { answer = resolve; }) : Promise.resolve(list);
    };

    const loading = card.load();
    await card.add();
    list = listOf({ key: requests[0].key, revision: 1, seats: 1, got_off: 0 });
    answer(old);
    await loading;

    assert.equal(timesAsked, 2);
    assert.deepEqual(rows(card), [[1, 0, null]]);
});

test('day comes from the server, so a wrong date on the phone puts nobody on another day', async () => {
    list = { ...listOf(), data: { ...listOf().data, day: '2027-05-06' } };
    const card = await openCard({ today: '2027-05-06' });

    await card.add();

    assert.equal(requests[0].day, '2027-05-06');
    assert.equal(rows(card).length, 1);
});

test('passenger added after midnight belongs to the new day', async (t) => {
    t.mock.timers.enable({ apis: ['Date'], now: Date.parse('2027-01-02T21:50:00Z') });
    list = { ...listOf({ key: 'a', revision: 1, seats: 1, got_off: 0 }), data: { ...listOf({ key: 'a', revision: 1, seats: 1, got_off: 0 }).data, day: '2027-01-02' } };
    const card = await openCard({ today: '2027-01-02' });
    window.server.get = async () => ({ ok: false, problem: 'no internet', data: null });
    t.mock.timers.setTime(Date.parse('2027-01-02T22:10:00Z'));

    await card.add();

    assert.equal(requests[0].day, '2027-01-03');
    assert.equal(rows(card).length, 1);
});

test('people are counted in words that fit the number', async () => {
    const card = await openCard();

    assert.deepEqual([1, 2, 3, 10, 11].map((number) => card.peopleText(number)), ['راكب', 'راكبان', '3 ركاب', '10 ركاب', '11 راكباً']);
});

test('only what changed is sent for an entry the server knows', async () => {
    list = listOf({ key: 'k', revision: 4, seats: 3, got_off: 1, name: 'سامي' });
    const card = await openCard();

    await card.change(card.entries[0], { got_off: 2 });

    const { client_mutation_id: stamp, ...body } = requests[0];
    assert.deepEqual(body, { key: 'k', day: TODAY, got_off: 2, revision: 5 });
});

test('refused passenger leaves the list and the driver reads why', async () => {
    const card = await openCard();
    answerWith = () => refused;

    await card.add();

    assert.deepEqual(rows(card), []);
    assert.equal(card.notice, 'too many seats');
    assert.equal(card.isProblem, true);
});

test('warning about reserved seats is shown while the passenger stays', async () => {
    const card = await openCard();
    answerWith = (body) => {
        const answer = save(body);

        return { ...answer, data: { ...answer.data, warning: 'full' } };
    };

    await card.add();

    assert.equal(card.notice, 'full');
    assert.equal(rows(card).length, 1);
});

test('people on board are apart from those who got off, and nobody is on board without a trip', async () => {
    list = listOf({ key: 'a', revision: 1, seats: 3, got_off: 1 }, { key: 'b', revision: 1, seats: 1, got_off: 1 });
    const card = await openCard();

    const during = [card.onBoard().map(({ key }) => key), card.gotOff().map(({ key }) => key)];
    card.isTripActive = false;
    const after = [card.onBoard().length, card.gotOff().length];

    assert.deepEqual(during, [['a'], ['b']]);
    assert.deepEqual(after, [0, 2]);
});

test('passenger still waiting when the trip ends is sent as someone who got off', async () => {
    const card = await openCard();
    answerWith = () => noInternet;
    card.count = 2;
    await card.add();
    card.isTripActive = false;

    card.tripEnded();

    assert.equal(window.outbox.items.length, 1);
    assert.deepEqual([window.outbox.items[0].body.seats, window.outbox.items[0].body.got_off, window.outbox.items[0].body.revision], [2, 2, 2]);
});

test('next trip starts empty, also when the end of the last one never reached the server', async () => {
    list = listOf({ key: 'a', revision: 3, seats: 2, got_off: 0 }, { key: 'b', revision: 1, seats: 1, got_off: 1 });
    const card = await openCard();
    answerWith = () => noInternet;
    card.isTripActive = false;
    card.tripEnded();

    card.isTripActive = true;
    card.tripStarted();

    assert.deepEqual(card.onBoard(), []);
    assert.deepEqual(window.outbox.items.map(({ body }) => [body.key, body.got_off, body.revision]), [['a', 2, 4]]);
});

test('day adds up the three kinds and counts the entries without an amount', async () => {
    list = listOf(
        { key: 'a', revision: 1, seats: 3, got_off: 3, paid_ils: 10.1 },
        { key: 'b', revision: 1, seats: 1, got_off: 0 },
        { key: 'c', revision: 1, seats: 1, got_off: 0, paid_ils: 0 },
    );
    const card = await openCard();

    assert.deepEqual(card.day(), { street: { passengers: 5, ils: 10.1 }, total: 74.1, withoutAmount: 2 });
});

test('day has no total before its app passengers are known', async () => {
    list = { ok: false, problem: 'no internet', data: null };
    const card = await openCard();

    assert.equal(card.day().total, null);
    assert.equal(card.loadProblem, 'no internet');
});

test('fare of the route is only a suggestion, for all seats of the entry', async () => {
    const card = await openCard();
    card.count = 2;
    await card.add();

    card.open(card.entries[0]);
    const suggested = card.suggestion();
    card.form.from = 'ب';
    const shorter = card.suggestion();
    await card.saveDetails();

    assert.deepEqual([suggested, shorter], [16, 10]);
    assert.equal(rows(card)[0][2], null);
    assert.equal(requests.length, 1);
});

test('no suggestion when nobody knows the fare', async () => {
    const card = await openCard();
    await card.add();
    card.open(card.entries[0]);

    card.form.to = card.form.from;

    assert.equal(card.suggestion(), 0);
});

test('details keep an empty amount empty, read Arabic digits and send only what changed', async () => {
    list = listOf({ key: 'k', revision: 1, seats: 1, got_off: 0, paid_ils: 5, name: 'سامي' });
    const card = await openCard();
    card.open(card.entries[0]);
    Object.assign(card.form, { paid: '١٢٫٥', phone: '٠٥٩٩١٢٣٤٥٦', paid_by: 'bank' });
    await card.saveDetails();
    card.open(card.entries[0]);
    card.form.paid = '';

    await card.saveDetails();

    assert.deepEqual([requests[0].paid_ils, requests[0].phone, requests[0].paid_by, 'name' in requests[0]], [12.5, '0599123456', 'bank', false]);
    assert.equal(requests[1].paid_ils, null);
    assert.equal(card.openKey, null);
});

test('amount that can not be read is not saved', async () => {
    const card = await openCard();
    await card.add();
    card.open(card.entries[0]);
    card.form.paid = 'عشرة';

    await card.saveDetails();

    assert.equal(requests.length, 1);
    assert.equal(card.openKey, card.entries[0].key);
});

test('removed mistake is gone from the list, also without internet', async () => {
    const card = await openCard();
    await card.add();
    answerWith = () => noInternet;

    await card.remove(card.entries[0]);

    assert.deepEqual(rows(card), []);
    assert.equal(requests.at(-1).is_removed, true);
});

test('name and number are not written where the waiting list shows them', async () => {
    const card = await openCard();
    await card.add();
    answerWith = () => noInternet;

    await card.change(card.entries[0], { name: 'سامي', phone: '0599123456', paid_ils: 8 });

    const [{ label, details }] = window.outbox.items;
    assert.equal(/سامي|0599/.test(label + details), false);
});

test('road of today says who gets on and off at each stop, and leaves out who rode the other way', async () => {
    list = listOf();
    list.data.rides = [
        { from: 'أ', to: 'ج', seats: 2, status: 'completed' },
        { from: 'ج', to: 'أ', seats: 1, status: 'confirmed' },
    ];
    const card = Object.assign(await openCard(), { isTwoWay: true, activeDirection: 'return', lastLandmark: 'ب' });

    const way = card.way();

    assert.deepEqual(way.map(({ name, people }) => [name, people]), [
        ['ج', ['يصعد راكب']],
        ['ب', []],
        ['أ', ['ينزل راكب']],
    ]);
    assert.deepEqual(way.map(({ isPassed, isHere }) => [isPassed, isHere]), [[true, false], [false, true], [false, false]]);
});

test('before the trip starts, no stop is shown as passed', async () => {
    const card = Object.assign(await openCard({ isTripActive: false }), { isTwoWay: false, lastLandmark: 'ج' });

    const way = card.way();

    assert.equal(way.some(({ isPassed, isHere }) => isPassed || isHere), false);
});
