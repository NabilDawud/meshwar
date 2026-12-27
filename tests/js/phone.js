import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const ORIGIN = 'https://meshwar.test';

const absolute = (address) => new URL(address, ORIGIN).href;

/** A request as sw.js sees it. Node's own Request can't be a page visit. */
class PhoneRequest {
    constructor(address, { method = 'GET', mode = 'cors', credentials = 'same-origin' } = {}) {
        Object.assign(this, { url: absolute(address), method, mode, credentials });
    }
}

/** What the browser's own Cache does, as far as sw.js uses it: the file saved last is last in the list. */
class PhoneCache {
    files = new Map();

    constructor(network) {
        this.network = network;
    }

    address = (request) => absolute(request.url ?? request);

    async put(request, response) {
        this.files.delete(this.address(request));
        this.files.set(this.address(request), { body: await response.arrayBuffer(), headers: [...response.headers] });
    }

    async add(request) {
        const response = await this.network(request);
        if (!response.ok) throw new TypeError('Request failed');
        await this.put(request, response);
    }

    async match(request) {
        const file = this.files.get(this.address(request));

        return file && new Response(file.body, { headers: file.headers });
    }

    async keys() {
        return [...this.files.keys()].map((address) => new PhoneRequest(address));
    }

    async delete(request) {
        return this.files.delete(this.address(request));
    }
}

/**
 * A phone that runs the real sw.js. `site` holds what the server answers at each address; an address that is not in it
 * can't be reached.
 */
export class Phone {
    caches = new Map();
    requests = [];
    windows = [];
    opened = [];
    focused = [];
    shown = [];
    now = Date.parse('2027-01-02T09:00:00Z');

    constructor(site) {
        this.site = site;
    }

    fetch = async (request) => {
        const url = absolute(request.url ?? request);
        this.requests.push({ url, credentials: request.credentials });
        const answer = this.site[url.replace(ORIGIN, '')];
        if (answer === undefined) throw new TypeError('Failed to fetch');

        return answer instanceof Response ? answer.clone() : new Response(answer);
    };

    open = (name) => {
        if (!this.caches.has(name)) this.caches.set(name, new PhoneCache(this.fetch));

        return this.caches.get(name);
    };

    /** What happens when a page names a version of sw.js that this phone doesn't have yet. */
    async install(version) {
        const phone = this;
        const listeners = {};
        const worker = {
            location: new URL(`${ORIGIN}/sw.js?v=${version}`),
            addEventListener: (name, listener) => { listeners[name] = listener; },
            skipWaiting: async () => {},
            registration: { showNotification: async (title, options) => phone.shown.push([title, { ...options }]) },
            clients: {
                claim: async () => {},
                matchAll: async () => phone.windows.map((address) => ({ url: absolute(address), focus: async () => phone.focused.push(address) })),
                openWindow: async (address) => phone.opened.push(address.replace(ORIGIN, '')),
            },
        };

        vm.runInNewContext(readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8'), {
            self: worker,
            caches: {
                open: async (name) => phone.open(name),
                keys: async () => [...phone.caches.keys()],
                delete: async (name) => phone.caches.delete(name),
                match: async (request) => {
                    for (const cache of phone.caches.values()) {
                        const saved = await cache.match(request);
                        if (saved) return saved;
                    }
                },
            },
            fetch: this.fetch,
            Request: PhoneRequest,
            Response,
            URL,
            Date: { now: () => phone.now },
        });

        await this.happen(listeners.install);
        await this.happen(listeners.activate);
        this.listeners = listeners;
    }

    async happen(listener, event = {}) {
        const work = [];
        listener?.({ ...event, waitUntil: (promise) => work.push(promise) });
        await Promise.all(work);
    }

    /** The answer a page gets, after sw.js has finished everything it does with it. Undefined: sw.js leaves it alone. */
    async ask(address, options) {
        let answer;
        const work = [];
        this.listeners.fetch({
            request: new PhoneRequest(address, options),
            respondWith: (promise) => { answer = promise; },
            waitUntil: (promise) => work.push(promise),
        });
        const response = await answer;
        await Promise.all(work);

        return response;
    }

    visit = (address, options) => this.ask(address, { mode: 'navigate', ...options });

    saved = (cache) => [...this.open(cache).files.keys()].map((address) => address.replace(ORIGIN, ''));

    timesAsked = (address) => this.requests.filter(({ url }) => url === absolute(address)).length;
}
