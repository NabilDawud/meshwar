import assert from 'node:assert/strict';
import { test } from 'node:test';
import { dialLink } from '../../resources/js/phone-number.js';

const cases = [
    ['a number of ours dials from a phone with any SIM card', '0599123456', 'tel:+970599123456'],
    ['the other company too', '0569123456', 'tel:+970569123456'],
    ['a number with a country keeps it', '+201001234567', 'tel:+201001234567'],
    ['a number that a driver typed with spaces dials without them', '0599 123 456', 'tel:+970599123456'],
    ['a number that is not a mobile stays as it is', '082861234', 'tel:082861234'],
    ['no number gives no link', null, null],
    ['an empty number gives no link', '', null],
];

for (const [name, phone, link] of cases) {
    test(name, () => {
        const made = dialLink(phone);

        assert.equal(made, link);
    });
}
