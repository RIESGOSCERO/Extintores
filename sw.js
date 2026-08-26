// ============================================================
// RIESGOS CERO — Service Worker
// ============================================================
// Cachea la "cáscara" de la app (HTML, CSS, JS propios) para que
// cargue aunque el técnico esté en un sótano o bodega sin señal.
// Los llamados a /api/ SIEMPRE van a la red — nunca se cachean,
// porque son datos vivos (inventario, guardar inspección, etc.).
// Si el técnico pierde señal a media inspección, la app sigue abierta
// y visible; el guardado en sí necesita conexión (ya lo avisa la app
// con su propio mensaje de error si falla).
// ============================================================

// v7: landing con mockups del producto y calculadora "Arma tu Plan"
// por módulo — subir la versión fuerza a descartar la copia vieja.
const CACHE_NAME = 'riesgoscero-v7';

// Archivos propios (mismo origen) que sabemos que existen siempre —
// seguros de precachear con addAll sin que falle la instalación.
const ARCHIVOS_CASCARA = [
  './',
  './index.html',
  './app.html',
  './app_tecnico.html',
  './manifest.json',
  './assets/css/estilos.css',
  './assets/js/app.js',
  './assets/img/icon-512.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(ARCHIVOS_CASCARA))
      .catch(() => {}) // si algún archivo no existe todavía, no tronamos la instalación
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((nombres) =>
      Promise.all(
        nombres
          .filter((nombre) => nombre !== CACHE_NAME)
          .map((nombre) => caches.delete(nombre))
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  // Nunca cachear llamadas a la API (datos vivos) ni nada que no sea GET.
  if (event.request.method !== 'GET' || url.pathname.includes('/api/')) {
    return;
  }

  // Para todo lo demás (páginas, CSS, JS propio, e incluso las
  // librerías de CDN como Tailwind/Phosphor/html5-qrcode): "network
  // falling back to cache" — si hay señal, siempre trae la versión
  // más nueva y la deja guardada; si no hay señal, usa lo último que
  // sí se pudo descargar.
  event.respondWith(
    fetch(event.request)
      .then((respuesta) => {
        if (respuesta && respuesta.status === 200) {
          const copia = respuesta.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copia));
        }
        return respuesta;
      })
      .catch(() => caches.match(event.request))
  );
});
