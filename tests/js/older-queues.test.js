import assert from 'node:assert/strict';
import { test } from 'node:test';
import { moveOlderQueues } from '../../resources/js/older-queues.js';
import { Outbox } from '../../resources/js/outbox.js';

/** Works like localStorage: its keys are the names of what it holds. */
class FakeStorage {
    getItem(key) {
        return this[key] ?? null;
    }

    setItem(key, value) {
        this[key] = value;
    }

    removeItem(key) {
        delete this[key];
    }
}

test('everything from the older lists waits in the shared one, with the marks the server already knows', async () => {
    const storage = new FakeStorage();
    const older = {
        mishwar_booking_outbox: { route_id: 7, travel_date: '2027-01-04', pickup_stop: 'A', dropoff_stop: 'B', client_mutation_id: 'b', status: 'waiting_to_send' },
        mishwar_request_outbox: { origin_name: 'A', destination_name: 'B', client_mutation_id: 'r' },
        meshwar_driver_offers_outbox: [{ requestId: 3, payload: { price_ils: 40, client_mutation_id: 'o' } }],
        meshwar_ratings_outbox: [{ trip_type: 'line', trip_id: 5, rating: 4, client_mutation_id: 's' }],
        meshwar_trip_end_outbox: 1,
        meshwar_chat_outbox_12: [{ message: 'M', client_mutation_id: 'c1' }, { message: 'N', client_mutation_id: 'c2' }],
        meshwar_chat_outbox_13: [],
        cached_vehicle_photos: ['a large photo that no page reads'],
        mishwar_cached_bookings: [{ id: 1 }],
    };
    Object.entries(older).forEach(([key, value]) => storage.setItem(key, JSON.stringify(value)));
    const outbox = new Outbox(storage, async () => assert.fail('moving sends nothing'));

    moveOlderQueues(storage, outbox);

    assert.deepEqual(Object.keys(storage), ['mishwar_outbox']);
    assert.deepEqual(outbox.items.map((item) => [item.url, item.body.client_mutation_id]).slice(0, 4), [
        ['/api/bookings', 'b'],
        ['/api/requests', 'r'],
        ['/api/requests/3/offers', 'o'],
        ['/api/trips/rate', 's'],
    ]);
    assert.deepEqual(outbox.items[0].body, { route_id: 7, travel_date: '2027-01-04', pickup_stop: 'A', dropoff_stop: 'B', client_mutation_id: 'b' });
    assert.equal(outbox.find('trip_end').body.is_trip_active, false);
    assert.deepEqual(outbox.items.slice(5).map((item) => [item.url, item.body.message]), [['/api/chat/12', 'M'], ['/api/chat/12', 'N']]);
});

test('a phone without older lists stays as it is', () => {
    const storage = new FakeStorage();

    moveOlderQueues(storage, new Outbox(storage, async () => {}));

    assert.deepEqual(Object.keys(storage), []);
});
