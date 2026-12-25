import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ageText, positionAge, SavedCopies } from '../../resources/js/saved-copy.js';

function fakeStorage() {
    const stored = new Map();

    return {
        getItem: (key) => stored.get(key) ?? null,
        setItem: (key, value) => stored.set(key, value),
        removeItem: (key) => stored.delete(key),
    };
}

test('a saved copy comes back with the time it was saved', () => {
    const copies = new SavedCopies(fakeStorage());
    const before = Date.now();

    copies.keep('manifest_today', { manifest: [1, 2] });

    const copy = copies.find('manifest_today');
    assert.deepEqual(copy.value, { manifest: [1, 2] });
    assert.ok(copy.at >= before && copy.at <= Date.now());
});

test('a dropped or unknown copy is not found', () => {
    const copies = new SavedCopies(fakeStorage());
    copies.keep('route_draft', { name: 'A' });

    copies.drop('route_draft');

    assert.equal(copies.find('route_draft'), null);
    assert.equal(copies.find('never saved'), null);
});

test('a phone without room or storage saves nothing and breaks nothing', () => {
    const blocked = () => {
        throw new Error('blocked');
    };
    const copies = new SavedCopies({ getItem: blocked, setItem: blocked, removeItem: blocked });

    copies.keep('manifest_today', {});
    copies.drop('manifest_today');

    assert.equal(copies.find('manifest_today'), null);
});

for (const [minutes, text] of [[0, 'الآن'], [5, 'قبل 5 دقائق'], [59, 'قبل 59 دقيقة'], [119, 'قبل ساعة واحدة'], [60 * 26, 'أمس']]) {
    test(`${minutes} minutes ago reads: ${text}`, () => {
        const now = Date.UTC(2027, 0, 2, 9);

        assert.equal(ageText(now - minutes * 60000, now), text);
    });
}

test('the age of a position comes from the server while the list is new, and from the phone after that', () => {
    const vehicle = { last_position_at: '2027-01-02T09:00:00.000000Z', position_age_arabic: 'منذ 3 دقائق' };

    assert.equal(positionAge(vehicle, null), 'منذ 3 دقائق');
    assert.equal(positionAge(vehicle, Date.UTC(2027, 0, 2, 9, 20)), 'قبل 20 دقيقة');
});
