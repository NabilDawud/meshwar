import assert from 'node:assert/strict';
import { test } from 'node:test';
import { News, showAlert } from '../../resources/js/news.js';

const notice = (id, read = false) => ({ id, read });

test('what was there when the page opened gives no alert', () => {
    const news = new News();

    assert.deepEqual(news.arrived([notice('old')]), []);
    assert.deepEqual(news.arrived([notice('old')]), []);
});

test('the first notification alerts, also when nothing was unread before', () => {
    const news = new News();
    news.arrived([]);

    assert.deepEqual(news.arrived([notice('first')]), [notice('first')]);
    assert.deepEqual(news.arrived([notice('first')]), []);
});

test('a new one alerts when another was read in the meantime', () => {
    const news = new News();
    news.arrived([notice('old')]);

    assert.deepEqual(news.arrived([notice('new'), notice('old', true)]), [notice('new')]);
});

test('one that was already read on another phone gives no alert', () => {
    const news = new News();
    news.arrived([]);

    assert.deepEqual(news.arrived([notice('new', true)]), []);
});

test('two that arrive between two looks both alert, the older one first', () => {
    const news = new News();
    news.arrived([]);

    assert.deepEqual(news.arrived([notice('second'), notice('first')]).map(({ id }) => id), ['first', 'second']);
});

test('an alert goes through the service worker, because Chrome on Android accepts no other way', async () => {
    const shown = [];
    const registration = { showNotification: async (...alert) => shown.push(alert) };

    await showAlert({ id: 'n1', title: 'حجز جديد', message: 'من دير البلح', action_url: '/driver/manifest' }, registration);

    assert.deepEqual(shown, [['حجز جديد', {
        body: 'من دير البلح', icon: '/images/icon-192.png', tag: 'n1', dir: 'rtl', lang: 'ar', data: { url: '/driver/manifest' },
    }]]);
});

test('an alert shows its own text when the message is not for a locked screen', async () => {
    const shown = [];
    const registration = { showNotification: async (...alert) => shown.push(alert) };

    await showAlert({ id: 'n1', title: 'رسالة جديدة من سمر', message: 'أنا مريضة', alert_text: 'افتح المحادثة لتقرأها.' }, registration);

    assert.equal(shown[0][1].body, 'افتح المحادثة لتقرأها.');
});
