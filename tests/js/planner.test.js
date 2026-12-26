import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { gazaClock, gazaDay } from '../../resources/js/gaza-time.js';

const SATURDAY = '2027-01-02';
const SUNDAY = '2027-01-03';
const allDay = ['07:00', null];

const route = (id, names, more = {}) => ({
    id,
    name: `خط ${id}`,
    is_two_way: true,
    stops: names.map((name, index) => ({ name, fare_from_start: index * 5 })),
    vehicle: {},
    today: allDay,
    week: Array(7).fill(allDay),
    ...more,
});

const graphOf = (...routes) => ({ ok: true, day: SATURDAY, routes, demo_routes: [] });

/**
 * A phone in Gaza at 11:00 on Saturday, unless the test says otherwise.
 */
async function phone({ graph = null, saved = new Map(), now = '2027-01-02T09:00:00Z' } = {}) {
    const moment = Date.parse(now);
    const window = { gazaDay: (days = 0) => gazaDay(days, moment), gazaClock: () => gazaClock(moment) };

    vm.runInNewContext(readFileSync('public/js/offline-planner.js', 'utf8'), {
        window,
        fetch: async () => {
            if (!graph) throw new TypeError('no internet');
            return { ok: true, json: async () => structuredClone(graph) };
        },
        localStorage: { getItem: (key) => saved.get(key) ?? null, setItem: (key, value) => saved.set(key, value) },
    });
    await new Promise((done) => setTimeout(done));

    return window.offlinePlanner;
}

const names = (trip) => Array.from(trip.stops, (stop) => stop.name);

test('two-way route is found in both directions, a one-way route only in one', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب', 'ج']), route(2, ['د', 'هـ'], { is_two_way: false })) });

    const back = planner.plan('ج', 'أ', SATURDAY).itineraries[0];

    assert.deepEqual(names(back), ['ج', 'ب', 'أ']);
    assert.equal(back.total_fare_ils, 10);
    assert.equal(planner.plan('د', 'هـ', SATURDAY).found, true);
    assert.equal(planner.plan('هـ', 'د', SATURDAY).found, false);
});

test('change of vehicle works on the way back too, and its wait is not guessed', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب', 'ج']), route(2, ['ج', 'د'])) });

    const { itineraries, ai_advice: advice } = planner.plan('د', 'أ', SATURDAY);

    assert.equal(itineraries.length, 1);
    assert.equal(itineraries[0].transfer_junction, 'ج');
    assert.deepEqual(names(itineraries[0].leg_2), ['ج', 'ب', 'أ']);
    assert.equal(itineraries[0].transfer_wait_arabic, 'مدة الانتظار غير معروفة');
    assert.doesNotMatch(JSON.stringify([itineraries, advice]), /دقيقة|دقائق/);
});

test('nobody is told to change when one vehicle goes all the way', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب', 'ج']), route(2, ['أ', 'ب', 'ج'])) });

    assert.deepEqual(Array.from(planner.plan('أ', 'ج', SATURDAY).itineraries, (trip) => trip.transfers), [0, 0]);
});

test('only vehicles that run on the chosen day and time are offered', async () => {
    const week = Array(7).fill(null);
    week[0] = ['09:00', '15:00'];
    week[1] = ['20:00', '04:00'];
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب'], { today: null, week })) });
    const isFound = (day, time) => planner.plan('أ', 'ب', day, time).found;

    assert.equal(isFound(SATURDAY), false);
    assert.equal(isFound(SUNDAY), true);
    assert.equal(isFound(SUNDAY, '08:59'), false);
    assert.equal(isFound(SUNDAY, '15:00'), true);
    assert.equal(isFound(SUNDAY, '15:01'), false);
    assert.equal(isFound('2027-01-04', '22:30'), true);
    assert.equal(isFound('2027-01-04', '12:00'), false);
    assert.equal(isFound('2027-01-05'), false);
});

test('hours come with the answer, and an unknown last trip stays unknown', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب'], { today: ['08:00', '15:00'] })) });

    const today = planner.plan('أ', 'ب', SATURDAY).itineraries[0];
    const tomorrow = planner.plan('أ', 'ب', SUNDAY).itineraries[0];

    assert.deepEqual([today.departure_time, today.last_trip_time], ['08:00', '15:00']);
    assert.deepEqual([tomorrow.departure_time, tomorrow.last_trip_time], ['07:00', null]);
});

