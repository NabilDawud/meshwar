import assert from 'node:assert/strict';
import { test } from 'node:test';
import { PhoneAlerts } from '../../resources/js/phone-alerts.js';

/** A browser that hands out a new address each time somebody subscribes, and a server that remembers what it is told. */
function aPhone({ saved = null, answer = null, address = null, isAllowed = true, isForbidden = false, givesAddress = true, isServerReachable = true } = {}) {
    const phone = { saved, answer, address, asked: [], subscribedWith: null, count: 0 };
    const subscription = (endpoint) => ({
        endpoint,
        toJSON: () => ({ endpoint, keys: { p256dh: 'p', auth: 'a' } }),
        unsubscribe: async () => { phone.address = null; },
    });
    if (address) phone.address = subscription(address);

    phone.alerts = new PhoneAlerts({
        key: 'public-key',
        isAllowed: () => isAllowed,
        isForbidden: () => isForbidden,
        storage: {
            getItem: (name) => (name === 'mishwar_alerts' ? phone.saved : phone.answer),
            setItem: (name, value) => { phone[name === 'mishwar_alerts' ? 'saved' : 'answer'] = value; },
        },
        post: async (url, body) => {
            phone.asked.push([url, body.endpoint]);

            return { ok: isServerReachable };
        },
        pushManager: async () => ({
            getSubscription: async () => phone.address,
            subscribe: async (options) => {
                phone.subscribedWith = options;
                if (!givesAddress) throw new Error('AbortError');
                phone.address = subscription(`new-${++phone.count}`);

                return phone.address;
            },
        }),
    });

    return phone;
}

test('turning alerts on tells the server where the phone is', async () => {
    const phone = aPhone();

    const isOn = await phone.alerts.turnOn();

    assert.equal(isOn, true);
    assert.equal(phone.alerts.isOn, true);
    assert.equal(phone.saved, 'new-1');
    assert.deepEqual(phone.asked, [['/api/notifications/phone', 'new-1']]);
    assert.deepEqual(phone.subscribedWith, { userVisibleOnly: true, applicationServerKey: 'public-key' });
});

test('alerts stay off when the server did not get the address', async () => {
    const phone = aPhone({ isServerReachable: false });

    const isOn = await phone.alerts.turnOn();

    assert.equal(isOn, false);
    assert.deepEqual([phone.alerts.isOn, phone.address, phone.saved], [false, null, null]);
});

test('alerts stay off when the browser gives no address', async () => {
    const phone = aPhone({ givesAddress: false });

    const isOn = await phone.alerts.turnOn();

    assert.equal(isOn, false);
    assert.deepEqual([phone.alerts.isOn, phone.asked], [false, []]);
});

test('turning alerts off ends them on the phone and on the server, and is remembered', async () => {
    const phone = aPhone({ saved: 'mine', address: 'mine' });
    await phone.alerts.check();

    await phone.alerts.turnOff();

    assert.deepEqual([phone.alerts.isOn, phone.alerts.isTurnedOff, phone.address], [false, true, null]);
    assert.deepEqual(phone.asked, [['/api/notifications/phone/off', 'mine']]);
    await phone.alerts.check();
    assert.equal(phone.alerts.isOn, false);
});

test('a page that opens later knows that alerts are on, without asking the server', async () => {
    const phone = aPhone({ saved: 'mine', address: 'mine' });

    await phone.alerts.check();

    assert.equal(phone.alerts.isOn, true);
    assert.deepEqual(phone.asked, []);
});

test('the next person on a shared phone does not get the alerts of the person before', async () => {
    const phone = aPhone({ saved: null, address: 'of-the-person-before' });

    await phone.alerts.check();

    assert.deepEqual([phone.alerts.isOn, phone.alerts.isTurnedOff, phone.address], [false, false, null]);
});

test('an address the browser has replaced is sent again', async () => {
    const phone = aPhone({ saved: 'older', address: 'replaced' });

    await phone.alerts.check();

    assert.equal(phone.alerts.isOn, true);
    assert.deepEqual(phone.asked, [['/api/notifications/phone', 'new-1']]);
    assert.equal(phone.saved, 'new-1');
});

test('alerts that were forbidden in the browser later count as off, and no page asks for them by itself', async () => {
    const phone = aPhone({ saved: 'mine', address: null, isAllowed: false });

    await phone.alerts.check();

    assert.deepEqual([phone.alerts.isOn, phone.asked, phone.subscribedWith], [false, [], null]);
});

test('with the app open, news that also comes from the push service is not shown twice', () => {
    const { alerts } = aPhone();
    const booking = { id: '1', reaches_phone: true };
    const message = { id: '2', reaches_phone: false };

    assert.deepEqual(alerts.toShow([booking, message]), [booking, message]);
    alerts.isOn = true;
    assert.deepEqual(alerts.toShow([booking, message]), [message]);
});

test('somebody who turned alerts off sees none with the app open either', () => {
    const { alerts } = aPhone({ saved: 'off' });

    assert.deepEqual(alerts.toShow([{ id: '1', reaches_phone: true }, { id: '2', reaches_phone: false }]), []);
});

test('alerts are offered until the person answers', async () => {
    const phone = aPhone();
    assert.equal(phone.alerts.isOffered, true);

    phone.alerts.notNow();

    assert.equal(phone.alerts.isOffered, false);
    assert.equal(aPhone({ answer: phone.answer }).alerts.isOffered, false);
});

test('turning alerts on or off anywhere answers the offer too', async () => {
    const on = aPhone();
    await on.alerts.turnOn();
    assert.equal(on.alerts.isOffered, false);

    const off = aPhone({ saved: 'mine', address: 'mine' });
    await off.alerts.turnOff();
    assert.equal(off.alerts.isOffered, false);
    assert.equal(aPhone({ saved: 'off' }).alerts.isOffered, false);
});

test('the offer stays when turning on failed, so the person can try again', async () => {
    const phone = aPhone({ isServerReachable: false });

    await phone.alerts.turnOn();

    assert.equal(phone.alerts.isOffered, true);
});

test('nothing is offered to somebody who forbade alerts in the browser', () => {
    assert.equal(aPhone({ isForbidden: true }).alerts.isOffered, false);
});
