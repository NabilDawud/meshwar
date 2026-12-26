import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { addAmounts, fareBetween, fareText, latinDigits, readAmount } from '../../resources/js/numbers.js';

test('Arabic and Persian digits become the digits a computer reads, and other text stays', () => {
    assert.equal(latinDigits('٠١٢٣٤٥٦٧٨٩'), '0123456789');
    assert.equal(latinDigits('۰۱۲۳۴۵۶۷۸۹'), '0123456789');
    assert.equal(latinDigits('١٢٫٥'), '12.5');
    assert.equal(latinDigits('خط 5'), 'خط 5');
});

for (const [typed, amount] of [['١٥', 15], ['15', 15], [' ١٢٫٥ ', 12.5], ['12.50', 12.5], ['0', 0], ['٠', 0], [7, 7]]) {
    test(`amount "${typed}" is read as ${amount}`, () => {
        assert.equal(readAmount(typed), amount);
    });
}

for (const typed of ['', '  ', 'عشرة', '12 شيكل', '-3', '1,500', '12.', '1.234', '1e3', null, undefined]) {
    test(`amount "${typed}" is not guessed`, () => {
        assert.equal(readAmount(typed), null);
    });
}

const stops = [
    { name: 'أ', fare_from_start: 0 },
    { name: 'ب', fare_from_start: 3 },
    { name: 'ج', fare_from_start: 7 },
    { name: 'د', fare_from_start: 12.1 },
];

test('fare is the way between two stops, the same in both directions', () => {
    assert.equal(fareBetween(stops, 'أ', 'د'), 12.1);
    assert.equal(fareBetween(stops, 'ب', 'ج'), 4);
    assert.equal(fareBetween(stops, 'ج', 'ب'), 4);
    assert.equal(fareBetween(stops, 'ج', 'د'), 5.1);
});

test('fare is unknown for a stop that is not there and in a list saved before fares were added up', () => {
    assert.equal(fareBetween(stops, 'أ', 'هـ'), 0);
    assert.equal(fareBetween([{ name: 'أ', fare_ils: 0 }, { name: 'ب', fare_ils: 5 }], 'أ', 'ب'), 0);
});

test('unknown fare is never shown as a price', () => {
    assert.equal(fareText(12), '12 ₪');
    assert.equal(fareText('12.50'), '12.5 ₪');
    assert.equal(fareText(0), 'اسأل السائق عن الأجرة');
    assert.equal(fareText(null), 'اسأل السائق عن الأجرة');
    assert.equal(fareText('0.00'), 'اسأل السائق عن الأجرة');
});

test('planner without internet gives the same fares as the server', async () => {
    const route = (id, stops) => ({ id, name: `خط ${id}`, today: ['07:00', null], stops: Object.entries(stops).map(([name, fare]) => ({ name, fare_ils: 99, fare_from_start: fare })) });
    const graph = {
        ok: true,
        day: '2027-01-02',
        routes: [route(1, { 'محطة أولى': 0, 'محطة ثانية': 3, 'محطة ثالثة': 7 }), route(2, { 'محطة ثالثة': 0, 'محطة رابعة': 6 }), route(3, { 'محطة ثالثة': 0, 'محطة خامسة': 0 })],
        demo_routes: [{ id: 1, stops: [{ name: 'تجربة أولى', fare_from_start: 4 }, { name: 'تجربة ثانية', fare_from_start: 9 }] }],
    };
    const window = { gazaDay: () => '2027-01-02', gazaClock: () => '11:00' };
    vm.runInNewContext(readFileSync('public/js/offline-planner.js', 'utf8'), {
        window,
        fetch: async () => ({ json: async () => graph }),
        localStorage: { getItem: () => null, setItem: () => {} },
    });
    await new Promise((done) => setTimeout(done));
    const { offlinePlanner: planner } = window;

    assert.equal(planner.plan('محطة ثانية', 'محطة ثالثة', '2027-01-02').itineraries[0].total_fare_ils, 4);
    assert.equal(planner.plan('محطة أولى', 'محطة رابعة', '2027-01-02').itineraries[0].total_fare_ils, 13);
    assert.equal(planner.plan('محطة أولى', 'محطة خامسة', '2027-01-02').itineraries[0].total_fare_ils, 0);
    assert.equal(planner.plan('تجربة أولى', 'تجربة ثانية', '2027-01-02').demo_trips[0].fare_ils, 5);
});

test('typed fares add up to an amount that can be read again', () => {
    assert.equal(addAmounts(['1.1', '٢٫٢']), 3.3);
    assert.equal(addAmounts(['', 5, null]), 5);
});

test('fares have no sum when one of them cannot be read', () => {
    assert.equal(addAmounts(['خمسة', '5']), null);
});
