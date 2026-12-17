// What the app keeps on the device (F7): the queue of actions not sent yet, and the last catalogue and cash
// session for working offline. IndexedDB "umucyo_offline". An upgrade must keep the queue: raise VERSION and
// add a step in onupgradeneeded, never delete the store.
const NAME = 'umucyo_offline';
const VERSION = 1;
let opening = null;

function open() {
    opening ??= new Promise((resolve, reject) => {
        const request = indexedDB.open(NAME, VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains('queue')) db.createObjectStore('queue', { keyPath: 'seq', autoIncrement: true }).createIndex('clientId', 'clientId', { unique: true });
            if (!db.objectStoreNames.contains('saved')) db.createObjectStore('saved');
        };
        request.onsuccess = () => {
            request.result.onversionchange = () => { request.result.close(); opening = null; };
            resolve(request.result);
        };
        request.onerror = () => { opening = null; reject(request.error); };
    });
    return opening;
}

/** Run one request in its own transaction; resolves after the transaction is on disk. */
async function run(store, mode, work) {
    const db = await open();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(store, mode, { durability: 'strict' });
        const request = work(tx.objectStore(store));
        tx.oncomplete = () => resolve(request.result);
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
    });
}

export const queue = {
    all: () => run('queue', 'readonly', (s) => s.getAll()),
    add: (item) => run('queue', 'readwrite', (s) => s.add(item)),
    put: (item) => run('queue', 'readwrite', (s) => s.put(item)),
    remove: (seq) => run('queue', 'readwrite', (s) => s.delete(seq)),
};

export const saved = {
    get: (key) => run('saved', 'readonly', (s) => s.get(key)),
    set: (key, value) => run('saved', 'readwrite', (s) => s.put(value, key)),
    clear: () => run('saved', 'readwrite', (s) => s.clear()),
};
