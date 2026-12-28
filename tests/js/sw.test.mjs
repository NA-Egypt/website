// Behaviour of public/sw.js, run with fake caches and network.
// Runs on its own (node --test tests/js) and from ServiceWorkerCachingTest.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { beforeEach, test } from 'node:test';
import vm from 'node:vm';

const ORIGIN = 'https://site.test';
const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');

let listeners, stores, network, online, signedIn;

const key = (req) => (typeof req === 'string' ? new URL(req, ORIGIN).href : req.url);

function openStore(name) {
    if (!stores.has(name)) stores.set(name, new Map());
    const store = stores.get(name);
    return {
        put: async (req, res) => void store.set(key(req), res),
        addAll: async () => {},
    };
}

beforeEach(() => {
    listeners = {};
    stores = new Map();
    network = () => new Response('fresh');
    online = true;
    signedIn = false;

    const caches = {
        open: async (name) => openStore(name),
        keys: async () => [...stores.keys()],
        delete: async (name) => stores.delete(name),
        match: async (req) => {
            for (const store of stores.values()) {
                if (store.has(key(req))) return store.get(key(req)).clone();
            }
        },
    };
    const self = {
        location: { origin: ORIGIN },
        addEventListener: (type, fn) => (listeners[type] = fn),
        skipWaiting() {},
        clients: { claim: async () => {} },
    };
    const fetch = async (req, options = {}) => {
        if (!online) throw new TypeError('offline');
        const url = typeof req === 'string' ? req : req.url;
        const asVisitor = !signedIn || options.credentials === 'omit';
        const response = network(req, asVisitor);
        Object.defineProperty(response, 'url', { value: url });
        // As MarkGuestPages does; the API marks nothing
        if (asVisitor && !new URL(url).pathname.startsWith('/api/v1/')) response.headers.set('X-Guest-Page', '1');
        const clone = response.clone.bind(response);
        response.clone = () => Object.defineProperty(clone(), 'url', { value: url });
        return response;
    };
    vm.runInNewContext(source, { self, caches, fetch, URL, Response, console });
});

/** Returns the worker's answer, or undefined when it leaves the request to the browser. */
async function request(path, { mode = 'cors', method = 'GET' } = {}) {
    let answer;
    const pending = [];
    listeners.fetch({
        request: { url: ORIGIN + path, mode, method },
        respondWith: (p) => (answer = p),
        waitUntil: (p) => pending.push(p),
    });
    const response = answer && (await answer);
    await Promise.all(pending);
    return response;
}

const page = (path) => request(path, { mode: 'navigate' });
const saved = () => [...stores.values()].flatMap((s) => [...s.keys()]).map((u) => u.replace(ORIGIN, ''));

const PUBLIC_DATA = ['/en/web-calendar-events?start=1&end=2', '/api/service-bodies/map-data', '/api/v1/jft?date=2026-12-28'];

test('public data is fresh online and still there offline', async () => {
    for (const path of PUBLIC_DATA) {
        network = () => new Response('old');
        assert.equal(await (await request(path)).text(), 'old');
        network = () => new Response('new');
        assert.equal(await (await request(path)).text(), 'new', path);
        online = false;
        assert.equal(await (await request(path)).text(), 'new', path);
        online = true;
    }
});

test('signed-in data is left to the browser and never saved', async () => {
    for (const path of [
        '/en/users?page=1',
        '/ar/meeting?page=1',
        '/en/helpline/data?page=1',
        '/ar/whatsapp/inbox/3/messages',
        '/en/whatsapp/device/qr?device_id=1',
        '/store/live-state',
        '/forms/helpline',
        '/api/v1/me',
        '/en/web-calendar-events/preview',
    ]) {
        assert.equal(await request(path), undefined, path);
    }
    assert.deepEqual(saved(), []);
});

test('signed-in pages and downloads are never saved, and show the offline page offline', async () => {
    openStore('core').put('/offline.html', new Response('offline page'));
    for (const path of ['/en/dashboard', '/en/helpline', '/ar/store/reports/pdf', '/en/meeting', '/en/meetings/export-print/download']) {
        assert.equal(await (await page(path)).text(), 'fresh');
        online = false;
        assert.equal(await (await page(path)).text(), 'offline page', path);
        online = true;
    }
    assert.deepEqual(saved(), ['/offline.html']);
});

test('public pages open offline', async () => {
    for (const path of ['/en', '/ar/meetings?city=1', '/meetings', '/ar/events', '/en/events/12/2026-12-28', '/en/group/4/meetings']) {
        await page(path);
        online = false;
        assert.equal(await (await page(path)).text(), 'fresh', path);
        online = true;
    }
});

test('a signed-in person sees their own page, but only the visitor version is kept', async () => {
    signedIn = true;
    network = (req, asVisitor) => new Response(asVisitor ? 'visitor page' : 'page with my email');
    for (const path of ['/en/meetings', '/ar/events/12']) {
        assert.equal(await (await page(path)).text(), 'page with my email', path);
        online = false;
        assert.equal(await (await page(path)).text(), 'visitor page', path);
        online = true;
    }
    assert.equal(await (await request(PUBLIC_DATA[0])).text(), 'page with my email');
    online = false;
    assert.equal(await (await request(PUBLIC_DATA[0])).text(), 'visitor page');
});

test('nothing is kept when the server does not mark the page', async () => {
    signedIn = true;
    network = (req, asVisitor) => (asVisitor ? new Response('no', { status: 500 }) : new Response('page with my email'));
    assert.equal(await (await page('/en/meetings')).text(), 'page with my email');
    assert.deepEqual(saved(), []);
});

test('failed answers are passed on but not saved', async () => {
    network = () => new Response('no', { status: 500 });
    assert.equal((await page('/en/meetings')).status, 500);
    assert.equal((await request(PUBLIC_DATA[0])).status, 500);
    assert.deepEqual(saved(), []);
});

test('logging out clears saved pages; logging out a WhatsApp device does not', async () => {
    await page('/en/meetings');
    assert.equal(await request('/en/whatsapp/device/logout', { mode: 'navigate', method: 'POST' }), undefined);
    assert.deepEqual(saved(), ['/en/meetings']);
    assert.equal(await request('/en/logout', { mode: 'navigate', method: 'POST' }), undefined);
    assert.deepEqual(saved(), []);
});

test('updating deletes what earlier versions saved and keeps the static files', async () => {
    openStore('naegypt-v1.2-runtime').put('/en/helpline', new Response('private'));
    openStore('naegypt-v1.3-runtime').put('/en/meetings', new Response('page with my email'));
    openStore('naegypt-v1.2-core').put('/offline.html', new Response('offline page'));
    let done;
    listeners.activate({ waitUntil: (p) => (done = p) });
    await done;
    assert.deepEqual(saved(), ['/offline.html']);
});
