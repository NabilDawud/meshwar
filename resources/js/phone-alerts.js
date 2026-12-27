const SAVED_AS = 'mishwar_alerts';
const TURNED_OFF = 'off';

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
     * @param {{key: string|null, isAllowed: () => boolean, storage: Storage, post: Function, pushManager: () => Promise<PushManager>}} parts
     */
    constructor({ key, isAllowed, storage, post, pushManager }) {
        Object.assign(this, { key, isAllowed, storage, post, pushManager });
    }

    get isTurnedOff() {
        return this.storage.getItem(SAVED_AS) === TURNED_OFF;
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
