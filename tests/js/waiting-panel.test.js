import assert from 'node:assert/strict';
import { test } from 'node:test';
import { itemsToShow } from '../../resources/js/waiting-panel.js';

const item = (details) => ({ url: '/api/bookings', problem: 'no internet', isRefused: false, ...details });

test('something on its first try is not shown as waiting yet', () => {
    assert.deepEqual(itemsToShow([item({ problem: undefined })], '/plan'), []);
});

test('a waiting message shows on other pages, but not in its own chat, which already shows it', () => {
    const message = item({ url: '/api/chat/4' });

    assert.deepEqual(itemsToShow([message], '/driver'), [message]);
    assert.deepEqual(itemsToShow([message], '/chat/5'), [message]);
    assert.deepEqual(itemsToShow([message], '/chat/4'), []);
});

test('a refused message shows on other pages, but not in its own chat, which says why and can send it again', () => {
    const message = item({ url: '/api/chat/4', isRefused: true });

    assert.deepEqual(itemsToShow([message], '/driver'), [message]);
    assert.deepEqual(itemsToShow([message], '/chat/4'), []);
});

test('a booking shows on the bookings page', () => {
    assert.equal(itemsToShow([item()], '/bookings').length, 1);
});
