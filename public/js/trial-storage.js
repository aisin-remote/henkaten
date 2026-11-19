const version=new URL(import.meta.url).searchParams.get('v') || '1';
const {seedTrial,reduceTrial,validateSnapshot}=await import('./trial-model.js?v='+version);

export async function openTrialStore(accountId) {
    if (!globalThis.indexedDB) throw new Error('Browser ini tidak mendukung penyimpanan trial. Gunakan Chrome, Edge, atau Firefox dengan penyimpanan situs diizinkan.');
    const request = indexedDB.open(`henkaten-trial-${accountId}`, 1);
    const db = await new Promise((resolve, reject) => {
        request.onupgradeneeded = () => request.result.createObjectStore('local');
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        request.onblocked = () => reject(new Error('Tutup tab trial lain, lalu muat ulang halaman.'));
    });
    db.onversionchange = () => db.close();
    const channel = globalThis.BroadcastChannel ? new BroadcastChannel(`henkaten-trial-${accountId}`) : null;
    const listeners = new Set();
    const transact = (transform, write = true) => new Promise((resolve, reject) => {
        const tx = db.transaction('local', write ? 'readwrite' : 'readonly');
        const store = tx.objectStore('local');
        const read = store.get('state');
        let result, failure;
        read.onsuccess = () => {
            try {
                result = transform(read.result);
                if (write) store.put(result, 'state');
            } catch (error) { failure = error; tx.abort(); }
        };
        tx.oncomplete = () => resolve(result);
        tx.onabort = tx.onerror = () => reject(failure || tx.error || new Error('Penyimpanan browser penuh atau tidak diizinkan. Perubahan belum tersimpan.'));
    });
    const announce = () => { for (const listener of listeners) listener(); };
    if (channel) channel.onmessage = announce;
    return {
        async read() { return transact(current => validateSnapshot(current ?? seedTrial())); },
        async change(action, payload) {
            const result = await transact(current => reduceTrial(current ?? seedTrial(), action, payload));
            channel?.postMessage('updated');
            return result;
        },
        async reset() {
            const result = await transact(() => seedTrial());
            channel?.postMessage('updated');
            return result;
        },
        subscribe(listener) { listeners.add(listener); return () => listeners.delete(listener); },
        close() { db.close(); channel?.close(); },
    };
}
