import assert from 'node:assert/strict';
import { test } from 'node:test';
import { counted } from '../../resources/js/counted.js';

const cases = [
    [0, 'seats', '0 مقعد'],
    [1, 'seats', 'مقعد واحد'],
    [2, 'seats', 'مقعدان'],
    [3, 'seats', '3 مقاعد'],
    [10, 'seats', '10 مقاعد'],
    [11, 'seats', '11 مقعداً'],
    [99, 'seats', '99 مقعداً'],
    [100, 'seats', '100 مقعد'],
    [103, 'seats', '103 مقاعد'],
    [1, 'freeSeats', 'مقعد واحد شاغر'],
    [2, 'freeSeats', 'مقعدان شاغران'],
    [7, 'freeSeats', '7 مقاعد شاغرة'],
    [14, 'freeSeats', '14 مقعداً شاغراً'],
    [1, 'riders', 'راكب واحد'],
    [2, 'riders', 'راكبان'],
    [6, 'riders', '6 ركاب'],
    [12, 'riders', '12 راكباً'],
    [1, 'offers', 'عرض واحد'],
    [5, 'offers', '5 عروض'],
    [1, 'vehicles', 'مركبة واحدة'],
    [2, 'stops', 'محطتان'],
    [4, 'ratings', '4 تقييمات'],
];

for (const [number, thing, text] of cases) {
    test(`${number} ${thing} reads as people say it`, () => {
        assert.equal(counted(number, thing), text);
    });
}

test('a number that came as text is counted the same way', () => {
    assert.equal(counted('2', 'seats'), 'مقعدان');
});