test('change needs two vehicles that run at the same time', async () => {
    const isFound = async (first, second) => (await phone({
        graph: graphOf(route(1, ['أ', 'ب'], { today: first }), route(2, ['ب', 'ج'], { today: second })),
    })).plan('أ', 'ج', SATURDAY).found;

    assert.equal(await isFound(['07:00', '12:00'], ['12:00', '20:00']), true);
    assert.equal(await isFound(['07:00', '12:00'], ['12:01', '20:00']), false);
    assert.equal(await isFound(['07:00', '12:00'], ['15:00', null]), false);
});

test('vehicle whose last trip of today has left is not offered for today', async () => {
    const saved = new Map();
    const graph = graphOf(route(1, ['أ', 'ب'], { today: ['07:00', '15:00'], week: Array(7).fill(['07:00', '15:00']) }));
    await phone({ graph, saved });

    const atThree = await phone({ saved, now: '2027-01-02T13:00:00Z' });
    const afterThree = await phone({ saved, now: '2027-01-02T13:01:00Z' });

    assert.equal(atThree.plan('أ', 'ب', SATURDAY).found, true);
    assert.equal(afterThree.plan('أ', 'ب', SATURDAY).found, false);
    assert.equal(afterThree.plan('أ', 'ب', SUNDAY).found, true);
});

test('vehicle that drives through the night has not left in the morning', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['أ', 'ب'], { today: ['20:00', '04:00'] })) });

    assert.equal(planner.plan('أ', 'ب', SATURDAY, '22:00').found, true);
});

test('driver who was off on the day it was saved is back a week later', async () => {
    const saved = new Map();
    await phone({ graph: graphOf(route(1, ['أ', 'ب'], { today: null })), saved });

    const planner = await phone({ saved, now: '2027-01-09T09:00:00Z' });
    const answer = planner.plan('أ', 'ب', '2027-01-09');

    assert.equal(answer.found, true);
    assert.equal(answer.saved_on, SATURDAY);
});

test('phone with nothing saved, or with routes from before they had hours, says nothing at all', async () => {
    const old = new Map([['mishwar_route_graph', JSON.stringify([{ id: 1, stops: [{ name: 'أ' }, { name: 'ب' }] }])]]);

    assert.equal((await phone()).plan('أ', 'ب', SATURDAY), null);
    assert.equal((await phone({ saved: old })).plan('أ', 'ب', SATURDAY), null);
});

test('routes that are gone from the server do not come back from the phone', async () => {
    const saved = new Map();
    await phone({ graph: graphOf(route(1, ['أ', 'ب'])), saved });

    const planner = await phone({ graph: graphOf(), saved });

    assert.equal(planner.plan('أ', 'ب', SATURDAY).found, false);
});

test('stop with exactly the chosen name wins over one that only looks like it', async () => {
    const planner = await phone({ graph: graphOf(route(1, ['ميناء غزة القديم', 'ميناء غزة', 'السرايا'])) });

    assert.deepEqual(names(planner.plan('ميناء غزة', 'السرايا', SATURDAY).itineraries[0]), ['ميناء غزة', 'السرايا']);
});

test('unknown fare does not count as the cheapest', async () => {
    const free = route(1, ['أ', 'ب']);
    free.stops[1].fare_from_start = 0;
    const planner = await phone({ graph: graphOf(free, route(2, ['أ', 'ب'])) });

    assert.deepEqual(Array.from(planner.plan('أ', 'ب', SATURDAY).itineraries, (trip) => trip.route_name), ['خط 2', 'خط 1']);
});

test('closed stops on the way come with the trip, but not those before its first stop', async () => {
    const road = route(1, ['أ', 'ب', 'ج']);
    road.stops[1].closed_on_the_way = ['قبل ب'];
    road.stops[2].closed_on_the_way = ['قبل ج'];
    const planner = await phone({ graph: graphOf(road) });
    const closed = (from, to) => Array.from(planner.plan(from, to, SATURDAY).itineraries[0].stops).flatMap((stop) => Array.from(stop.closed_on_the_way ?? []));

    assert.deepEqual(closed('أ', 'ج'), ['قبل ب', 'قبل ج']);
    assert.deepEqual(closed('ج', 'أ'), ['قبل ج', 'قبل ب']);
    assert.deepEqual(closed('ب', 'ج'), ['قبل ج']);
    assert.deepEqual(closed('ب', 'أ'), ['قبل ب']);
    assert.deepEqual(closed('أ', 'ج'), ['قبل ب', 'قبل ج'], 'the saved route itself stays as it was');
});
