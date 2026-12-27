import { expect, test } from '@playwright/test';

const ROUTE = 'خط الاختبار';
const RIDER = 'راكب تجريبي (QA)';

/** The first three open stops of the real list, so that closing a stop never breaks these tests. */
let stops;

/**
 * A phone of its own for one person, signed in with the test sign-in.
 */
async function phoneOf(browser, role, options = {}) {
    const phone = await browser.newContext(options);
    const page = await phone.newPage();
    await page.goto(`/api/qa-login?as=${role}`);

    return page;
}

/**
 * The same questions the driver's pages send, because these tests are about what happens afterwards.
 */
async function send(page, url, body) {
    const answer = await page.evaluate(([url, body]) => window.server.post(url, body), [url, body]);
    expect(answer, url).toMatchObject({ ok: true });

    return answer.data;
}

async function bookOn(rider, day) {
    await rider.goto('/');
    await rider.getByRole('button', { name: day, exact: true }).click();
    await rider.getByRole('article').filter({ hasText: ROUTE }).getByRole('button', { name: 'احجز مقعداً' }).click();

    return rider.getByRole('dialog', { name: 'احجز مقعداً' });
}

test.beforeAll(async ({ browser }) => {
    const driver = await phoneOf(browser, 'driver');
    await driver.goto('/driver');
    const { landmarks } = await (await driver.request.get('/api/gazetteer')).json();
    stops = landmarks.slice(0, 3);

    const { routes } = await (await driver.request.get('/api/driver/routes')).json();
    if (routes.length === 0) {
        await send(driver, '/api/driver/vehicle', { type: 'car', seat_count: 4, license_plate: '1-2345-67' });
        const { route } = await send(driver, '/api/driver/route', {
            name: ROUTE,
            first_trip_time: '07:00',
            stops: stops.map(({ id, name_ar }, index) => ({ order: index + 1, id, name: name_ar, fare_ils: index === 0 ? 0 : 3 })),
        });
        // Every day, because drivers without a weekly plan are off on Fridays
        await send(driver, '/api/driver/schedules', {
            schedules: [0, 1, 2, 3, 4, 5, 6].map((day_of_week) => ({ day_of_week, route_id: route.id, start_time: '07:00', is_day_off: false })),
        });
    }

    await driver.context().close();
});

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
