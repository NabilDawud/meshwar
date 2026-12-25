import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Phone } from './phone.js';

const DAY = 24 * 60 * 60 * 1000;
const TILE = 'https://tile.openstreetmap.org/12/2440/1665.png';
const PHOTO = `/photos/${'a'.repeat(64)}`;

const page = (name, build) => `<h1>${name} ${build}</h1><link href="https://meshwar.test/build/assets/app-${build}.css"><script src="https://meshwar.test/build/assets/app-${build}.js"></script>`;

/** Everything the server has, as one deployment built it. */
const website = (build = 'one') => ({
    '/offline/home': page('home', build),
    '/offline/plan': page('plan', build) + '<script src="/js/offline-planner.js"></script>',
    '/offline/bookings': page('bookings', build),
    '/offline/other': page('other', build),
    [`/build/assets/app-${build}.css`]: 'styles',
    [`/build/assets/app-${build}.js`]: 'script',
    '/build/assets/gaza-map-same.js': 'map',
    '/build/assets/cairo-same.woff2': 'font',
    '/build/manifest.json': JSON.stringify({
        'resources/js/app.js': { file: `assets/app-${build}.js` },
        'resources/css/app.css': { file: `assets/app-${build}.css`, assets: ['assets/cairo-same.woff2'] },
        'resources/js/gaza-map.js': { file: 'assets/gaza-map-same.js' },
    }),
    '/js/offline-planner.js': `planner ${build}`,
    '/api/gazetteer': 'stops',
    '/manifest.json': '{}',
});

async function phoneWithApp(site = website()) {
    const phone = new Phone(site);
    await phone.install('one');

    return phone;
}

async function goOffline(phone) {
    phone.site = {};

    return phone;
}

for (const [address, content] of [['/', 'home'], ['/rides', 'home'], ['/plan?from=a', 'plan'], ['/bookings', 'bookings']]) {
    test(`without internet ${address} opens its own page`, async () => {
        const phone = await goOffline(await phoneWithApp());

        const response = await phone.visit(address);

        assert.match(await response.text(), new RegExp(`^<h1>${content} one`));
    });
}

for (const address of ['/profile', '/driver', '/chat/7', '/admin', '/no-such-page']) {
    test(`without internet ${address} says that it needs the internet, and shows no other page`, async () => {
        const phone = await goOffline(await phoneWithApp());

        const response = await phone.visit(address);

        assert.match(await response.text(), /^<h1>other one/);
    });
}

test('with internet every page comes from the server', async () => {
    const phone = await phoneWithApp();
    phone.site['/plan'] = 'the real planner';

    const response = await phone.visit('/plan');

    assert.equal(await response.text(), 'the real planner');
});

test('a form that could not be sent does not look as if it worked', async () => {
    const phone = await goOffline(await phoneWithApp());

    const response = await phone.visit('/logout', { method: 'POST' });

    assert.equal(response.status, 503);
});

test('the saved pages are asked for as a guest, so they never hold a name', async () => {
    const phone = await phoneWithApp();

    const pages = phone.requests.filter(({ url }) => url.includes('/offline/'));

    assert.equal(pages.length, 4);
    assert.ok(pages.every(({ credentials }) => credentials === 'omit'));
});

test('without internet the saved pages still find their styles, scripts, map and font', async () => {
    const phone = await goOffline(await phoneWithApp());

    for (const [file, content] of [
        ['/build/assets/app-one.css', 'styles'],
        ['/build/assets/app-one.js', 'script'],
        ['/build/assets/gaza-map-same.js', 'map'],
        ['/build/assets/cairo-same.woff2', 'font'],
        ['/js/offline-planner.js', 'planner one'],
        ['/api/gazetteer', 'stops'],
    ]) {
        assert.equal(await (await phone.ask(file)).text(), content, file);
    }
});

test('a page without its style is not saved, so the phone keeps its older pages', async () => {
    const phone = await phoneWithApp();
    phone.site = website('two');
    delete phone.site['/build/assets/app-two.css'];

    await assert.rejects(phone.install('two'));

    await goOffline(phone);
    assert.match(await (await phone.visit('/')).text(), /^<h1>home one/);
});

