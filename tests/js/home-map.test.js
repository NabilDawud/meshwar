import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { counted } from '../../resources/js/counted.js';
import { isOldPosition } from '../../resources/js/route-line.js';
import { positionAge } from '../../resources/js/saved-copy.js';

const minutesAgo = (minutes) => new Date(Date.now() - minutes * 60000).toISOString();
const port = { vehicle_id: 1, lng: 34.43, lat: 31.52, vehicle_type_arabic: 'باص', free_seats: 3, last_position_at: minutesAgo(1) };
const khanYounis = { vehicle_id: 2, lng: 34.3, lat: 31.35, vehicle_type_arabic: 'سيارة', free_seats: 1, last_position_at: minutesAgo(1) };
const demoCar = { label: 'تجريبي', stops: [{ lng: 34.35, lat: 31.42 }] };

const place = ({ lng, lat }) => ({ lng, lat });

/**
 * The script of the home page itself. `moves` lists the places that the map was asked to show, each time it moved.
 * `vehicles` says what the map shows now, `tapVehicle` opens the small window of the first one, and `openWindows` gives the
 * words in the windows that are still open. `shownWindows` names the routes whose window was moved into view. The server gives `answer`.
 */
function homePage(data, answer = { ok: false }) {
    const blade = readFileSync(new URL('../../resources/views/rider/home.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/<script[^>]*>([\s\S]*)<\/script>/)[1]
        .replace(/@js\(.*\)$/m, 'null')
        .replace(/\{\{ route\('(.*?)'\) \}\}/g, '/$1');

    const element = () => {
        const classes = new Set();
        const children = [];
        const listeners = [];

        return {
            classes,
            children,
            classList: { toggle: (name, isOn) => (isOn ? classes.add(name) : classes.delete(name)) },
            appendChild: (child) => children.push(child),
            cloneNode: element,
            click: () => listeners.forEach((listener) => listener()),
            setAttribute() {},
            addEventListener: (event, listener) => listeners.push(listener),
            scrollIntoView() {},
        };
    };
    const moves = [];
    const onMap = new Set();
    class Marker {
        constructor({ element: drawing }) {
            this.drawing = drawing;
        }
        setLngLat([lng, lat]) {
            this.place = { lng, lat };

            return this;
        }
        getLngLat = () => this.place;
        setPopup(popup) {
            this.popup = popup;

            return this;
        }
        addTo() {
            onMap.add(this);

            return this;
        }
        remove() {
            this.popup.isOpen = false;
            onMap.delete(this);
        }
        words = () => this.popup.content.children.map(({ textContent }) => textContent);
    }
    const shown = [];
    class Popup {
        on(event, listener) {
            this.listener = listener;
        }
        setDOMContent(content) {
            this.content = content;

            return this;
        }
    }

    const page = vm.runInNewContext(`${script}; riderHome();`, {
        counted,
        isOldPosition,
        positionAge,
        server: { get: async () => answer },
        gazaDay: (days) => `2027-01-0${days + 2}`,
        document: { createElement: element, getElementById: element },
        loadGazaMap: async () => ({
            Marker,
            Popup,
            gazaMap: () => ({ flyTo: ({ center: [lng, lat] }) => moves.push([{ lng, lat }]) }),
            showWindow: (map, popup) => shown.push(popup.content.children.map(({ textContent }) => textContent)[1]),
            showAll: (map, places) => moves.push(places.map(place)),
        }),
    });
    Object.assign(page, { $nextTick: async () => {}, $refs: { marker: { content: { firstElementChild: element() } } } }, data);

    // Objects of the page's own world never count as strictly equal to the objects of this one
    return {
        page,
        moves: () => JSON.parse(JSON.stringify(moves)),
        vehicles: () => [...onMap].map((marker) => ({ isOld: marker.drawing.classes.has('is-old'), age: marker.words().at(-1).split('، ')[1] })),
        placesOnMap: () => JSON.parse(JSON.stringify([...onMap].map((marker) => marker.place))),
        tapVehicle: () => {
            const [marker] = onMap;
            marker.popup.isOpen = true;
            marker.popup.listener?.();
            marker.drawing.click();
        },
        shownWindows: () => [...shown],
        openWindows: () => [...onMap].filter(({ popup }) => popup.isOpen).map((marker) => [...marker.words()]),
    };
}

test('the map opens where all vehicles are', async () => {
    const { page, moves } = homePage({ mapPins: [port, khanYounis] });

    await page.toggleMap();

    assert.deepEqual(moves(), [[place(port), place(khanYounis)]]);
});

test('the map moves to the vehicles when they arrive after it opened', async () => {
    const { page, moves } = homePage({ mapPins: [] });
    await page.toggleMap();
    page.mapPins = [port];

    page.renderVehicleMarkers();

    assert.deepEqual(moves(), [[place(port)]]);
});

test('the map stays where the rider moved it when the vehicles refresh', async () => {
    const { page, moves } = homePage({ mapPins: [port] });
    await page.toggleMap();
    page.mapPins = [khanYounis];

    page.renderVehicleMarkers();

    assert.deepEqual(moves(), [[place(port)]]);
});

test('the map stays on the vehicle that the rider chose when the others arrive later', async () => {
    const { page, moves } = homePage({ mapPins: [] });
    await page.showOnMap({ vehicle_id: 1, last_longitude: port.lng, last_latitude: port.lat });
    page.mapPins = [port, khanYounis];

    page.renderVehicleMarkers();

    assert.deepEqual(moves(), [[place(port)]]);
});

test('the map opens on the demo cars when there is no real vehicle', async () => {
    const { page, moves } = homePage({ mapPins: [], demoCars: [demoCar] });

    await page.toggleMap();

    assert.deepEqual(moves(), [demoCar.stops]);
});

test('the map keeps its usual place when there is no vehicle at all', async () => {
    const { page, moves } = homePage({ mapPins: [] });

    await page.toggleMap();

    assert.deepEqual(moves(), []);
});

test('a vehicle on the map looks old only when nobody has heard from it for 15 minutes', async () => {
    const { page, vehicles } = homePage({
        mapPins: [
            { ...port, last_landmark: 'ميناء غزة', last_position_at: minutesAgo(14), position_age_arabic: 'منذ 14 دقيقة' },
            { ...khanYounis, last_landmark: 'خان يونس', last_position_at: minutesAgo(16), position_age_arabic: 'منذ 16 دقيقة' },
        ],
    });

    await page.toggleMap();

    assert.deepEqual(vehicles().map(({ isOld }) => isOld), [false, true]);
});

test('a vehicle on the map becomes old and says its real age when the internet is gone', async () => {
    const { page, vehicles } = homePage({
        mapPins: [{ ...port, last_landmark: 'ميناء غزة', last_position_at: minutesAgo(5), position_age_arabic: 'منذ 5 دقائق' }],
    });
    await page.toggleMap();
    page.mapPins[0].last_position_at = minutesAgo(20);
    page.countAgesAt = Date.now();

    await page.fetchMapPins();

    assert.deepEqual(vehicles(), [{ isOld: true, age: 'قبل 20 دقيقة' }]);
});

test('a vehicle on the map looks live again when a new position arrives', async () => {
    const pin = { ...port, last_landmark: 'ميناء غزة', position_age_arabic: 'الآن' };
    const { page, vehicles } = homePage(
        { mapPins: [{ ...pin, last_position_at: minutesAgo(20) }] },
        { ok: true, data: { pins: [{ ...pin, last_position_at: minutesAgo(0) }] } },
    );
    await page.toggleMap();

    await page.fetchMapPins();

    assert.deepEqual(vehicles().map(({ isOld }) => isOld), [false]);
});

test('the small window of a vehicle stays open and gets the new words when the positions refresh', async () => {
    const pin = { ...port, route_name: 'ميناء ⇄ ساحة', last_landmark: 'ميناء غزة', position_age_arabic: 'منذ 3 دقائق' };
    const moved = { ...pin, lng: 34.44, lat: 31.51, free_seats: 2, last_landmark: 'ساحة', position_age_arabic: 'الآن' };
    const { page, tapVehicle, openWindows, placesOnMap } = homePage({ mapPins: [pin], countAgesAt: null }, { ok: true, data: { pins: [moved] } });
    await page.toggleMap();
    tapVehicle();

    await page.fetchMapPins();

    assert.deepEqual(openWindows(), [['باص، مقعدان شاغران', 'ميناء ⇄ ساحة', 'أقرب محطة: ساحة، الآن']]);
    assert.deepEqual(placesOnMap(), [place(moved)]);
});

test('a vehicle tapped on the map is marked in the list', async () => {
    const { page, tapVehicle } = homePage({ mapPins: [port, khanYounis] });
    await page.toggleMap();

    tapVehicle();

    assert.equal(page.selectedVehicleId, port.vehicle_id);
});

test('the map brings the whole window of a tapped vehicle into view, and does not move again when it refreshes', async () => {
    const pin = { ...port, route_name: 'ميناء ⇄ ساحة' };
    const { page, tapVehicle, shownWindows } = homePage({ mapPins: [pin] }, { ok: true, data: { pins: [pin] } });
    await page.toggleMap();
    tapVehicle();

    await page.fetchMapPins();

    assert.deepEqual(shownWindows(), ['ميناء ⇄ ساحة']);
});

test('a vehicle leaves the map when its trip ends', async () => {
    const { page, placesOnMap } = homePage({ mapPins: [port, khanYounis] }, { ok: true, data: { pins: [khanYounis] } });
    await page.toggleMap();

    await page.fetchMapPins();

    assert.deepEqual(placesOnMap(), [place(khanYounis)]);
});

test('the demo cars leave the map when a real vehicle arrives', async () => {
    const { page, placesOnMap } = homePage({ mapPins: [], demoCars: [demoCar] }, { ok: true, data: { pins: [port] } });
    await page.toggleMap();

    await page.fetchMapPins();

    assert.deepEqual(placesOnMap(), [place(port)]);
});
