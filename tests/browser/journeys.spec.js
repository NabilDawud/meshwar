import { expect, test } from '@playwright/test';
import { openTheRoute, phoneOf, ROUTE } from './phones.js';

const RIDER = 'راكب تجريبي (QA)';

let stops;

test.beforeAll(async ({ browser }) => {
    stops = await openTheRoute(browser);
});

async function bookOn(rider, day) {
    await rider.goto('/');
    await rider.getByRole('button', { name: day, exact: true }).click();
    await rider.getByRole('article').filter({ hasText: ROUTE }).getByRole('button', { name: 'احجز مقعداً' }).click();

    return rider.getByRole('dialog', { name: 'احجز مقعداً' });
}

test('a rider books a seat, and the driver sees it', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider');
    const driver = await phoneOf(browser, 'driver');

    const form = await bookOn(rider, 'غداً');
    await form.getByRole('button', { name: 'أكّد الحجز' }).click();

    await expect(rider).toHaveURL('/bookings');
    await expect(rider.getByRole('heading', { name: ROUTE })).toBeVisible();
    await driver.goto('/driver/manifest');
    await driver.getByRole('button', { name: 'غداً' }).click();
    await expect(driver.getByRole('heading', { name: RIDER })).toBeVisible();
});

/**
 * Weak internet: the cars of tomorrow stay on their way until the test lets them arrive.
 */
async function holdTomorrow(rider) {
    let letArrive;
    const isAllowed = new Promise((resolve) => { letArrive = resolve; });
    const tomorrow = await rider.evaluate(() => window.gazaDay(1));
    await rider.route(`**/api/rides/active-vehicles?*date=${tomorrow}*`, async (request) => {
        await isAllowed;
        await request.continue();
    });

    return async () => {
        const answer = rider.waitForResponse(`**/api/rides/active-vehicles?*date=${tomorrow}*`);
        letArrive();
        await (await answer).finished();
    };
}

test('no car of today can be booked while the cars of tomorrow are on their way', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider', { serviceWorkers: 'block' });
    const car = rider.getByRole('article').filter({ hasText: ROUTE });
    await rider.goto('/');
    await expect(car).toBeVisible();
    const letTomorrowArrive = await holdTomorrow(rider);

    await rider.getByRole('button', { name: 'غداً', exact: true }).click();

    await expect(rider.getByText('نبحث عن المركبات...')).toBeVisible();
    await expect(rider.getByRole('heading', { level: 1 })).toHaveText('مركبات غزة');
    await expect(car).toHaveCount(0);
    await letTomorrowArrive();
    await expect(car).toContainText('رحلة غداً');
});

test('a late answer for another day does not replace the day the rider chose last', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider', { serviceWorkers: 'block' });
    const car = rider.getByRole('article').filter({ hasText: ROUTE });
    await rider.goto('/');
    await expect(car).toBeVisible();
    const letTomorrowArrive = await holdTomorrow(rider);

    await rider.getByRole('button', { name: 'غداً', exact: true }).click();
    await rider.getByRole('button', { name: 'اليوم', exact: true }).click();
    await letTomorrowArrive();

    await expect(car).toContainText('لم تبدأ رحلتها بعد');
});

test('a seat booked without internet is sent once, when the connection is back', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider');
    const driver = await phoneOf(browser, 'driver');
    const waiting = rider.getByRole('status', { name: 'بانتظار الإرسال' });

    const form = await bookOn(rider, 'بعد غد');
    await rider.evaluate(() => navigator.serviceWorker.ready);
    await rider.context().setOffline(true);
    await form.getByRole('button', { name: 'أكّد الحجز' }).click();
    await expect(waiting).toContainText('لم يُرسل بعد (1)');
    // Closing the app without internet and opening it again must not lose the booking
    await rider.goto('/');
    await expect(waiting).toContainText('لم يُرسل بعد (1)');
    await rider.context().setOffline(false);

    await expect(waiting).toContainText('تم الإرسال: حجز مقعد');
    await rider.goto('/bookings');
    const booking = rider.getByRole('article').filter({ hasText: ROUTE }).filter({ hasText: 'بعد غد' });
    await expect(booking).toHaveCount(1);
    await driver.goto(`/driver/manifest?date=${await rider.evaluate(() => window.gazaDay(2))}`);
    await expect(driver.getByRole('heading', { name: RIDER })).toHaveCount(1);
});

test('a driver starts a trip, and a rider sees the car on the map until it ends', async ({ browser }) => {
    const driver = await phoneOf(browser, 'driver', {
        permissions: ['geolocation'],
        geolocation: { latitude: stops[1].lat, longitude: stops[1].lng },
    });
    const rider = await phoneOf(browser, 'rider');
    const car = rider.getByLabel('خريطة المركبات').getByLabel(ROUTE);

    await driver.goto('/driver');
    await driver.getByRole('button', { name: 'ابدأ الرحلة' }).click();
    await expect(driver.getByText('رحلتك جارية، والركاب يرون موقعك.')).toBeVisible();
    await rider.goto('/');
    await rider.getByRole('button', { name: 'الخريطة', exact: true }).click();
    await expect(car).toBeVisible();

    await driver.getByRole('button', { name: 'إنهاء الرحلة' }).click();
    await expect(driver.getByRole('button', { name: 'ابدأ الرحلة' })).toBeVisible();
    const positions = rider.waitForResponse('**/api/rides/map-pins');
    await rider.reload();
    await rider.getByRole('button', { name: 'الخريطة', exact: true }).click();
    expect((await (await positions).json()).pins).toEqual([]);
    await expect(car).toHaveCount(0);
});
