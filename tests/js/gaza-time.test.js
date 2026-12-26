import assert from 'node:assert/strict';
import { test } from 'node:test';
import { gazaClock, gazaDay } from '../../resources/js/gaza-time.js';

const at = (time) => Date.parse(time);

test('the day in Gaza starts two hours before the one in UTC, and three in summer', () => {
    assert.equal(gazaDay(0, at('2027-01-02T21:59:00Z')), '2027-01-02');
    assert.equal(gazaDay(0, at('2027-01-02T22:00:00Z')), '2027-01-03');
    assert.equal(gazaDay(0, at('2027-07-01T21:00:00Z')), '2027-07-02');
});

test('days ahead are counted from the day in Gaza, also over the end of a month and a clock change', () => {
    assert.equal(gazaDay(1, at('2027-01-31T23:00:00Z')), '2027-02-02');
    assert.equal(gazaDay(14, at('2027-03-20T10:00:00Z')), '2027-04-03');
});

test('a moment shows the clock and the day in Gaza, whatever the clock of the phone says', () => {
    assert.equal(gazaClock('2027-01-02T20:25:00.000000Z'), '22:25');
    assert.equal(gazaClock(at('2027-07-01T21:05:00Z')), '00:05');
    assert.equal(gazaDay(0, '2027-01-02T23:30:00.000000Z'), '2027-01-03');
});

test('nothing is shown for a moment that is missing', () => {
    assert.equal(gazaClock(null), '');
    assert.equal(gazaDay(0, null), '');
});
