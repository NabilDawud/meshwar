import assert from 'node:assert/strict';
import { test } from 'node:test';
import { passedStopQuestion } from '../../resources/js/passed-stop.js';

const NOW = Date.parse('2027-01-02T09:00:00Z');
const vehicle = (more = {}) => ({
    is_trip_active: true,
    is_two_way: true,
    active_direction: 'outbound',
    last_landmark: 'ج',
    last_position_at: '2027-01-02T08:55:00Z',
    stops: ['أ', 'ب', 'ج', 'د'].map((name) => ({ name })),
    ...more,
});
const asks = (car, pickup, dropoff, day = '2027-01-02') => passedStopQuestion(car, { pickup, dropoff, day }, NOW) !== null;

test('asks before booking from a stop behind the vehicle', () => {
    const question = passedStopQuestion(vehicle(), { pickup: 'أ', dropoff: 'د', day: '2027-01-02' }, NOW);

    assert.match(question, /«ج»/);
    assert.match(question, /«أ»/);
    assert.match(question, /08:55|10:55|قبل 5 دقائق/);
});

test('says nothing at the nearest stop or ahead of the vehicle', () => {
    assert.equal(asks(vehicle(), 'ج', 'د'), false);
    assert.equal(asks(vehicle({ last_landmark: 'أ' }), 'ب', 'د'), false);
});

test('works the other way round on the way back', () => {
    const back = vehicle({ active_direction: 'return', last_landmark: 'ب' });

    assert.equal(asks(back, 'د', 'أ'), true);
    assert.equal(asks(back, 'ب', 'أ'), false);
});

test('vehicle that drives the other way now will still come to the stop', () => {
    assert.equal(asks(vehicle(), 'د', 'أ'), false);
    assert.equal(asks(vehicle(), 'ب', 'أ'), false);
    assert.equal(asks(vehicle({ active_direction: 'return', last_landmark: 'ب' }), 'أ', 'د'), false);
});

test('one-way route always goes forward', () => {
    assert.equal(asks(vehicle({ is_two_way: false, active_direction: 'return' }), 'أ', 'د'), true);
});

test('says nothing for another day, without a trip, with an old position or an unknown place', () => {
    assert.equal(asks(vehicle(), 'أ', 'د', '2027-01-03'), false);
    assert.equal(asks(vehicle({ is_trip_active: false }), 'أ', 'د'), false);
    assert.equal(asks(vehicle({ last_position_at: '2027-01-02T08:44:00Z' }), 'أ', 'د'), false);
    assert.equal(asks(vehicle({ last_position_at: null }), 'أ', 'د'), false);
    assert.equal(asks(vehicle({ last_landmark: 'مكان آخر' }), 'أ', 'د'), false);
});
