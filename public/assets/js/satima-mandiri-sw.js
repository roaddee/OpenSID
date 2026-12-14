/*
 * Isi service worker Layanan Mandiri edisi Satima. Disajikan lewat /layanan-mandiri/sw.js
 * (controller fmandiri/Pwa) yang menambahkan konstanta SATIMA di atas berkas ini.
 *
 * Prinsip:
 * - Halaman warga (berisi data pribadi) TIDAK disimpan di cache; bila tanpa sinyal, tampil halaman luring.
 * - Aset statis (CSS, JS, huruf, gambar di /assets/) memakai stale-while-revalidate agar cepat di HP.
 * - Permintaan selain GET (kirim formulir, unggah) tidak disentuh.
 */
/* global SATIMA */

const CACHE_ASET = SATIMA.versi + '-aset';
const CACHE_INTI = SATIMA.versi + '-inti';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_INTI)
            .then((cache) => Promise.all(SATIMA.prefetch.map((url) => cache.add(new Request(url, { cache: 'reload' })).catch(() => null))))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((kunci) => Promise.all(kunci.filter((k) => k.startsWith('satima-mandiri-') && ![CACHE_ASET, CACHE_INTI].includes(k)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

function asetStatis(url) {
    return url.pathname.startsWith(SATIMA.aset) || url.pathname.includes('/layanan-mandiri/ikon-aplikasi/');
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(CACHE_ASET);
    const simpanan = await cache.match(request);
    const jaringan = fetch(request)
        .then((respons) => {
            if (respons && respons.ok && respons.type === 'basic') {
                cache.put(request, respons.clone());
            }
            return respons;
        })
        .catch(() => simpanan);

    return simpanan || jaringan;
}

async function halaman(request) {
    try {
        return await fetch(request);
    } catch (galat) {
        const luring = await caches.match(SATIMA.luring, { ignoreSearch: true });
        return luring || new Response('<h1>Tidak ada koneksi internet</h1>', { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(halaman(request));
        return;
    }

    if (asetStatis(url)) {
        event.respondWith(staleWhileRevalidate(request));
    }
});

self.addEventListener('message', (event) => {
    if (event.data === 'lewati-tunggu') {
        self.skipWaiting();
    }
    // Saat warga keluar: bersihkan cache aset juga (perangkat bersama)
    if (event.data === 'bersihkan') {
        caches.keys().then((kunci) => kunci.filter((k) => k.startsWith('satima-mandiri-')).forEach((k) => caches.delete(k)));
    }
});
