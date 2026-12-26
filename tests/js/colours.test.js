import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const css = readFileSync(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
const [light, dark] = [...css.matchAll(/--ground: #[^}]*/g)].map(([block]) => Object.fromEntries([...block.matchAll(/--([\w-]+): (#\w{6});/g)].map(([, name, value]) => [name, value])));

const brightness = (hex) => {
    const [red, green, blue] = [1, 3, 5]
        .map((start) => parseInt(hex.slice(start, start + 2), 16) / 255)
        .map((part) => (part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4));

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
};
const contrast = (one, other) => {
    const [bright, dim] = [brightness(one), brightness(other)].sort((a, b) => b - a);

    return (bright + 0.05) / (dim + 0.05);
};

const READ_TOGETHER = [
    ...['ink', 'soft', 'road', 'warn'].flatMap((text) => [[text, 'ground'], [text, 'sheet']]),
    ['on-road', 'road'],
    ['on-live', 'live'],
    ['ground', 'ink'],
    ['ground', 'soft'],
    ['sheet', 'warn'],
    ['warn', 'warn-ground'],
    ['ink', 'warn-ground'],
];

for (const [mode, colours] of Object.entries({ light, dark })) {
    test(`every text can be read on its background, ${mode}`, () => {
        const tooClose = READ_TOGETHER.filter(([text, ground]) => !(contrast(colours[text], colours[ground]) >= 4.5));

        assert.deepEqual(tooClose, []);
    });
}
