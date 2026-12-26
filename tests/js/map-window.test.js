import assert from 'node:assert/strict';
import { test } from 'node:test';
import { wayIntoView } from '../../resources/js/map-window.js';

const room = { left: 0, top: 0, right: 320, bottom: 280 };
const buttons = { right: 54, bottom: 98 };
const box = (left, top, width = 200, height = 150) => ({ left, top, right: left + width, bottom: top + height });

const cases = [
    ['a window in full view stays where it is', box(80, 110), { x: 0, y: 0 }],
    ['a window behind the credit line moves up', box(80, 180), { x: 0, y: -50 }],
    ['a window above the map moves down', box(80, -20), { x: 0, y: 20 }],
    ['a window past the left edge moves right', box(-30, 110), { x: 30, y: 0 }],
    ['a window past the right edge moves left', box(140, 110), { x: -20, y: 0 }],
    ['a window behind the zoom buttons moves beside them', box(10, 60), { x: 44, y: 0 }],
    ['a window that moves up does not end behind the zoom buttons', box(10, 190), { x: 0, y: -60 }],
    ['a window that moves up among the zoom buttons also moves beside them', box(10, 180, 200, 200), { x: 44, y: -100 }],
];

for (const [name, window, way] of cases) {
    test(name, () => {
        const moved = wayIntoView(window, room, buttons);

        assert.deepEqual(moved, way);
    });
}
