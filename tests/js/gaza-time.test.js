import assert from 'node:assert/strict';
import { test } from 'node:test';
import { dayText, daysFrom, gazaClock, gazaDay, timeChoices } from '../../resources/js/gaza-time.js';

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

test('names a day in words, with the digits 1 2 3', () => {
    const now = Date.parse('2027-01-02T09:00:00Z');

    assert.equal(dayText('2027-01-02', now), 'اليوم');
    assert.equal(dayText('2027-01-03', now), 'غداً');
    assert.equal(dayText('2027-01-04', now), 'بعد غد');
    assert.equal(dayText('2027-01-05', now), 'الثلاثاء، 5 يناير');
    assert.equal(dayText('2026-12-31', now), 'الخميس، 31 ديسمبر');
    assert.equal(dayText('', now), '');
});

test('lists the days people can choose', () => {
    const days = daysFrom('2027-01-30', 3);

    assert.deepEqual(days, ['2027-01-30', '2027-01-31', '2027-02-01', '2027-02-02']);
});

test('lists times from early morning on, and keeps one that was saved before', () => {
    assert.deepEqual(timeChoices(30).slice(0, 3), ['04:00', '04:30', '05:00']);
    assert.equal(timeChoices(30).length, 48);
    assert.equal(timeChoices(30).at(-1), '03:30');
    assert.ok(timeChoices(30, '06:10').includes('06:10'));
    assert.equal(timeChoices(30, '06:30').length, 48);
});
