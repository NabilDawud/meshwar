import { expect } from '@playwright/test';
import { openTheRoute, phoneOf, test } from './phones.js';

/**
 * Stands in for the browser's own push service, which can't be reached from a test. It keeps the address across pages, as
 * a browser does.
 */
function pushServiceOfTheTest() {
    const NAME = 'address-in-the-browser';
    const read = () => document.cookie.split('; ').find((cookie) => cookie.startsWith(`${NAME}=`))?.split('=')[1];
    const addressOf = (endpoint) => endpoint && {
        endpoint: atob(endpoint),
        toJSON: () => ({ endpoint: atob(endpoint), keys: { p256dh: 'B'.repeat(87), auth: 'a'.repeat(22) } }),
        unsubscribe: async () => { document.cookie = `${NAME}=; max-age=0; path=/`; },
    };

    PushManager.prototype.getSubscription = async () => addressOf(read());
    PushManager.prototype.subscribe = async () => {
        document.cookie = `${NAME}=${btoa(`https://fcm.googleapis.com/fcm/send/${Date.now()}`)}; path=/`;

        return addressOf(read());
    };
}

const news = (page) => page.getByRole('button', { name: 'الإشعارات', exact: true });
const list = (page) => page.getByRole('dialog', { name: 'الإشعارات' });
const turnOn = (page) => list(page).getByRole('button', { name: 'تفعيل تنبيهات هذا الهاتف' });
const turnOff = (page) => list(page).getByRole('button', { name: 'إيقاف تنبيهات هذا الهاتف' });
const offer = (page) => page.getByRole('region', { name: 'هل نخبرك عند كل حجز جديد؟' });

/** A driver with a saved route, on a phone that was never asked. */
async function driverWithRoute(browser, setUp) {
    await openTheRoute(browser);
    const driver = await phoneOf(browser, 'driver', { permissions: ['notifications'] });
    // A browser without a screen always says "denied" here, even when the test allows alerts
    await driver.addInitScript(() => Object.defineProperty(Notification, 'permission', { get: () => 'default' }));
    await driver.addInitScript(setUp);
    await driver.goto('/driver');

    return driver;
}

async function phoneWithAlerts(browser) {
    const page = await phoneOf(browser, 'rider', { permissions: ['notifications'] });
    await page.addInitScript(pushServiceOfTheTest);
    await page.goto('/bookings');
    await news(page).click();
    await turnOn(page).click();
    await expect(turnOff(page)).toBeVisible();

    return page;
}

test('alerts stay on when another page opens, until the person turns them off', async ({ browser }) => {
    const rider = await phoneWithAlerts(browser);

    await rider.goto('/plan');
    await news(rider).click();
    await expect(turnOff(rider)).toBeVisible();

    await turnOff(rider).click();
    await expect(turnOn(rider)).toBeVisible();
    await rider.reload();
    await news(rider).click();
    await expect(turnOn(rider)).toBeVisible();
});

test('signing out tells the server which phone to forget, and the next person starts without alerts', async ({ browser }) => {
    const phone = await phoneWithAlerts(browser);
    const address = await phone.evaluate(() => localStorage.getItem('mishwar_alerts'));
    await phone.getByRole('button', { name: 'إغلاق' }).click();

    await phone.getByRole('button', { name: 'حسابي' }).click();
    const [signOut] = await Promise.all([
        phone.waitForRequest((request) => request.url().endsWith('/logout')),
        phone.getByRole('button', { name: 'تسجيل الخروج' }).click(),
    ]);
    expect(new URLSearchParams(signOut.postData()).get('phone_address')).toBe(address);
    // Signing in before this is finished would be undone by it
    await phone.waitForURL('/', { waitUntil: 'networkidle' });

    await phone.goto('/api/qa-login?as=driver');
    await phone.goto('/driver');
    await news(phone).click();
    await expect(turnOn(phone)).toBeVisible();
    await expect.poll(() => phone.evaluate(async () => (await (await navigator.serviceWorker.ready).pushManager.getSubscription()) ?? null)).toBeNull();
});

/** A browser without a screen shows no alerts, so this looks at what the real service worker would show. */
test('an alert from the push service is handed to the phone as our server wrote it', async ({ browser }) => {
    const rider = await phoneOf(browser, 'rider');
    await rider.goto('/plan');
    await rider.evaluate(() => navigator.serviceWorker.ready.then(() => null));
    const alert = { title: 'أُلغي الحجز', body: 'أُلغي حجزك', tag: 'n1', dir: 'rtl', lang: 'ar', data: { url: '/bookings' } };

    const shown = await rider.context().serviceWorkers()[0].evaluate((alert) => {
        const shown = [];
        self.registration.showNotification = async (...parts) => { shown.push(parts); };
        self.dispatchEvent(new PushEvent('push', { data: JSON.stringify(alert) }));

        return shown;
    }, alert);

    const { title, ...options } = alert;
    expect(shown).toEqual([[title, options]]);
});

test('a driver with a route is offered alerts once, and "not now" is respected', async ({ browser }) => {
    const driver = await driverWithRoute(browser, pushServiceOfTheTest);

    await offer(driver).getByRole('button', { name: 'ليس الآن' }).click();
    await expect(offer(driver)).toBeHidden();

    await driver.reload();
    await news(driver).click();
    await expect(turnOn(driver)).toBeVisible();
    await expect(offer(driver)).toBeHidden();
});

test('accepting the offer turns the alerts on', async ({ browser }) => {
    const driver = await driverWithRoute(browser, pushServiceOfTheTest);

    await offer(driver).getByRole('button', { name: 'تفعيل تنبيهات هذا الهاتف' }).click();

    await expect(offer(driver)).toBeHidden();
    await news(driver).click();
    await expect(turnOff(driver)).toBeVisible();
});

test('an iPhone in a Safari tab shows how to get alerts instead of a button that cannot work', async ({ browser }) => {
    const iPhone = await driverWithRoute(browser, () => {
        delete window.PushManager;
        delete window.Notification;
        Object.defineProperty(navigator, 'standalone', { value: false });
    });

    await expect(offer(iPhone).getByText('إضافة إلى الشاشة الرئيسية')).toBeVisible();
    await expect(offer(iPhone).getByRole('button')).toHaveText(['فهمت']);
    await offer(iPhone).getByRole('button', { name: 'فهمت' }).click();
    await expect(offer(iPhone)).toBeHidden();

    await news(iPhone).click();
    await expect(list(iPhone).getByText('إضافة إلى الشاشة الرئيسية')).toBeVisible();
    await expect(turnOn(iPhone)).toBeHidden();
});
