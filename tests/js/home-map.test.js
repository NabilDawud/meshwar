import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { counted } from '../../resources/js/counted.js';

const port = { vehicle_id: 1, lng: 34.43, lat: 31.52, vehicle_type_arabic: 'باص', free_seats: 3 };
const khanYounis = { vehicle_id: 2, lng: 34.3, lat: 31.35, vehicle_type_arabic: 'سيارة', free_seats: 1 };
const demoCar = { label: 'تجريبي', stops: [{ lng: 34.35, lat: 31.42 }] };

const place = ({ lng, lat }) => ({ lng, lat });

/** The script of the home page itself. `moves` lists the places that the map was asked to show, each time it moved. */
function homePage(data) {
    const blade = readFileSync(new URL('../../resources/views/rider/home.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/<script>([\s\S]*)<\/script>/)[1]
        .replace(/@js\(.*\)$/m, 'null')
        .replace(/\{\{ route\('(.*?)'\) \}\}/g, '/$1');

    const element = () => ({ setAttribute() {}, appendChild() {}, addEventListener() {}, scrollIntoView() {}, cloneNode: element });
    const moves = [];
    class Marker {
        setLngLat([lng, lat]) {
            this.place = { lng, lat };

            return this;
        }
        getLngLat = () => this.place;
        setPopup = () => this;
        addTo = () => this;
        remove() {}
    }
    class Popup {
        setDOMContent = () => this;
    }

    const page = vm.runInNewContext(`${script}; riderHome();`, {
        counted,
        gazaDay: (days) => `2027-01-0${days + 2}`,
        document: { createElement: element, getElementById: element },
        loadGazaMap: async () => ({
            Marker,
            Popup,
            gazaMap: () => ({ flyTo: ({ center: [lng, lat] }) => moves.push([{ lng, lat }]) }),
            showAll: (map, places) => moves.push(places.map(place)),
        }),
    });
    Object.assign(page, { $nextTick: async () => {}, $refs: { marker: { content: { firstElementChild: element() } } } }, data);

    // Objects of the page's own world never count as strictly equal to the objects of this one
    return { page, moves: () => JSON.parse(JSON.stringify(moves)) };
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
