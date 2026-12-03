(() => {
    const basePath = (document.body?.dataset.basePath || "").replace(/\/+$/, "");
    const CATALOG_KEY = "almanar_offline_catalog_v1";

    const normalizeArabic = (value) => String(value || "")
        .replace(/[\u064B-\u065F\u0670\u0640]/g, "")
        .replace(/[أإآٱ]/g, "ا")
        .replace(/ى/g, "ي")
        .replace(/ة/g, "ه")
        .replace(/ؤ/g, "و")
        .replace(/ئ/g, "ي")
        .toLowerCase()
        .replace(/\s+/g, " ")
        .trim();

    const readCatalog = () => {
        try {
            const parsed = JSON.parse(localStorage.getItem(CATALOG_KEY) || "[]");
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    };

    const writeCatalog = (items) => {
        try {
            localStorage.setItem(CATALOG_KEY, JSON.stringify(items.slice(0, 150)));
        } catch (_) {
            // ignore storage quota errors
        }
    };

    const canonicalScholarshipPath = (rawUrl) => {
        try {
            const u = new URL(rawUrl, window.location.origin);
            return u.pathname;
        } catch (_) {
            return String(rawUrl || "");
        }
    };

    const mergeCatalogEntries = (incoming) => {
        if (!incoming.length) {
            return;
        }
        const map = new Map();
        for (const item of readCatalog()) {
            if (item && item.key) {
                map.set(item.key, item);
            }
        }
        for (const entry of incoming) {
            const prev = map.get(entry.key) || {};
            map.set(entry.key, {
                ...prev,
                ...entry,
                searchText: entry.searchText && entry.searchText.length >= (prev.searchText || "").length
                    ? entry.searchText
                    : (prev.searchText || entry.searchText || ""),
                savedAt: Date.now(),
            });
        }
        const merged = Array.from(map.values()).sort((a, b) => (b.savedAt || 0) - (a.savedAt || 0));
        writeCatalog(merged);
    };

    const collectCardsFromDom = (container) => {
        if (!container) {
            return;
        }
        const collected = [];
        for (const card of container.querySelectorAll(".scholarship-card")) {
            const link = card.querySelector(".card-btn[href]");
            const titleEl = card.querySelector(".card-title");
            if (!link || !titleEl) {
                continue;
            }
            const href = link.getAttribute("href") || "";
            const key = canonicalScholarshipPath(href);
            const title = titleEl.textContent.trim();
            const meta = card.querySelector(".card-meta")?.textContent.trim() || "";
            const fundings = Array.from(card.querySelectorAll(".funding-pill"))
                .map((p) => p.textContent.trim())
                .filter(Boolean);
            const deadlineEl = card.querySelector(".card-deadline");
            const deadlineText = deadlineEl?.textContent.trim() || "";
            const deadlineExpired = Boolean(deadlineEl?.classList.contains("is-expired"));
            const imgEl = card.querySelector(".card-media img");
            const imageSrc = imgEl ? imgEl.getAttribute("src") : "";
            const searchText = normalizeArabic([title, meta, card.dataset.specialties, fundings.join(" "), deadlineText].join(" "));
            collected.push({
                deadline: card.dataset.deadline || "",
                key,
                url: key,
                title,
                meta,
                fundings,
                deadlineText,
                deadlineExpired,
                imageSrc,
                searchText,
            });
        }
        mergeCatalogEntries(collected);
    };

    const collectDetailFromDom = () => {
        const detail = document.querySelector(".detail-card[data-share-url]");
        if (!detail) {
            return;
        }
        const title = detail.querySelector(".detail-head h1")?.textContent.trim() || "";
        if (!title) {
            return;
        }
        const key = canonicalScholarshipPath(detail.dataset.shareUrl || window.location.pathname);
        const provider = detail.querySelector(".detail-provider")?.textContent.trim() || "";
        const deadlineEl = detail.querySelector(".detail-deadline-text");
        const deadlineText = deadlineEl?.textContent.trim() || "";
        const deadlineExpired = Boolean(deadlineEl?.classList.contains("is-expired"));
        const pills = Array.from(detail.querySelectorAll(".detail-pill")).map((el) => el.textContent.trim()).filter(Boolean);
        const fundings = Array.from(detail.querySelectorAll(".detail-pill.is-funding")).map((el) => el.textContent.trim()).filter(Boolean);
        const bodyText = Array.from(detail.querySelectorAll(".detail-prose")).map((el) => el.textContent.trim()).join(" ");
        const imgEl = detail.querySelector(".detail-media img");
        const imageSrc = imgEl ? imgEl.getAttribute("src") : "";
        const searchText = normalizeArabic([title, provider, pills.join(" "), deadlineText, bodyText].join(" "));
        mergeCatalogEntries([{
            deadline: detail.dataset.deadline || "",
            key,
            url: key,
            title,
            meta: pills.filter((p) => !fundings.includes(p)).join(" · "),
            fundings,
            deadlineText,
            deadlineExpired,
            imageSrc,
            searchText,
        }]);
    };

    const buildCardElement = (item) => {
        const article = document.createElement("article");
        article.className = "scholarship-card";

        const media = document.createElement("div");
        media.className = "card-media";
        if (item.imageSrc) {
            const img = document.createElement("img");
            img.src = item.imageSrc;
            img.alt = item.title || "";
            img.loading = "lazy";
            media.appendChild(img);
        } else {
            const placeholder = document.createElement("div");
            placeholder.className = "card-placeholder";
            placeholder.setAttribute("aria-hidden", "true");
            const span = document.createElement("span");
            span.textContent = "المنار";
            placeholder.appendChild(span);
            media.appendChild(placeholder);
        }
        article.appendChild(media);

        const body = document.createElement("div");
        body.className = "card-body";
        if (item.meta) {
            const meta = document.createElement("p");
            meta.className = "card-meta";
            meta.textContent = item.meta;
            body.appendChild(meta);
        }

        const heading = document.createElement("h3");
        heading.className = "card-title";
        heading.textContent = item.title || "";
        body.appendChild(heading);

        if (Array.isArray(item.fundings) && item.fundings.length) {
            const badges = document.createElement("div");
            badges.className = "card-badges";
            for (const f of item.fundings) {
                const pill = document.createElement("span");
                pill.className = "funding-pill";
                pill.textContent = f;
                badges.appendChild(pill);
            }
            body.appendChild(badges);
        }

        if (item.deadlineText) {
            const deadline = document.createElement("p");
            deadline.className = `card-deadline${item.deadlineExpired ? " is-expired" : ""}`;
            deadline.textContent = item.deadlineText;
            body.appendChild(deadline);
        }
        article.appendChild(body);

        const action = document.createElement("div");
        action.className = "card-action";
        const link = document.createElement("a");
        link.className = "card-btn";
        link.href = item.url || "#";
        link.textContent = "التفاصيل والتسجيل";
        action.appendChild(link);
        article.appendChild(action);

        return article;
    };

    const mainEl = document.getElementById("main-content");
    const syncOfflineNotice = () => {
        if (!mainEl) {
            return;
        }
        let banner = document.getElementById("public-offline-banner");
        const isOffline = navigator.onLine === false;
        if (!isOffline) {
            if (banner) {
                banner.hidden = true;
            }
            return;
        }
        if (!banner) {
            banner = document.createElement("div");
            banner.id = "public-offline-banner";
            banner.className = "offline-banner wrap";
            banner.setAttribute("role", "status");
            banner.textContent = "أنت غير متصل بالإنترنت حاليًا — تتصفح المنح المحفوظة على جهازك.";
            mainEl.prepend(banner);
        }
        banner.hidden = false;
    };

    syncOfflineNotice();
    collectDetailFromDom();
    window.addEventListener("offline", syncOfflineNotice);

    const offlineSection = document.getElementById("offline-saved-section");
    const offlineList = document.getElementById("offline-saved-list");
    if (offlineSection && offlineList) {
        const saved = readCatalog().slice(0, 12);
        if (saved.length > 0) {
            offlineList.replaceChildren(...saved.map(buildCardElement));
            offlineSection.hidden = false;
        }
    }

    const form = document.querySelector("form.search");
    const results = document.getElementById("scholarships-results");
    if (!form || !results) {
        window.addEventListener("online", syncOfflineNotice);
        return;
    }

    collectCardsFromDom(results);

    const warmDetailCacheIdle = async () => {
        if (navigator.onLine === false || navigator.connection?.saveData || !("caches" in window)) {
            return;
        }
        try {
            const pageCache = await caches.open("almanar-pwa-v3");
            const links = Array.from(results.querySelectorAll(".card-btn[href]")).slice(0, 6);
            for (const link of links) {
                if (navigator.onLine === false) {
                    break;
                }
                const href = link.getAttribute("href");
                if (!href) {
                    continue;
                }
                const targetUrl = new URL(href, window.location.href).href;
                if (await pageCache.match(targetUrl)) {
                    continue;
                }
                const res = await fetch(targetUrl, { credentials: "same-origin" });
                if (res && res.ok) {
                    await pageCache.put(targetUrl, res);
                }
            }
        } catch (_) {
            // ignore idle pre-cache errors
        }
    };
    window.setTimeout(warmDetailCacheIdle, 1500);

    const selects = Array.from(form.querySelectorAll("select"));
    const extraDetails = form.querySelector("details");

    let activeController = null;
    let displayedQuery = location.search;
    let showingOfflineFallback = false;

    const currentListPath = () => (
        window.location.pathname.startsWith(`${basePath}/scholarships`)
            ? `${basePath}/scholarships`
            : `${basePath}/`
    );

    const buildSearchUrl = (pageNumber = 1) => {
        const params = new URLSearchParams();

        for (const select of selects) {
            if (select.value !== "") {
                params.set(select.name, select.value);
            }
        }

        if (pageNumber > 1) {
            params.set("n", String(pageNumber));
        }

        const qs = params.toString();
        return `${currentListPath()}${qs ? `?${qs}` : ""}`;
    };

    const syncFormFromUrl = (urlString) => {
        const parsed = new URL(urlString, window.location.href);
        const params = parsed.searchParams;
        let hasExtra = false;
        for (const select of selects) {
            const val = params.get(select.name) || "";
            select.value = val;
            select.dispatchEvent(new Event("almanar:sync"));
            if ((select.name === "degree" || select.name === "specialty") && val !== "") {
                hasExtra = true;
            }
        }
        if (extraDetails && hasExtra) {
            extraDetails.open = true;
        }
    };

    const renderOfflineSearchResults = (targetUrl, pushHistory) => {
        const parsed = new URL(targetUrl, window.location.href);
        const params = parsed.searchParams;
        const normQ = normalizeArabic(params.get("q") || "");
        const filterTerms = [];
        for (const select of selects) {
            if (select.name === "deadline_order") continue;
            const val = params.get(select.name) || "";
            if (val !== "") {
                const opt = Array.from(select.options).find((o) => o.value === val);
                if (opt && opt.textContent.trim()) {
                    filterTerms.push(normalizeArabic(opt.textContent));
                }
            }
        }

        const allSaved = readCatalog();
        const filtered = allSaved.filter((item) => {
            const hay = item.searchText || normalizeArabic([item.title, item.meta, (item.fundings || []).join(" ")].join(" "));
            if (normQ && !hay.includes(normQ)) {
                return false;
            }
            for (const term of filterTerms) {
                if (term && !hay.includes(term)) {
                    return false;
                }
            }
            return true;
        });

        const direction = params.get("deadline_order") === "farthest" ? -1 : 1;
        const deadlineGroup = (item) => item.deadlineExpired ? 2 : item.deadline ? 0 : 1;
        filtered.sort((a, b) => deadlineGroup(a) - deadlineGroup(b)
            || direction * (a.deadline || "").localeCompare(b.deadline || ""));
        const wrapper = document.createDocumentFragment();
        const head = document.createElement("div");
        head.className = "results-head";
        const h2 = document.createElement("h2");
        const hasFilters = Boolean(normQ || filterTerms.length);
        h2.textContent = hasFilters ? "نتائج البحث (محفوظة محليًا)" : "المنح المحفوظة على جهازك";
        head.appendChild(h2);
        if (hasFilters) {
            const clear = document.createElement("a");
            clear.className = "clear-link";
            clear.href = currentListPath();
            clear.textContent = "مسح البحث والفلاتر";
            head.appendChild(clear);
        }
        wrapper.appendChild(head);

        if (filtered.length === 0) {
            const empty = document.createElement("div");
            empty.className = "empty";
            const p = document.createElement("p");
            p.textContent = allSaved.length === 0
                ? "لا توجد منح محفوظة على جهازك بعد. تصفح المنح أثناء الاتصال ليتم حفظها تلقائيًا."
                : "لم نجد منحة مطابقة ضمن النسخة المحفوظة دون إنترنت.";
            empty.appendChild(p);
            if (hasFilters) {
                const resetBtn = document.createElement("a");
                resetBtn.className = "btn btn-outline";
                resetBtn.href = currentListPath();
                resetBtn.textContent = "عرض كل المنح المحفوظة";
                empty.appendChild(resetBtn);
            }
            wrapper.appendChild(empty);
        } else {
            const grid = document.createElement("div");
            grid.className = "cards";
            for (const item of filtered) {
                grid.appendChild(buildCardElement(item));
            }
            wrapper.appendChild(grid);
        }

        results.replaceChildren(wrapper);
        showingOfflineFallback = true;

        if (pushHistory) {
            window.history.pushState(null, "", targetUrl);
        } else {
            window.history.replaceState(null, "", targetUrl);
        }
    };

    const fetchResults = async (targetUrl, { pushHistory = false, scrollToSection = false } = {}) => {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();
        const currentController = activeController;

        results.setAttribute("aria-busy", "true");
        results.classList.add("is-loading");

        try {
            if (navigator.onLine === false) {
                throw new Error("OFFLINE");
            }
            const response = await fetch(targetUrl, {
                headers: { "X-Requested-With": "almanar-results" },
                signal: currentController.signal,
            });
            if (response.status === 429) {
                const notice = document.createElement("div");
                notice.className = "empty";
                const msg = document.createElement("p");
                msg.textContent = "طلبات البحث كثيرة حاليًا، انتظر بضع ثوانٍ ثم حاول مجددًا.";
                notice.appendChild(msg);
                results.replaceChildren(notice);
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const html = await response.text();
            results.innerHTML = html;
            displayedQuery = new URL(targetUrl, location.href).search;
            showingOfflineFallback = false;
            collectCardsFromDom(results);
            window.setTimeout(warmDetailCacheIdle, 800);

            if (pushHistory) {
                window.history.pushState(null, "", targetUrl);
            } else {
                window.history.replaceState(null, "", targetUrl);
            }

            if (scrollToSection) {
                const rect = results.getBoundingClientRect();
                if (rect.top > window.innerHeight * 0.85 || rect.bottom < 0) {
                    results.scrollIntoView({ behavior: "smooth", block: "nearest" });
                }
            }
        } catch (error) {
            if (error && error.name === "AbortError") {
                return;
            }
            if (navigator.onLine === false || (error && (error.message === "OFFLINE" || error.message === "HTTP 503" || error.name === "TypeError"))) {
                renderOfflineSearchResults(targetUrl, pushHistory);
                syncOfflineNotice();
                return;
            }
            const notice = document.createElement("div");
            notice.className = "empty";
            const msg = document.createElement("p");
            msg.textContent = "تعذّر تحميل النتائج الآن، حاول مرة ثانية.";
            notice.appendChild(msg);
            results.replaceChildren(notice);
        } finally {
            if (activeController === currentController) {
                results.removeAttribute("aria-busy");
                results.classList.remove("is-loading");
            }
        }
    };

    window.addEventListener("online", () => {
        syncOfflineNotice();
        if (showingOfflineFallback) {
            fetchResults(buildSearchUrl(1));
        }
    });

    let filterTimer = 0;
    for (const select of selects) {
        select.addEventListener("change", () => {
            window.clearTimeout(filterTimer);
            filterTimer = window.setTimeout(() => fetchResults(buildSearchUrl(1)), 350);
        });
    }

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        window.clearTimeout(filterTimer);
        fetchResults(buildSearchUrl(1), { pushHistory: true, scrollToSection: true });
    });

    results.addEventListener("click", (event) => {
        const link = event.target.closest(".pagination a, .clear-link, .empty a.btn");
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        const href = link.getAttribute("href");
        if (!href) {
            return;
        }
        syncFormFromUrl(href);
        fetchResults(href, { pushHistory: true, scrollToSection: true });
    });

    const syncSectionNav = () => {
        const target = location.hash || (location.pathname.endsWith("/scholarships") ? "#scholarships" : "#intro");
        for (const link of document.querySelectorAll('.mast .nav-link[href^="#"]')) {
            const active = link.hash === target;
            link.classList.toggle("is-active", active);
            if (active) link.setAttribute("aria-current", "location");
            else link.removeAttribute("aria-current");
        }
    };
    syncSectionNav();
    window.addEventListener("hashchange", syncSectionNav);
    window.addEventListener("popstate", () => {
        const currentUrl = window.location.href;
        if (displayedQuery === location.search) return;
        syncFormFromUrl(currentUrl);
        fetchResults(currentUrl);
    });
})();

