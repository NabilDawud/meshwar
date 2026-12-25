import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const HOME = '<link href="https://meshwar.test/build/assets/app-1a.css"><script src="https://meshwar.test/build/assets/app-2b.js"></script>';

/** Runs the real sw.js as a phone does when it installs a new version. */
async function install({ missing = [] } = {}) {
    const saved = new Map();
    const cache = {
        put: async (address, response) => saved.set(address, response),
        add: async (address) => {
            if (missing.includes(address)) throw new TypeError('Failed to fetch');
            saved.set(address, new Response('file'));
        },
        addAll: async (addresses) => Promise.all(addresses.map((address) => cache.add(address))),
    };
    const listeners = {};
    const requests = [];
    const worker = {
        location: new URL('https://meshwar.test/sw.js'),
        addEventListener: (name, listener) => { listeners[name] = listener; },
        skipWaiting: async () => {},
        clients: { claim: async () => {} },
    };

    vm.runInNewContext(readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8'), {
        self: worker,
        caches: { open: async () => cache, keys: async () => [], match: async (address) => saved.get(address) },
        fetch: async (request) => {
            requests.push(request);

            return new Response(HOME);
        },
        Request: class {
            constructor(address, options) {
                Object.assign(this, { address, ...options });
            }
        },
        Response,
        URL,
        console,
    });

    let work;
    listeners.install({ waitUntil: (promise) => { work = promise; } });
    await work;

    return { saved, requests };
}

test('the offline home page is saved together with its styles and scripts', async () => {
    const { saved } = await install();

    assert.ok(saved.has('/'));
    assert.ok(saved.has('/build/assets/app-1a.css'));
    assert.ok(saved.has('/build/assets/app-2b.js'));
});

test('the offline home page is asked for as a guest, so it never holds a name', async () => {
    const { requests } = await install();

    assert.deepEqual(requests.map(({ address, credentials }) => [address, credentials]), [['/', 'omit']]);
});

test('a new version is not installed when a style could not be saved, so the old offline page stays', async () => {
    await assert.rejects(install({ missing: ['/build/assets/app-1a.css'] }));
});
