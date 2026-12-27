import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Phone } from './phone.js';

const tap = async (phone, url) => {
    let isClosed = false;
    await phone.happen(phone.listeners.notificationclick, { notification: { data: { url }, close: () => { isClosed = true; } } });

    return isClosed;
};

async function phoneWithWindows(...addresses) {
    const phone = new Phone({ '/offline/home': '', '/offline/plan': '', '/offline/bookings': '', '/offline/other': '' });
    phone.windows = addresses;
    await phone.install('one');

    return phone;
}

test('tapping an alert opens its page', async () => {
    const phone = await phoneWithWindows('/plan');

    const isClosed = await tap(phone, '/driver/offers');

    assert.equal(isClosed, true);
    assert.deepEqual(phone.opened, ['/driver/offers']);
    assert.deepEqual(phone.focused, []);
});

test('tapping an alert goes back to its page when that is already open', async () => {
    const phone = await phoneWithWindows('/plan', '/chat/7');

    await tap(phone, '/chat/7');

    assert.deepEqual(phone.opened, []);
    assert.deepEqual(phone.focused, ['/chat/7']);
});

test('an alert that arrives while the app is closed is shown as the server wrote it', async () => {
    const phone = await phoneWithWindows();
    const alert = { title: 'أُلغي الحجز', body: 'أُلغي حجزك', tag: 'n1', dir: 'rtl', lang: 'ar', icon: '/images/icon-192.png', data: { url: '/bookings' } };

    await phone.happen(phone.listeners.push, { data: { json: () => alert } });

    const { title, ...options } = alert;
    assert.deepEqual(phone.shown, [[title, options]]);
});