(() => {
    const detailCard = document.querySelector(".detail-card[data-share-url]");
    if (!detailCard) {
        return;
    }

    if (window.matchMedia("(min-width: 48rem)").matches) {
        detailCard.querySelectorAll(".detail-accordion").forEach((section) => { section.open = true; });
    }

    const shareUrl = detailCard.dataset.shareUrl || window.location.href;
    const copyBtn = detailCard.querySelector("[data-copy-link]");

    if (copyBtn) {
        const defaultLabel = copyBtn.textContent.trim();
        let resetTimer = 0;

        copyBtn.addEventListener("click", async () => {
            const urlToCopy = copyBtn.dataset.copyLink || shareUrl;
            let copied = false;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                try {
                    await navigator.clipboard.writeText(urlToCopy);
                    copied = true;
                } catch (_) {
                    copied = false;
                }
            }
            if (!copied) {
                const ta = document.createElement("textarea");
                ta.value = urlToCopy;
                ta.setAttribute("readonly", "");
                ta.style.position = "fixed";
                ta.style.opacity = "0";
                document.body.appendChild(ta);
                ta.select();
                copied = document.execCommand("copy");
                document.body.removeChild(ta);
            }
            if (copied) {
                window.clearTimeout(resetTimer);
                copyBtn.textContent = "تم نسخ الرابط ✓";
                resetTimer = window.setTimeout(() => {
                    copyBtn.textContent = defaultLabel;
                }, 2200);
            }
        });
    }
})();

