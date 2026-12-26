const KEY = 'mishwar_outbox';

/**
 * What people send waits here, on the phone, until the server has saved it or they delete it themselves.
 *
 * Each item has a label for people, the address it goes to and its body. The server recognises an item it already has by
 * the client_mutation_id in the body, so sending one again after a lost answer is safe.
 */
export class Outbox extends EventTarget {
    /**
     * @param {Storage} storage
     * @param {(url: string, body: object) => Promise<object>} post answers like ask() in server.js
     */
    constructor(storage, post) {
        super();
        this.storage = storage;
        this.post = post;
        this.items = [];
        this.onTheirWay = new Set();
        this.isSending = false;
        this.isStored = true;
        this.load();
    }

    /**
     * Read the phone again, because another tab may have changed the list.
     */
    load() {
        try {
            if (this.isStored) {
                this.items = JSON.parse(this.storage.getItem(KEY)) ?? [];
            }
        } catch {
            // Storage is blocked, so things wait as long as this page is open
        }

        this.dispatchEvent(new Event('change'));
    }

    find(id) {
        return this.items.find((item) => item.id === id);
    }

    /**
     * Keep something on the phone. An item with the same id replaces the one that was still waiting.
     */
    keep({ id, body, ...item }) {
        const stamp = body.client_mutation_id ?? `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
        const added = { ...item, id: id ?? stamp, stamp, savedAt: Date.now(), body: { ...body, client_mutation_id: stamp } };
        this.#update((items) => [...items.filter((other) => other.id !== added.id), added]);

        return added;
    }

    /**
     * Keep something on the phone and send it now. The answer tells the page whether it was saved, waits or was refused.
     */
    async add(item) {
        const added = this.keep(item);
        const answer = await this.#deliver(added);

        // The page that asked shows the reason itself
        if (answer.isRefused && this.#has(added)) {
            this.remove(added.id);
        }

        return answer;
    }

    /**
     * The same, for a change that the server may ask about first, such as a day off with riders booked on it.
     * With isDeclined nothing was saved, because the person said no.
     */
    async addOrAsk(item, agrees = (question) => confirm(question)) {
        const answer = await this.add(item);

        if (!answer.data?.needs_confirmation) {
            return answer;
        }

        return agrees(answer.problem)
            ? this.add({ ...item, body: { ...item.body, confirmed: true } })
            : { ...answer, isDeclined: true };
    }

    remove(id) {
        this.#update((items) => items.filter((item) => item.id !== id));
    }

    /**
     * Send something that was refused once more. It stays here if the answer is the same.
     */
    async sendAgain(id) {
        this.#update((items) => items.map((item) => (item.id === id ? { ...item, isRefused: false, problem: null } : item)));
        await this.send();
    }

    /**
     * Try everything that still waits, one after the other.
     */
    async send() {
        if (this.isSending) {
            return;
        }

        this.isSending = true;
        this.load();

        for (const item of [...this.items]) {
            if (item.isRefused || this.onTheirWay.has(item.stamp) || !this.#has(item)) {
                continue;
            }

            const answer = await this.#deliver(item);

            // The rest would meet the same problem
            if (answer.status === 0 || answer.isSignedOut) {
                this.#update((items) => items.map((other) => (other.isRefused ? other : { ...other, problem: answer.problem })));
                break;
            }
        }

        this.isSending = false;
    }

    async #deliver(item) {
        this.onTheirWay.add(item.stamp);
        const answer = await this.post(item.url, item.body);
        this.onTheirWay.delete(item.stamp);

        if (answer.ok) {
            this.#update((items) => items.filter((other) => other.stamp !== item.stamp));
            this.dispatchEvent(new CustomEvent('sent', { detail: { item, data: answer.data } }));
        } else {
            this.#update((items) => items.map((other) => (other.stamp === item.stamp
                ? { ...other, problem: answer.problem, isRefused: answer.isRefused }
                : other)));
        }

        return answer;
    }

    #has(item) {
        return this.find(item.id)?.stamp === item.stamp;
    }

    #update(change) {
        this.load();
        this.items = change(this.items);

        try {
            this.storage.setItem(KEY, JSON.stringify(this.items));
        } catch {
            this.isStored = false;
        }

        this.dispatchEvent(new Event('change'));
    }
}
