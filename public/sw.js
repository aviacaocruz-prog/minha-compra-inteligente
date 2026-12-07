/*
 * Service worker do Minha Compra Inteligente.
 * - Arquivos estáticos (CSS, JS, ícones): cache primeiro, atualizando em segundo plano.
 * - Páginas: sempre da rede (dados da família mudam o tempo todo); sem conexão, mostra /offline.
 * Ao mudar este arquivo, aumente a VERSAO para limpar caches antigos.
 */
const VERSAO = 'mci-v2';
const OFFLINE = '/offline';
const PRECACHE = [OFFLINE, '/icons/icon.svg', '/icons/icon-192.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSAO).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((nomes) => Promise.all(nomes.filter((n) => n !== VERSAO).map((n) => caches.delete(n))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(
            caches.open(VERSAO).then(async (cache) => {
                const emCache = await cache.match(req);
                const daRede = fetch(req).then((res) => {
                    if (res.ok) cache.put(req, res.clone());
                    return res;
                }).catch(() => emCache);
                return emCache || daRede;
            })
        );
    }
});