(() => {
    const revealSection = () => {
        const target = document.getElementById(window.location.hash.slice(1));
        const disclosure = target?.closest("details");
        if (disclosure && !disclosure.open) {
            disclosure.open = true;
            target.scrollIntoView();
        }
    };
    revealSection();
    window.addEventListener("hashchange", revealSection);

    document.addEventListener("copy", (event) => {
        if (!event.clipboardData || event.defaultPrevented
            || document.activeElement?.closest("input, textarea, [contenteditable]")) {
            return;
        }
        const selection = window.getSelection();
        const text = selection?.toString();
        if (!text?.trim() || selection.isCollapsed || !selection.rangeCount) {
            return;
        }
        const parent = selection.getRangeAt(0).commonAncestorContainer;
        const container = parent.nodeType === Node.ELEMENT_NODE ? parent : parent.parentElement;
        const section = container?.closest("section[id], details[id], figure[id], article[id], footer[id]");
        const cardLink = container?.closest(".scholarship-card")?.querySelector(".card-btn[href]");
        const detail = document.querySelector(".detail-card[data-share-url]");
        const url = new URL(window.location.href);
        url.hash = "";
        if (detail) {
            const canonical = new URL(detail.dataset.shareUrl, url);
            url.pathname = canonical.pathname;
            url.search = canonical.search;
        } else if (cardLink) {
            const cardUrl = new URL(cardLink.href, url);
            url.pathname = cardUrl.pathname;
            const id = cardUrl.searchParams.get("id");
            url.search = id ? `?page=scholarship&id=${id}` : "";
        } else if (section?.id !== "scholarships") {
            url.search = "";
        }
        if (section && !cardLink) {
            url.hash = section.id;
        }
        event.clipboardData.setData("text/plain", text + "\n\nالمصدر: منصة المنار\n" + url.href);
        event.preventDefault();
    });
})();

