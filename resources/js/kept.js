/**
 * What this device keeps for the next time, also for when there is no Internet: the last answers of the server («answers»)
 * and sales that were not sent yet («sales»). Where a browser refuses, nothing is kept and everything comes from the server.
 */
let opened;
function open() {
    opened ??= new Promise((resolve, reject) => {
        const ask = indexedDB.open('muoy-pos', 1);
        ask.onupgradeneeded = () => {
            ask.result.createObjectStore('answers');
            ask.result.createObjectStore('sales', { keyPath: 'key' });
        };
        ask.onsuccess = () => resolve(ask.result);
        ask.onerror = () => reject(ask.error);
    });
    opened.catch(() => { opened = null; });
    return opened;
}

async function use(store, mode, act) {
    const db = await open();
    return new Promise((resolve, reject) => {
        // strict: a sale is on the disk before the till says that it is done
        const work = db.transaction(store, mode, { durability: store === 'sales' ? 'strict' : 'relaxed' });
        const ask = act(work.objectStore(store));
        work.oncomplete = () => resolve(ask.result);
        work.onerror = work.onabort = () => reject(work.error ?? new Error('not kept'));
    });
}

// Plain copies: what Vue watches cannot be stored.
const plain = (value) => JSON.parse(JSON.stringify(value));

export const recall = (key) => use('answers', 'readonly', (s) => s.get(key)).catch(() => undefined);
export const remember = (key, value) => use('answers', 'readwrite', (s) => s.put(plain(value), key)).catch(() => {});
export const forgetAnswers = () => use('answers', 'readwrite', (s) => s.clear()).catch(() => {});

export const keptSales = () => use('sales', 'readonly', (s) => s.getAll());
export const keepSale = (row) => use('sales', 'readwrite', (s) => s.put(plain(row)));
export const dropSale = (key) => use('sales', 'readwrite', (s) => s.delete(key));
