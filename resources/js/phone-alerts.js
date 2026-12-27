const SAVED_AS = 'mishwar_alerts';
const TURNED_OFF = 'off';
const NOT_NOW = 'mishwar_alerts_not_now';

/**
 * Alerts that reach this phone while the app is closed. The browser gives the phone an address at its push service, and
 * our server sends the alerts there.
 *
 * The address is also saved with the things of the person who is signed in, which are wiped when somebody else signs in.
 * So an address without that note belongs to the person before.
 */
export class PhoneAlerts {
    isOn = false;

    /**
     * @param {{key: string|null, isAllowed: () => boolean, isForbidden: () => boolean, storage: Storage, post: Function, pushManager: () => Promise<PushManager>}} parts
     */
    constructor({ key, isAllowed, isForbidden, storage, post, pushManager }) {
        Object.assign(this, { key, isAllowed, storage, post, pushManager });
        // Mishwar offers alerts by itself only until the person has answered once
        this.isOffered = !isForbidden() && storage.getItem(SAVED_AS) === null && storage.getItem(NOT_NOW) === null;
    }

    get isTurnedOff() {
        return this.storage.getItem(SAVED_AS) === TURNED_OFF;
    }

    notNow() {
        this.storage.setItem(NOT_NOW, '1');
        this.isOffered = false;
    }

    /** What every page does when it opens. */
    async check() {
        const saved = this.storage.getItem(SAVED_AS);
        const address = await (await this.pushManager()).getSubscription();

        if (saved === null || saved === TURNED_OFF) {
            await address?.unsubscribe();
        } else if (address?.endpoint === saved) {
            this.isOn = true;
        } else if (this.isAllowed()) {
            // The browser has replaced the address by itself
            await this.turnOn();
        }
    }

    /** @returns {Promise<boolean>} whether it worked */
    async turnOn() {
        try {
            const push = await this.pushManager();
            await (await push.getSubscription())?.unsubscribe();
            const address = await push.subscribe({ userVisibleOnly: true, applicationServerKey: this.key });
            const { ok } = await this.post('/api/notifications/phone', address.toJSON());

            if (ok) {
                this.storage.setItem(SAVED_AS, address.endpoint);
                this.isOffered = false;
            } else {
                await address.unsubscribe();
            }
            this.isOn = ok;
        } catch {
            this.isOn = false;
        }

        return this.isOn;
    }

    /** Without internet it works too: the push service then tells our server that the address is gone. */
    async turnOff() {
        const address = await (await this.pushManager()).getSubscription();
        this.storage.setItem(SAVED_AS, TURNED_OFF);
        this.isOffered = false;
        this.isOn = false;

        if (address) {
            await address.unsubscribe();
            await this.post('/api/notifications/phone/off', { endpoint: address.endpoint });
        }
    }

    /**
     * What the open page itself has to show. The rest comes from the push service, also while the app is open.
     *
     * @param {Array<{reaches_phone: boolean}>} news
     */
    toShow(news) {
        return this.isTurnedOff ? [] : news.filter(({ reaches_phone }) => !(this.isOn && reaches_phone));
    }
}