(() => {
    const basePath = (document.body?.dataset.basePath || "").replace(/\/+$/, "");
    if ("serviceWorker" in navigator) {
        window.addEventListener("load", () => {
            navigator.serviceWorker.register(`${basePath}/sw.js`, { scope: `${basePath}/` }).catch(() => undefined);
        });
    }

    const isStandalone = window.matchMedia("(display-mode: standalone)").matches
        || window.navigator.standalone === true;
    const installBar = document.getElementById("pwa-install-bar");
    const footerInstallBtn = document.getElementById("footer-install-btn");
    const dialog = document.getElementById("pwa-install-dialog");
    const dialogSteps = document.getElementById("pwa-dialog-steps");
    const copySiteBtn = document.getElementById("pwa-copy-site");

    if (isStandalone) {
        return;
    }

    const ua = navigator.userAgent || "";
    const isIos = /iPad|iPhone|iPod/.test(ua)
        || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
    const isIosSafari = isIos
        && /Safari/i.test(ua)
        && !/CriOS|FxiOS|EdgiOS|OPiOS|FBAN|FBAV|Instagram|WhatsApp/i.test(ua);
    const isIosOtherBrowser = isIos && !isIosSafari;

    let deferredPrompt = null;
    const dismissKey = "almanar_pwa_dismissed_at";
    const isDismissedRecently = () => {
        try {
            const raw = Number(localStorage.getItem(dismissKey) || "0");
            return raw > 0 && (Date.now() - raw) < 14 * 24 * 60 * 60 * 1000;
        } catch (_) {
            return false;
        }
    };

    const showBannerIfAllowed = () => {
        if (footerInstallBtn) {
            footerInstallBtn.hidden = false;
        }
        if (installBar && !isDismissedRecently()) {
            installBar.hidden = false;
        }
    };

    const openGuideDialog = () => {
        if (!dialog || !dialogSteps) {
            return;
        }
        if (copySiteBtn) {
            copySiteBtn.hidden = !isIosOtherBrowser;
        }
        if (isIosSafari) {
            dialogSteps.innerHTML = `
                <p class="pwa-dialog-intro">لإضافة تطبيق <strong>المنار</strong> على شاشة الآيفون أو الآيباد في Safari:</p>
                <ol class="pwa-steps">
                    <li>اضغط على زر <strong>المشاركة</strong> <span class="pwa-share-badge" aria-hidden="true">⎙</span> في شريط المتصفح.</li>
                    <li>مرّر للأسفل واختر <strong>«إضافة إلى الشاشة الرئيسية»</strong> (Add to Home Screen).</li>
                    <li>اضغط <strong>«إضافة»</strong> ليظهر أيقونة «المنار» كتطبيق مستقل.</li>
                </ol>
            `;
        } else if (isIosOtherBrowser) {
            dialogSteps.innerHTML = `
                <p class="pwa-dialog-intro">على أجهزة iPhone وiPad يدعم متصفح <strong>Safari</strong> تثبيت التطبيق على الشاشة الرئيسية:</p>
                <ol class="pwa-steps">
                    <li>انسخ رابط الموقع من الزر أدناه أو افتحه في متصفح <strong>Safari</strong>.</li>
                    <li>اضغط زر <strong>المشاركة</strong> ثم اختر <strong>«إضافة إلى الشاشة الرئيسية»</strong>.</li>
                </ol>
            `;
        } else {
            dialogSteps.innerHTML = `
                <p class="pwa-dialog-intro">لتثبيت تطبيق <strong>المنار</strong> على جهازك:</p>
                <ol class="pwa-steps">
                    <li>افتح قائمة المتصفح (<strong>⋮</strong> أو <strong>⋯</strong>) في الأعلى.</li>
                    <li>اختر <strong>«تثبيت التطبيق»</strong> أو <strong>«إضافة إلى الشاشة الرئيسية»</strong>.</li>
                    <li>أكّد التثبيت للوصول السريع دون إعادة البحث.</li>
                </ol>
            `;
        }
        if (typeof dialog.showModal === "function") {
            dialog.showModal();
        } else {
            dialog.setAttribute("open", "");
        }
    };

    const closeGuideDialog = () => {
        if (!dialog) {
            return;
        }
        if (typeof dialog.close === "function" && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute("open");
        }
    };

    showBannerIfAllowed();

    window.addEventListener("beforeinstallprompt", (event) => {
        event.preventDefault();
        deferredPrompt = event;
        showBannerIfAllowed();
    });

    window.addEventListener("appinstalled", () => {
        deferredPrompt = null;
        if (installBar) {
            installBar.hidden = true;
        }
        if (footerInstallBtn) {
            footerInstallBtn.hidden = true;
        }
        closeGuideDialog();
    });

    document.querySelectorAll("[data-pwa-install]").forEach((btn) => {
        btn.addEventListener("click", async () => {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                try {
                    const choice = await deferredPrompt.userChoice;
                    if (choice && choice.outcome === "accepted" && installBar) {
                        installBar.hidden = true;
                    }
                } catch (_) {
                    // ignore
                }
                deferredPrompt = null;
                return;
            }
            openGuideDialog();
        });
    });

    document.querySelectorAll("[data-pwa-dismiss]").forEach((btn) => {
        btn.addEventListener("click", () => {
            if (installBar) {
                installBar.hidden = true;
            }
            try {
                localStorage.setItem(dismissKey, String(Date.now()));
            } catch (_) {
                // ignore
            }
        });
    });

    document.querySelectorAll("[data-pwa-close]").forEach((btn) => {
        btn.addEventListener("click", closeGuideDialog);
    });

    if (dialog) {
        dialog.addEventListener("click", (event) => {
            if (event.target === dialog) {
                closeGuideDialog();
            }
        });
    }

    if (copySiteBtn) {
        copySiteBtn.addEventListener("click", async () => {
            try {
                await navigator.clipboard.writeText(window.location.origin + basePath + "/");
                copySiteBtn.textContent = "تم نسخ الرابط ✓";
                window.setTimeout(() => {
                    copySiteBtn.textContent = "نسخ رابط الموقع";
                }, 2200);
            } catch (_) {
                // ignore
            }
        });
    }

    const mobileMenu = document.querySelector(".mast details.mobile");
    if (mobileMenu) {
        mobileMenu.querySelectorAll("a").forEach((link) => {
            link.addEventListener("click", () => {
                mobileMenu.open = false;
            });
        });
        document.addEventListener("click", (event) => {
            if (mobileMenu.open && !mobileMenu.contains(event.target)) {
                mobileMenu.open = false;
            }
        });
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && mobileMenu.open) {
                mobileMenu.open = false;
            }
        });
    }
})();
