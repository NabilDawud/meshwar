import assert from 'node:assert/strict';
import { test } from 'node:test';
import { dangerOnTheWay, peopleAtStops, routeLine } from '../../resources/js/route-line.js';

const NOW = Date.parse('2027-01-02T09:00:00Z');
const stops = ['أ', 'ب', 'ج', 'د', 'هـ'].map((name) => ({ name, status: name === 'د' ? 'warning' : 'open' }));
const vehicle = (more = {}) => ({
    stops,
    is_trip_active: true,
    is_two_way: true,
    active_direction: 'outbound',
    last_landmark: 'ب',
    last_position_at: '2027-01-02T08:56:00Z',
    ...more,
});
const names = (line) => line.stops.map((stop) => stop.name).join(' ');

test('shows the whole route and where the vehicle was last seen', () => {
    const line = routeLine(vehicle(), {}, NOW);

    assert.equal(names(line), 'أ ب ج د هـ');
    assert.deepEqual([line.ride.start, line.ride.end], [0, 100]);
    assert.deepEqual([line.car.name, line.car.at, line.car.isOld], ['ب', 25, false]);
});

test('runs the other way while the vehicle goes back', () => {
    const line = routeLine(vehicle({ active_direction: 'return' }), {}, NOW);

    assert.equal(names(line), 'هـ د ج ب أ');
    assert.equal(line.car.at, 75);
});

test('marks only the part between the two stops a rider chose', () => {
    const line = routeLine(vehicle(), { from: 'ب', to: 'د' }, NOW);

    assert.deepEqual([line.ride.start, line.ride.end], [25, 75]);
    assert.deepEqual(line.stops.map((stop) => stop.isInRide), [false, true, true, true, false]);
    assert.deepEqual([line.from, line.to], ['ب', 'د']);
});

test('always runs from where the rider gets on to where they get off', () => {
    const line = routeLine(vehicle(), { from: 'د', to: 'ب' }, NOW);

    assert.equal(names(line), 'هـ د ج ب أ');
    assert.deepEqual([line.ride.start, line.ride.end], [25, 75]);
    assert.equal(line.car.at, 75);
});

test('takes the way back for a rider who gets on at the last stop or off at the first', () => {
    const fromTheEnd = routeLine(vehicle({ is_trip_active: false }), { from: 'هـ' }, NOW);
    const toTheStart = routeLine(vehicle({ is_trip_active: false }), { to: 'أ' }, NOW);

    assert.deepEqual([fromTheEnd.from, fromTheEnd.to], ['هـ', 'أ']);
    assert.deepEqual([toTheStart.from, toTheStart.to], ['هـ', 'أ']);
});

test('ignores a chosen stop that this route does not have', () => {
    const line = routeLine(vehicle(), { from: 'مكان آخر', to: 'د' }, NOW);

    assert.deepEqual([line.from, line.to], ['أ', 'د']);
});

test('shows no vehicle before the trip, on another day, or at an unknown stop', () => {
    assert.equal(routeLine(vehicle({ is_trip_active: false }), {}, NOW).car, null);
    assert.equal(routeLine(vehicle({ is_future_date: true }), {}, NOW).car, null);
    assert.equal(routeLine(vehicle({ last_landmark: null }), {}, NOW).car, null);
});

test('calls a position old after fifteen minutes', () => {
    const at = (time) => routeLine(vehicle({ last_position_at: time }), {}, NOW).car.isOld;

    assert.equal(at('2027-01-02T08:45:01Z'), false);
    assert.equal(at('2027-01-02T08:45:00Z'), true);
});

test('names the stops near a danger area on the part the rider takes', () => {
    assert.deepEqual(routeLine(vehicle(), {}, NOW).nearDanger, ['د']);
    assert.deepEqual(routeLine(vehicle(), { from: 'أ', to: 'ج' }, NOW).nearDanger, []);
});

test('counts who gets on and off at each stop in the direction of the trip', () => {
    const rides = [
        { from: 'أ', to: 'ج', seats: 2, status: 'boarded' },
        { from: 'ب', to: 'ج', seats: 1, status: 'confirmed' },
        { from: 'د', to: 'أ', seats: 3, status: 'confirmed' },
        { from: 'أ', to: 'ب', seats: 1, status: 'completed' },
    ];

    const people = peopleAtStops(['أ', 'ب', 'ج', 'د'], rides);

    assert.deepEqual(people, [
        { name: 'أ', willGetOn: 0, gotOn: 3, willGetOff: 0, gotOff: 0 },
        { name: 'ب', willGetOn: 1, gotOn: 0, willGetOff: 0, gotOff: 1 },
        { name: 'ج', willGetOn: 0, gotOn: 0, willGetOff: 3, gotOff: 0 },
        { name: 'د', willGetOn: 0, gotOn: 0, willGetOff: 0, gotOff: 0 },
    ]);
});

test('trip past closed stops names each of them once, on both vehicles', () => {
    const past = (...names) => [{ name: 'أ' }, { name: 'ب', closed_on_the_way: names }];

    const direct = dangerOnTheWay({ stops: past('نتساريم') });
    const change = dangerOnTheWay({ leg_1: { stops: past('نتساريم') }, leg_2: { stops: past('نتساريم', 'دوار الكويت') } });

    assert.equal(direct, 'قد تمر هذه الرحلة قرب منطقة عسكرية خطرة، عند: نتساريم. غالباً يسلك السائق طريقاً فرعياً، فاسأله عن الطريق قبل أن تتحرك.');
    assert.match(change, /عند: نتساريم، دوار الكويت\. /);
});

test('trip past no closed stop has no warning', () => {
    assert.equal(dangerOnTheWay({ stops }), '');
});
