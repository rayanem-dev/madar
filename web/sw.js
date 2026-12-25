/* Réseau d'abord ; la copie locale ne sert que sans réseau (mode terrain). Les appels à l'API ne sont jamais mis en cache. */
const CACHE = 'madar-2026.12.25.1';
const FICHIERS = ['./', 'index.html', 'style.css', 'basdepage.js', 'boutoninstaller.js', 'naim.js', 'themedynamique.js', 'themedynamique.css', 'i18n.js', 'aide.js', 'terrain.js', 'app.js', 'manifest.json', 'version.json', 'nouveautes.json', 'icon-192.png'];
self.addEventListener('install', (e) => e.waitUntil(caches.open(CACHE).then((c) => c.addAll(FICHIERS.map((f) => new Request(f, { cache: 'reload' })))).then(() => self.skipWaiting())));
self.addEventListener('activate', (e) => e.waitUntil(caches.keys()
  .then((noms) => Promise.all(noms.filter((n) => n.startsWith('madar-') && n !== CACHE).map((n) => caches.delete(n))))
  .then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || u.pathname.endsWith('.php')) return;
  e.respondWith(fetch(e.request, { cache: 'no-cache' }).then((r) => {
    if (r.ok) { const copie = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, copie)); }
    return r;
  }).catch(() => caches.match(e.request, { ignoreSearch: true }).then((r) => r || Response.error())));
});
