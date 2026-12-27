import { expect } from '@playwright/test';
import { openTheRoute, phoneOf, send, takeBlocked, test } from './phones.js';

/**
 * Opens each page and waits until its own requests are answered. Whatever the content policy blocks fails the test.
 */
async function openAll(page, addresses) {
    for (const address of addresses) {
        const answer = await page.goto(address, { waitUntil: 'networkidle' });
        expect(answer.status(), address).toBe(200);
        expect(answer.headers()['content-security-policy'], address).toContain("default-src 'self'");
        await expect(page.getByRole('heading', { level: 1 }).first(), address).toBeVisible();
    }
}

/**
 * The pictures of the map come from another address, so here the test answers for it.
 */
async function drawMap(page) {
    let pictures = 0;
    await page.context().route('https://tile.openstreetmap.org/**', (request) => {
        pictures++;

        return request.fulfill({ path: 'public/images/icon-180.png', headers: { 'Access-Control-Allow-Origin': '*' } });
    });

    return () => expect.poll(() => pictures, { message: 'map pictures' }).toBeGreaterThan(0);
}

test.beforeAll(async ({ browser }) => {
    await openTheRoute(browser);
});

test('every page of a visitor works under the content policy', async ({ browser }) => {
    const visitor = await phoneOf(browser);

    await openAll(visitor, ['/plan', '/login', '/offline/home', '/offline/plan', '/offline/bookings', '/offline/other', '/']);

    const mapHasPictures = await drawMap(visitor);
    await visitor.getByRole('button', { name: 'الخريطة', exact: true }).click();
    await mapHasPictures();
});

test('every page of a rider and a driver works under the content policy', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider');
    const driver = await phoneOf(browser, 'driver');
    await rider.goto('/requests');
    await driver.goto('/driver');
    const { request } = await send(rider, '/api/requests', {
        origin_name: 'رفح',
        destination_name: 'غزة',
        departure_date: await rider.evaluate(() => window.gazaDay(1)),
        departure_window: '08:00',
        seats_needed: 2,
    });
    const { offer } = await send(driver, `/api/requests/${request.id}/offers`, { price_ils: 40 });

    await openAll(rider, ['/', '/plan', '/bookings', '/requests', `/requests/${request.id}`, '/trips', '/profile', `/chat/${offer.id}`]);
    // The test accounts have no picture from Google, so the page asks for one here. It must not be blocked.
    await rider.evaluate(() => { document.body.append(Object.assign(new Image(), { src: 'https://lh3.googleusercontent.com/a/picture' })); });
    const mapHasPictures = await drawMap(driver);
    await openAll(driver, ['/driver', '/driver/route', '/driver/schedule', '/driver/manifest', '/driver/offers', '/driver/history', '/profile', `/chat/${offer.id}`]);
    await driver.goto('/driver/route');

    await mapHasPictures();
});

test('a driver adds a photo of the car, and sees it after saving', async ({ browser }) => {
    const driver = await phoneOf(browser, 'driver');
    const photo = driver.getByRole('img', { name: 'صورة المركبة' });
    await driver.goto('/driver/vehicle');

    await driver.locator('input[type=file]').setInputFiles('public/images/icon-180.png');
    await expect(photo).toHaveAttribute('src', /^data:image/);
    await driver.getByRole('button', { name: 'احفظ المركبة' }).click();

    await expect(driver).toHaveURL('/driver');
    await driver.goto('/driver/vehicle');
    await expect(photo).toHaveAttribute('src', /\/photos\//);
    await expect.poll(() => photo.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
});

test('signing out asks first when something was not sent, and then clears the phone', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider');
    const signOut = async () => {
        await rider.goto('/profile');
        await rider.evaluate(() => localStorage.setItem('old_outbox', '[1]'));
        await rider.getByRole('button', { name: 'حسابي' }).click();
        await rider.getByRole('button', { name: 'تسجيل الخروج' }).click();
    };

    rider.once('dialog', (question) => question.dismiss());
    await signOut();
    expect(await rider.evaluate(() => localStorage.getItem('old_outbox'))).toBe('[1]');
    await rider.goto('/profile');
    await expect(rider).toHaveURL('/profile');

    rider.once('dialog', (question) => question.accept());
    await signOut();
    await expect(rider.getByRole('link', { name: 'تسجيل الدخول' }).first()).toBeVisible();
    expect(await rider.evaluate(() => localStorage.getItem('old_outbox'))).toBeNull();
});

test('foreign code in a page does not run', async ({ browser }) => {
    const visitor = await phoneOf(browser);
    const blocked = [];
    await visitor.goto('/');

    await visitor.evaluate(() => {
        document.body.insertAdjacentHTML('beforeend', '<img src="/gone.png" onerror="window.foreignCode = 1">');
        const script = document.createElement('script');
        script.textContent = 'window.foreignCode = 2';
        document.body.append(script);
    });

    await expect.poll(() => blocked.push(...takeBlocked())).toBeGreaterThanOrEqual(2);
    expect(await visitor.evaluate(() => window.foreignCode)).toBeUndefined();
});
