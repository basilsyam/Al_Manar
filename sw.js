const CACHE_NAME = "almanar-pwa-v3";
const PARTIAL_CACHE = "almanar-partials-v3";
const MEDIA_CACHE = "almanar-media-v1";
const ADMIN_CACHE = "almanar-admin-v1";
const ALLOWED_CACHES = [CACHE_NAME, PARTIAL_CACHE, MEDIA_CACHE];

const APP_SHELL = [
    "/",
    "/scholarships",
    "/about",
    "/offline",
    "/assets/css/style.css",
    "/assets/css/card.css",
    "/assets/css/select.css",
    "/assets/css/admin.css",
    "/assets/fonts/cairo.css",
    "/assets/fonts/cairo-400.ttf",
    "/assets/fonts/cairo-700.ttf",
    "/assets/fonts/cairo-800.ttf",
    "/assets/fonts/heritage.css",
    "/assets/fonts/amiri-arabic-400.woff2",
    "/assets/fonts/amiri-arabic-700.woff2",
    "/assets/fonts/el-messiri-arabic-500.woff2",
    "/assets/fonts/el-messiri-arabic-600.woff2",
    "/assets/fonts/el-messiri-arabic-700.woff2",
    "/assets/js/almanar-select.js",
    "/assets/js/main.js",
    "/assets/js/admin.js",
    "/assets/images/almanar-logo-128.webp",
    "/assets/images/icon-192.png",
    "/assets/images/land-768.webp"
];

const IDB_NAME = "almanar_admin_offline";
const IDB_VERSION = 1;
const QUEUE_STORE = "sync_queue";