for (const file of ['/build/assets/gaza-map-same.js', '/build/manifest.json', '/api/gazetteer', '/manifest.json']) {
    test(`the pages are saved even when ${file} could not be`, async () => {
        const site = website();
        delete site[file];

        const phone = await goOffline(await phoneWithApp(site));

        assert.match(await (await phone.visit('/')).text(), /^<h1>home one/);
    });
}

test('a file that was missed the first time is kept as soon as a page uses it', async () => {
    const site = website();
    delete site['/build/assets/gaza-map-same.js'];
    const phone = await phoneWithApp(site);
    phone.site = website();
    await phone.ask('/build/assets/gaza-map-same.js');

    await goOffline(phone);

    assert.equal(await (await phone.ask('/build/assets/gaza-map-same.js')).text(), 'map');
});

test('a new deployment replaces every saved page, and downloads only the files that changed', async () => {
    const phone = await phoneWithApp();
    phone.site = website('two');

    await phone.install('two');

    await goOffline(phone);
    assert.match(await (await phone.visit('/plan')).text(), /^<h1>plan two/);
    assert.equal(await (await phone.ask('/js/offline-planner.js')).text(), 'planner two');
    assert.deepEqual([...phone.caches.keys()].filter((name) => name.includes('one')), []);
    assert.equal(phone.timesAsked('/build/assets/gaza-map-same.js'), 1);
});

test('a new deployment keeps the saved map pictures and car photos', async () => {
    const phone = await phoneWithApp({ ...website(), [TILE]: 'tile', [PHOTO]: 'photo' });
    await phone.ask(TILE);
    await phone.ask(PHOTO);
    phone.site = website('two');

    await phone.install('two');

    assert.equal(await (await phone.ask(TILE)).text(), 'tile');
    assert.equal(await (await phone.ask(PHOTO)).text(), 'photo');
});

test('a car photo is downloaded once', async () => {
    const phone = await phoneWithApp({ ...website(), [PHOTO]: 'photo' });

    await phone.ask(PHOTO);
    phone.now += 300 * DAY;
    await phone.ask(PHOTO);

    assert.equal(phone.timesAsked(PHOTO), 1);
});

test('a map picture is downloaded again after 30 days', async () => {
    const phone = await phoneWithApp({ ...website(), [TILE]: 'old' });
    await phone.ask(TILE);
    phone.site[TILE] = 'new';

    phone.now += 29 * DAY;
    assert.equal(await (await phone.ask(TILE)).text(), 'old');
    phone.now += 2 * DAY;
    assert.equal(await (await phone.ask(TILE)).text(), 'new');
    assert.equal(await (await phone.ask(TILE)).text(), 'new');
    assert.equal(phone.timesAsked(TILE), 2);
});

for (const [problem, answer] of [['there is no internet', undefined], ['the map server refuses', new Response('', { status: 429 })]]) {
    test(`an old map picture is still shown when ${problem}`, async () => {
        const phone = await phoneWithApp({ ...website(), [TILE]: 'old' });
        await phone.ask(TILE);
        phone.site[TILE] = answer;

        phone.now += 60 * DAY;

        assert.equal(await (await phone.ask(TILE)).text(), 'old');
    });
}

test('the phone keeps at most 500 map pictures, and the oldest go first', async () => {
    const tiles = Array.from({ length: 503 }, (_, x) => `https://tile.openstreetmap.org/14/${x}/1.png`);
    const phone = await phoneWithApp({ ...website(), ...Object.fromEntries(tiles.map((tile) => [tile, 'tile'])) });

    for (const tile of tiles) await phone.ask(tile);

    assert.deepEqual(phone.saved('mishwar-map-tiles-v1'), tiles.slice(3));
});

test('a map picture that could not be loaded is not saved', async () => {
    const phone = await phoneWithApp({ ...website(), [TILE]: new Response('busy', { status: 503 }) });

    const response = await phone.ask(TILE);

    assert.equal(response.status, 503);
    assert.deepEqual(phone.saved('mishwar-map-tiles-v1'), []);
});
