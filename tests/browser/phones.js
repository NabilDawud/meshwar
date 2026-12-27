import { expect, test as base } from '@playwright/test';

export const ROUTE = 'خط الاختبار';

/** What the browser refused to load or run in any test, because of the content policy. */
const blocked = [];

/**
 * A phone of its own for one person, signed in with the test sign-in. Without a role it belongs to a visitor.
 */
export async function phoneOf(browser, role, options = {}) {
    const phone = await browser.newContext(options);
    const page = await phone.newPage();
    page.on('console', (message) => {
        if (message.text().includes('Content Security Policy')) blocked.push(`${page.url()}: ${message.text()}`);
    });
    if (role) await page.goto(`/api/qa-login?as=${role}`);

    return page;
}

export const takeBlocked = () => blocked.splice(0);

/**
 * Every test fails when the content policy blocked anything. This is part of the test itself, because an afterEach in a
 * shared file only counts for the first file that loads it.
 */
export const test = base.extend({
    nothingBlocked: [async ({}, use) => {
        await use();
        expect(takeBlocked(), 'blocked by the content policy').toEqual([]);
    }, { auto: true }],
});

/**
 * The same questions the app's pages send, because these tests are about what happens afterwards.
 */
export async function send(page, url, body) {
    const answer = await page.evaluate(([url, body]) => window.server.post(url, body), [url, body]);
    expect(answer, url).toMatchObject({ ok: true });

    return answer.data;
}

/**
 * Gives the driver a car and a route, once for all tests.
 *
 * @returns The stops of the route: the first three open ones of the real list, so that closing a stop never breaks a test
 */
export async function openTheRoute(browser) {
    const driver = await phoneOf(browser, 'driver');
    await driver.goto('/driver');
    const { landmarks } = await (await driver.request.get('/api/gazetteer')).json();
    const stops = landmarks.slice(0, 3);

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

    return stops;
}