const openQueueDb = () => new Promise((resolve, reject) => {
    const req = indexedDB.open(IDB_NAME, IDB_VERSION);
    req.onupgradeneeded = () => {
        const db = req.result;
        if (!db.objectStoreNames.contains(QUEUE_STORE)) {
            db.createObjectStore(QUEUE_STORE, { keyPath: "id", autoIncrement: true });
        }
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
});

const withStore = async (mode, fn) => {
    const db = await openQueueDb();
    try {
        return await new Promise((resolve, reject) => {
            const tx = db.transaction(QUEUE_STORE, mode);
            const store = tx.objectStore(QUEUE_STORE);
            const out = fn(store, tx);
            tx.oncomplete = () => resolve(out && out.result !== undefined ? out.result : out);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
        });
    } finally {
        db.close();
    }
};

const getAllQueueItems = () => withStore("readonly", (store) => store.getAll());

const claimItemForSync = async (id) => {
    const db = await openQueueDb();
    try {
        return await new Promise((resolve, reject) => {
            const tx = db.transaction(QUEUE_STORE, "readwrite");
            const store = tx.objectStore(QUEUE_STORE);
            const req = store.get(id);
            let claimed = null;
            req.onsuccess = () => {
                const item = req.result;
                const stale = !item?.syncingAt || (Date.now() - item.syncingAt) > 60000;
                if (item && (item.status === "pending" || (item.status === "syncing" && stale))) {
                    if (!item.fields.some((pair) => pair[0] === "request_key") && !/\/edit\/?$/.test(new URL(item.actionUrl, self.location.origin).pathname)) {
                        const bytes = crypto.getRandomValues(new Uint8Array(16));
                        item.fields.push(["request_key", Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("")]);
                    }
                    item.status = "syncing";
                    item.syncingAt = Date.now();
                    store.put(item);
                    claimed = item;
                }
            };
            tx.oncomplete = () => resolve(claimed);
            tx.onerror = () => reject(tx.error);
        });
    } finally {
        db.close();
    }
};

const markQueueItem = (id, status, errorMessage = "") => withStore("readwrite", (store) => {
    const req = store.get(id);
    req.onsuccess = () => {
        const item = req.result;
        if (item) {
            item.status = status;
            item.errorMessage = errorMessage;
            item.syncingAt = null;
            store.put(item);
        }
    };
});

const removeQueueItem = (id) => withStore("readwrite", (store) => store.delete(id));

const extractCsrfFromHtml = (html) => {
    const m = /<input[^>]+name=["']csrf["'][^>]+value=["']([^"']+)["']/i.exec(html)
        || /<input[^>]+value=["']([^"']+)["'][^>]+name=["']csrf["']/i.exec(html);
    return m ? m[1] : "";
};

const extractAlertFromHtml = (html) => {
    const m = /<div[^>]*class=["'][^"']*admin-alert[^"']*["'][^>]*>([\s\S]*?)<\/div>/i.exec(html);
    if (!m) {
        return "";
    }
    return m[1].replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
};

const drainAdminSyncQueue = async () => {
    const items = await getAllQueueItems();
    const pending = items.filter((it) => it && (it.status === "pending" || it.status === "syncing"));
    if (pending.length === 0) {
        return;
    }

    const scopePath = new URL(self.registration.scope).pathname.replace(/\/+$/, "");
    const createUrl = `${scopePath}/manage/scholarships/create`;
    let syncedCount = 0;

    for (const entry of pending) {
        const item = await claimItemForSync(entry.id);
        if (!item) {
            continue;
        }
        try {
            const tokenRes = await fetch(createUrl, {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
            });
            if (tokenRes.redirected && tokenRes.url.includes("/manage/login")) {
                await markQueueItem(item.id, "pending");
                break;
            }
            if (!tokenRes.ok) {
                await markQueueItem(item.id, "pending");
                continue;
            }
            const csrf = extractCsrfFromHtml(await tokenRes.text());
            if (!csrf) {
                await markQueueItem(item.id, "pending");
                continue;
            }

            const body = new FormData();
            body.set("csrf", csrf);
            for (const pair of (item.fields || [])) {
                if (Array.isArray(pair) && pair.length >= 2) {
                    body.append(pair[0], pair[1]);
                }
            }
            if (item.submitAction) {
                body.set("submit_action", item.submitAction);
            }
            if (item.image && item.image.blob) {
                body.append("image", item.image.blob, item.image.name || "scholarship.webp");
            }

            const postRes = await fetch(item.actionUrl, {
                method: "POST",
                body,
                credentials: "same-origin",
            });
            if (postRes.redirected && postRes.url.includes("/manage/login")) {
                await markQueueItem(item.id, "pending");
                break;
            }
            if (postRes.redirected && postRes.url.includes("/manage/dashboard")) {
                await removeQueueItem(item.id);
                syncedCount += 1;
                continue;
            }
            const html = await postRes.text();
            if (postRes.status === 403 || postRes.status >= 500) {
                await markQueueItem(item.id, "pending");
                continue;
            }
            const alertText = extractAlertFromHtml(html) || "تعذّر قبول البيانات من الخادم، راجعها وحاول مرة ثانية.";
            await markQueueItem(item.id, "failed", alertText);
        } catch (_) {
            await markQueueItem(item.id, "pending");
        }
    }

    if (syncedCount > 0) {
        const allClients = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
        for (const client of allClients) {
            client.postMessage({ type: "almanar-sync-complete", count: syncedCount });
        }
    }
};

self.addEventListener("install", (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(async (cache) => {
                for (const path of APP_SHELL) {
                    const url = new URL(path.slice(1), self.registration.scope);
                    try {
                        const response = await fetch(url);
                        if (response.ok) await cache.put(url, response);
                    } catch {
                        // Continue caching available resources when one is offline.
                    }
                }
            })
            .then(() => self.skipWaiting())
    );
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => !ALLOWED_CACHES.includes(key)).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener("sync", (event) => {
    if (event.tag === "almanar-sync-queue") {
        event.waitUntil(drainAdminSyncQueue());
    }
});

self.addEventListener("message", (event) => {
    if (event.data && event.data.type === "almanar-clear-admin-cache") {
        event.waitUntil(caches.delete(ADMIN_CACHE));
    }
});

const getScopePath = () => new URL(self.registration.scope).pathname.replace(/\/+$/, "");

const toRelPath = (pathname) => {
    const scopePath = getScopePath();
    if (scopePath && pathname.startsWith(scopePath)) {
        return pathname.slice(scopePath.length) || "/";
    }
    return pathname;
};

const isCacheableAdminPath = (relPath) => (
    /^\/manage\/dashboard\/?$/.test(relPath)
    || /^\/manage\/scholarships\/create\/?$/.test(relPath)
    || /^\/manage\/scholarships\/[1-9][0-9]*\/edit\/?$/.test(relPath)
);

const isNeverCachedAdminPath = (relPath) => (
    relPath.startsWith("/manage/login")
    || relPath.startsWith("/manage/logout")
    || relPath === "/manage"
    || relPath === "/manage/"
    || relPath.endsWith("/admin-entry.php")
);

self.addEventListener("fetch", (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    const scopePath = getScopePath();
    const relPath = toRelPath(url.pathname);

    if (request.method === "POST" && relPath.startsWith("/manage/logout")) {
        event.waitUntil(caches.delete(ADMIN_CACHE));
        return;
    }

    if (request.method !== "GET") {
        return;
    }

    if (isNeverCachedAdminPath(relPath)) {
        return;
    }

    if (isCacheableAdminPath(relPath) && request.mode === "navigate") {
        event.respondWith((async () => {
            try {
                return await fetch(request);
            } catch (_) {
                return (await caches.match(`${scopePath}/offline`)) || Response.error();
            }
        })());
        return;
    }

    if (relPath.startsWith("/manage")) {
        return;
    }

    if (request.headers.get("X-Requested-With") === "almanar-results") {
        event.respondWith((async () => {
            const partialCache = await caches.open(PARTIAL_CACHE);
            try {
                const response = await fetch(request);
                if (response && response.ok) {
                    partialCache.put(request, response.clone());
                }
                return response;
            } catch (_) {
                const cached = await partialCache.match(request);
                return cached || new Response("", { status: 503, statusText: "Offline" });
            }
        })());
        return;
    }

    if (request.mode === "navigate") {
        event.respondWith((async () => {
            try {
                const response = await fetch(request);
                if (response && response.ok && !request.headers.get("X-Requested-With")) {
                    const pageCache = await caches.open(CACHE_NAME);
                    pageCache.put(request, response.clone());
                    if (relPath === "/" || relPath === "/scholarships" || relPath === "/about") {
                        pageCache.put(url.pathname, response.clone());
                    }
                }
                return response;
            } catch (_) {
                const pageCache = await caches.open(CACHE_NAME);
                const exact = (await pageCache.match(request)) || (await pageCache.match(url.pathname));
                if (exact) {
                    return exact;
                }
                if (/^\/scholarships?\/[1-9][0-9]*\/?$/.test(relPath)) {
                    return (await pageCache.match(`${scopePath}/offline`)) || (await pageCache.match(`${scopePath}/`));
                }
                return (
                    (await pageCache.match(`${scopePath}/scholarships`))
                    || (await pageCache.match(`${scopePath}/`))
                    || (await pageCache.match(`${scopePath}/offline`))
                );
            }
        })());
        return;
    }

    if (relPath.startsWith("/uploads/scholarships/") ||
        (relPath === "/index.php" && request.destination === "image" && url.searchParams.has("scholarship_image"))) {
        event.respondWith((async () => {
            const mediaCache = await caches.open(MEDIA_CACHE);
            const cached = await mediaCache.match(request);
            if (cached) return cached;
            const networkPromise = fetch(request)
                .then((response) => {
                    if (response && response.ok && response.headers.get("Content-Type")?.startsWith("image/")) {
                        mediaCache.put(request, response.clone());
                    }
                    return response;
                })
                .catch(() => cached);
            return networkPromise;
        })());
        return;
    }

    if (/\.(?:css|js)$/i.test(url.pathname)) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);
            try {
                const response = await fetch(request);
                if (response && response.ok) {
                    cache.put(request, response.clone());
                }
                return response;
            } catch (_) {
                return (await cache.match(request)) || new Response("", { status: 503 });
            }
        })());
        return;
    }

    if (/\.(?:ttf|woff2|webp|png|jpe?g|webmanifest)$/i.test(url.pathname)) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);
            const cached = await cache.match(request);

            const networkPromise = fetch(request)
                .then((response) => {
                    if (response && response.ok) {
                        cache.put(request, response.clone());
                    }
                    return response;
                })
                .catch(() => cached);
            return cached || networkPromise;
        })());
    }
});
