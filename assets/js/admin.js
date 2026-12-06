(() => {
    const basePath = (document.body?.dataset.basePath || "").replace(/\/+$/, "");

    if ("serviceWorker" in navigator) {
        window.addEventListener("load", () => {
            navigator.serviceWorker.register(`${basePath}/sw.js`, { scope: `${basePath}/` }).catch(() => undefined);
        });
    }

    const IDB_NAME = "almanar_admin_offline";
    const IDB_VERSION = 1;
    const QUEUE_STORE = "sync_queue";

    const hasOfflineStorage = typeof indexedDB !== "undefined";

    const openQueueDb = () => new Promise((resolve, reject) => {
        if (!hasOfflineStorage) {
            reject(new Error("IndexedDB unavailable"));
            return;
        }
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

    const getAllQueueItems = async () => {
        try {
            const list = await withStore("readonly", (store) => store.getAll());
            return Array.isArray(list) ? list : [];
        } catch (_) {
            return [];
        }
    };

    const addQueueItem = (item) => withStore("readwrite", (store) => store.add(item));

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
                        if (!item.fields.some((pair) => pair[0] === "request_key") && !/\/edit\/?$/.test(new URL(item.actionUrl, location.href).pathname)) {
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

    const registerBackgroundSync = async () => {
        try {
            if ("serviceWorker" in navigator && "SyncManager" in window) {
                const reg = await navigator.serviceWorker.ready;
                await reg.sync.register("almanar-sync-queue");
            }
        } catch (_) {
            // fallback to online/load events handled directly by admin.js
        }
    };

    let syncStatusNotice = "";
    let syncSessionWarning = false;
    let isSyncing = false;

    const actionLabels = {
        publish: "نشر منحة جديدة",
        draft: "حفظ كمسودة",
        save: "حفظ التعديلات",
        archive: "أرشفة المنحة",
        restore: "استعادة ونشر",
    };

    const statusLabels = {
        pending: "بانتظار الإنترنت",
        syncing: "جاري الرفع والمزامنة...",
        failed: "تحتاج مراجعة",
    };

    const makeSyncButton = (label, className, datasetKey, datasetVal = "1") => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = `${className} sync-mini-btn`;
        btn.textContent = label;
        btn.dataset[datasetKey] = datasetVal;
        return btn;
    };

    const renderSyncRegion = async () => {
        const host = document.getElementById("admin-offline-sync");
        if (!host) {
            return;
        }
        const items = await getAllQueueItems();
        const isOffline = navigator.onLine === false;

        if (!isOffline && items.length === 0 && !syncStatusNotice && !syncSessionWarning) {
            host.hidden = true;
            host.replaceChildren();
            return;
        }

        const card = document.createElement("section");
        card.className = `sync-card${isOffline ? " is-offline" : ""}`;

        const head = document.createElement("div");
        head.className = "sync-head";

        const titleWrap = document.createElement("div");
        titleWrap.className = "sync-title-wrap";
        const title = document.createElement("h2");
        title.className = "sync-title";
        if (isOffline) {
            title.textContent = "أنت غير متصل بالإنترنت — وضع الإضافة والمراجعة المحلية";
        } else if (syncSessionWarning) {
            title.textContent = "مزامنة المنح المحفوظة بانتظار تسجيل الدخول";
        } else if (items.length > 0) {
            title.textContent = `قائمة المزامنة المحلية (${items.length})`;
        } else {
            title.textContent = "حالة المزامنة";
        }
        titleWrap.appendChild(title);

        const sub = document.createElement("p");
        sub.className = "sync-sub";
        if (syncStatusNotice) {
            sub.textContent = syncStatusNotice;
        } else if (isOffline) {
            sub.textContent = "يمكنك إضافة المنح وحفظها محليًا مع صورها، وستُرفع تلقائيًا فور عودة الاتصال.";
        } else if (syncSessionWarning) {
            sub.textContent = "انتهت جلستك؛ سجّل الدخول ليتم رفع المنح المحفوظة محليًا.";
        } else {
            sub.textContent = "ستتم مزامنة العناصر المعلّقة تلقائيًا مع الخادم.";
        }
        titleWrap.appendChild(sub);
        head.appendChild(titleWrap);

        const headActions = document.createElement("div");
        headActions.className = "sync-head-actions";
        const hasPending = items.some((it) => it.status === "pending");
        if (!isOffline && hasPending && !isSyncing) {
            headActions.appendChild(makeSyncButton("مزامنة الآن", "btn-primary", "syncNow"));
        }
        if (headActions.childElementCount > 0) {
            head.appendChild(headActions);
        }
        card.appendChild(head);

        if (items.length > 0) {
            const list = document.createElement("ul");
            list.className = "sync-list";
            for (const item of items) {
                const li = document.createElement("li");
                li.className = "sync-item";

                const info = document.createElement("div");
                info.className = "sync-item-info";
                const strong = document.createElement("strong");
                strong.textContent = item.title || "منحة بدون عنوان";
                info.appendChild(strong);

                const meta = document.createElement("span");
                meta.className = "sync-item-meta";
                const act = actionLabels[item.submitAction] || "حفظ";
                const st = statusLabels[item.status] || "معلّق";
                const imgNote = item.image ? " · مع صورة" : "";
                meta.textContent = `${act} · ${st}${imgNote}`;
                info.appendChild(meta);

                if (item.errorMessage) {
                    const err = document.createElement("span");
                    err.className = "sync-item-err";
                    err.textContent = item.errorMessage;
                    info.appendChild(err);
                }
                li.appendChild(info);

                const actions = document.createElement("div");
                actions.className = "sync-item-actions";
                if (item.status === "failed" && !isOffline) {
                    actions.appendChild(makeSyncButton("إعادة المحاولة", "btn-secondary", "syncRetry", String(item.id)));
                }
                actions.appendChild(makeSyncButton("حذف", "btn-ghost", "syncDelete", String(item.id)));
                li.appendChild(actions);

                list.appendChild(li);
            }
            card.appendChild(list);
        }

        host.replaceChildren(card);
        host.hidden = false;
    };

    const refreshDashboardList = async () => {
        const dashResults = document.getElementById("dashboard-scholarships");
        if (!dashResults || navigator.onLine === false) {
            return;
        }
        try {
            const res = await fetch(window.location.href, {
                headers: { "X-Requested-With": "almanar-dashboard" },
                credentials: "same-origin",
            });
            if (res.ok && !res.redirected) {
                dashResults.innerHTML = await res.text();
            }
        } catch (_) {
            // ignore
        }
    };

    const syncOfflineQueue = async () => {
        if (isSyncing || navigator.onLine === false || !hasOfflineStorage) {
            return;
        }
        const items = await getAllQueueItems();
        const queue = items.filter((it) => it && (it.status === "pending" || it.status === "syncing"));
        if (queue.length === 0) {
            return;
        }

        isSyncing = true;
        syncSessionWarning = false;
        syncStatusNotice = "جاري مزامنة المنح المحفوظة مع الخادم...";
        await renderSyncRegion();

        let uploadedCount = 0;
        const createUrl = `${basePath}/manage/scholarships/create`;

        try {
            for (const entry of queue) {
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
                        syncSessionWarning = true;
                        break;
                    }
                    if (!tokenRes.ok) {
                        await markQueueItem(item.id, "pending");
                        continue;
                    }
                    const htmlToken = await tokenRes.text();
                    const docToken = new DOMParser().parseFromString(htmlToken, "text/html");
                    const csrf = docToken.querySelector('input[name="csrf"]')?.value || "";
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
                        syncSessionWarning = true;
                        break;
                    }
                    if (postRes.redirected && postRes.url.includes("/manage/dashboard")) {
                        await removeQueueItem(item.id);
                        uploadedCount += 1;
                        continue;
                    }

                    const errHtml = await postRes.text();
                    if (postRes.status === 403 || postRes.status >= 500) {
                        await markQueueItem(item.id, "pending");
                        continue;
                    }
                    const errDoc = new DOMParser().parseFromString(errHtml, "text/html");
                    const alertText = errDoc.querySelector(".admin-alert")?.textContent.trim()
                        || "تعذّر قبول البيانات من الخادم، راجع الحقول وأعد المحاولة.";
                    await markQueueItem(item.id, "failed", alertText);
                } catch (_) {
                    await markQueueItem(item.id, "pending");
                }
            }
        } finally {
            isSyncing = false;
            syncStatusNotice = uploadedCount > 0
                ? `تمت مزامنة ورفع ${uploadedCount} ${uploadedCount === 1 ? "منحة" : "منح"} إلى المنصة بنجاح.`
                : "";
            await renderSyncRegion();
            if (uploadedCount > 0) {
                refreshDashboardList();
            }
        }
    };

    const syncContainer = document.getElementById("admin-offline-sync");
    document.addEventListener("click", async (event) => {
        const syncNow = event.target.closest("[data-sync-now]");
        if (syncNow) {
            syncOfflineQueue();
            return;
        }
        const retryBtn = event.target.closest("[data-sync-retry]");
        if (retryBtn) {
            const id = Number(retryBtn.dataset.syncRetry);
            if (id) {
                await markQueueItem(id, "pending", "");
                syncOfflineQueue();
            }
            return;
        }
        const delBtn = event.target.closest("[data-sync-delete]");
        if (delBtn) {
            const id = Number(delBtn.dataset.syncDelete);
            if (id) {
                await removeQueueItem(id);
                syncStatusNotice = "";
                await renderSyncRegion();
            }
        }
    });

    const initEditorForm = () => {
        const form = document.querySelector(".editor-form");
        if (!form || form.dataset.almanarBound === "1") {
            return;
        }
        form.dataset.almanarBound = "1";

        const months = [
            "",
            "يناير",
            "فبراير",
            "مارس",
            "أبريل",
            "مايو",
            "يونيو",
            "يوليو",
            "أغسطس",
            "سبتمبر",
            "أكتوبر",
            "نوفمبر",
            "ديسمبر",
        ];

        const today = form.dataset.today || "";
        const titleInput = form.querySelector("#title");
        const deadlineInput = form.querySelector("#deadline");
        const expirySelect = form.querySelector("#expiry_mode");
        const deadlineBadge = form.querySelector("[data-deadline-badge]");
        const expiryHint = form.querySelector("[data-expiry-hint]");
        const imageInput = form.querySelector("#image");

        const uploadImg = form.querySelector("[data-image-upload-preview]");
        const uploadPlaceholder = form.querySelector("[data-image-upload-placeholder]");
        const imageCaption = form.querySelector("[data-image-caption]");

        const previewImg = form.querySelector("[data-preview-img]");
        const previewPlaceholder = form.querySelector("[data-preview-placeholder]");
        const previewMeta = form.querySelector("[data-preview-meta]");
        const previewTitle = form.querySelector("[data-preview-title]");
        const previewFunding = form.querySelector("[data-preview-funding]");
        const previewDeadlineWrap = form.querySelector("[data-preview-deadline-wrap]");
        const previewDeadline = form.querySelector("[data-preview-deadline]");

        const initialImageSrc = uploadImg && !uploadImg.hidden ? uploadImg.getAttribute("src") : "";
        let activeObjectUrl = "";

        const formatArabicDate = (iso) => {
            const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || "");
            if (!match) {
                return "";
            }
            const year = Number(match[1]);
            const month = Number(match[2]);
            const day = Number(match[3]);
            if (!months[month]) {
                return iso;
            }
            return `${day} ${months[month]} ${year}`;
        };

        const syncExpiryUi = () => {
            if (!expirySelect || !deadlineInput) {
                return;
            }
            const isAuto = expirySelect.value === "automatic";
            deadlineInput.required = isAuto;
            if (deadlineBadge) {
                deadlineBadge.textContent = isAuto
                    ? "(مطلوب مع الإخفاء التلقائي)"
                    : "(اختياري مع الإخفاء اليدوي)";
            }
            if (expiryHint) {
                expiryHint.textContent = isAuto
                    ? "التاريخ مطلوب: تبقى المنحة ظاهرة طوال يوم الموعد وتختفي تلقائيًا في اليوم التالي."
                    : "عند اختيار «يدوي» يمكن ترك التاريخ فارغًا، وتبقى المنحة ظاهرة حتى تؤرشفها يدويًا.";
            }
        };

        const syncCardPreview = () => {
            if (previewTitle && titleInput) {
                const val = titleInput.value.trim();
                previewTitle.textContent = val || "عنوان المنحة يظهر هنا";
            }

            const checked = Array.from(form.querySelectorAll('input[data-category-type]:checked'));
            const byType = { country: [], degree: [], funding: [] };
            const seen = { country: new Set(), degree: new Set(), funding: new Set() };
            for (const box of checked) {
                const type = box.dataset.categoryType;
                const name = (box.dataset.categoryName || "").trim();
                if (type && name && byType[type] && !seen[type].has(name)) {
                    seen[type].add(name);
                    byType[type].push(name);
                }
            }
            for (const input of form.querySelectorAll("[data-new-category-input]")) {
                const type = input.dataset.newCategoryInput;
                if (!type || !byType[type]) {
                    continue;
                }
                for (const part of input.value.split(/[,،;؛*•●▪\r\n]+/)) {
                    const name = part.trim().replace(/\s+/g, " ");
                    if (name && !seen[type].has(name)) {
                        seen[type].add(name);
                        byType[type].push(name);
                    }
                }
            }

            if (previewMeta) {
                const parts = [];
                if (byType.country.length) {
                    parts.push(byType.country.join("، "));
                }
                if (byType.degree.length) {
                    parts.push(byType.degree.join("، "));
                }
                const line = parts.join(" · ");
                previewMeta.textContent = line;
                previewMeta.hidden = line === "";
            }

            if (previewFunding) {
                previewFunding.replaceChildren();
                if (byType.funding.length) {
                    for (const name of byType.funding) {
                        const pill = document.createElement("span");
                        pill.className = "funding-pill";
                        pill.textContent = name;
                        previewFunding.appendChild(pill);
                    }
                    previewFunding.hidden = false;
                } else {
                    previewFunding.hidden = true;
                }
            }

            if (previewDeadline && previewDeadlineWrap && deadlineInput) {
                const rawDate = deadlineInput.value.trim();
                if (!rawDate) {
                    previewDeadline.textContent = "الموعد غير معلن";
                    previewDeadlineWrap.classList.remove("is-expired");
                } else {
                    const formatted = formatArabicDate(rawDate);
                    const expired = Boolean(today && rawDate < today);
                    previewDeadline.textContent = expired
                        ? `انتهى التقديم: ${formatted}`
                        : `آخر موعد: ${formatted}`;
                    previewDeadlineWrap.classList.toggle("is-expired", expired);
                }
            }
        };

        const showImageSrc = (src, captionText) => {
            for (const [imgEl, phEl] of [
                [uploadImg, uploadPlaceholder],
                [previewImg, previewPlaceholder],
            ]) {
                if (!imgEl || !phEl) {
                    continue;
                }
                if (src) {
                    imgEl.src = src;
                    imgEl.hidden = false;
                    phEl.hidden = true;
                } else {
                    imgEl.removeAttribute("src");
                    imgEl.hidden = true;
                    phEl.hidden = false;
                }
            }
            if (imageCaption && captionText) {
                imageCaption.textContent = captionText;
            }
        };

        if (imageInput) {
            imageInput.addEventListener("change", () => {
                if (activeObjectUrl) {
                    URL.revokeObjectURL(activeObjectUrl);
                    activeObjectUrl = "";
                }
                const file = imageInput.files && imageInput.files[0];
                if (!file) {
                    showImageSrc(
                        initialImageSrc,
                        initialImageSrc
                            ? "الصورة الحالية (تبقى محفوظة إذا لم تختر بديلًا):"
                            : "معاينة صورة البطاقة (نسبة أفقية 2:1):"
                    );
                    return;
                }
                activeObjectUrl = URL.createObjectURL(file);
                showImageSrc(activeObjectUrl, `معاينة الصورة المختارة (${file.name}):`);
            });
        }

        if (titleInput) {
            titleInput.addEventListener("input", syncCardPreview);
        }
        if (deadlineInput) {
            deadlineInput.addEventListener("input", syncCardPreview);
            deadlineInput.addEventListener("change", syncCardPreview);
        }
        if (expirySelect) {
            expirySelect.addEventListener("change", syncExpiryUi);
        }
        form.addEventListener("change", (event) => {
            if (event.target && event.target.matches("input[data-category-type]")) {
                syncCardPreview();
            }
        });

        form.addEventListener("paste", (event) => {
            const input = event.target;
            const pasted = event.clipboardData?.getData("text/plain") || "";
            if (input.matches("[data-new-category-input]") && /[\r\n]/.test(pasted)) {
                event.preventDefault();
                input.setRangeText(pasted.replace(/[\r\n]+/g, "، "), input.selectionStart, input.selectionEnd, "end");
                input.dispatchEvent(new Event("input", { bubbles: true }));
            }
        });

        const addTypedCategories = (type) => {
            const input = form.querySelector(`[data-new-category-input="${type}"]`);
            const grid = form.querySelector(`[data-category-grid="${type}"]`);
            if (!input || !grid) {
                return;
            }
            const parts = input.value.split(/[,،;؛*•●▪\r\n]+/);
            for (const raw of parts) {
                const name = raw.trim().replace(/\s+/g, " ");
                if (!name) {
                    continue;
                }
                const existing = Array.from(grid.querySelectorAll("input[data-category-name]"))
                    .find((el) => (el.dataset.categoryName || "").trim() === name);
                if (existing) {
                    existing.checked = true;
                    continue;
                }
                const label = document.createElement("label");
                label.className = "check-chip";
                const checkbox = document.createElement("input");
                checkbox.type = "checkbox";
                checkbox.name = `new_categories[${type}][]`;
                checkbox.value = name;
                checkbox.dataset.categoryType = type;
                checkbox.dataset.categoryName = name;
                checkbox.checked = true;
                const span = document.createElement("span");
                span.textContent = name;
                label.append(checkbox, span);
                grid.appendChild(label);
            }
            input.value = "";
            syncCardPreview();
        };

        const groupsContainer = form.querySelector("[data-category-groups]");
        const newGroupInput = form.querySelector("[data-new-group-input]");
        let customGroupSeq = 0;

        const addCustomGroup = () => {
            if (!groupsContainer || !newGroupInput) {
                return;
            }
            const label = newGroupInput.value.trim().replace(/\s+/g, " ");
            if (!label) {
                newGroupInput.focus();
                return;
            }
            const existingFs = Array.from(groupsContainer.querySelectorAll("fieldset[data-category-fieldset]"))
                .find((fs) => (fs.querySelector("legend")?.textContent || "").trim() === label);
            if (existingFs) {
                newGroupInput.value = "";
                existingFs.querySelector("[data-new-category-input]")?.focus();
                return;
            }

            let tempKey = "";
            do {
                customGroupSeq += 1;
                tempKey = `newgrp_${customGroupSeq}`;
            } while (groupsContainer.querySelector(`[data-category-fieldset="${tempKey}"]`));

            const fieldset = document.createElement("fieldset");
            fieldset.className = "category-fieldset is-new-group";
            fieldset.dataset.categoryFieldset = tempKey;
            fieldset.dataset.dynamicGroup = "1";

            const legend = document.createElement("legend");
            legend.textContent = label;
            fieldset.appendChild(legend);

            const hidden = document.createElement("input");
            hidden.type = "hidden";
            hidden.name = `new_groups[${tempKey}]`;
            hidden.value = label;
            fieldset.appendChild(hidden);

            const grid = document.createElement("div");
            grid.className = "checkbox-grid";
            grid.dataset.categoryGrid = tempKey;
            fieldset.appendChild(grid);

            const addRow = document.createElement("div");
            addRow.className = "category-add-row";

            const srLabel = document.createElement("label");
            srLabel.className = "sr-only";
            srLabel.setAttribute("for", `new-cat-${tempKey}`);
            srLabel.textContent = `إضافة ${label}`;

            const textInput = document.createElement("input");
            textInput.id = `new-cat-${tempKey}`;
            textInput.name = `new_categories_text[${tempKey}]`;
            textInput.type = "text";
            textInput.placeholder = `أضف عناصر داخل ${label}...`;
            textInput.dataset.newCategoryInput = tempKey;

            const addBtn = document.createElement("button");
            addBtn.type = "button";
            addBtn.className = "btn-chip-add";
            addBtn.dataset.addCategoryBtn = tempKey;
            addBtn.textContent = "إضافة";

            addRow.append(srLabel, textInput, addBtn);
            fieldset.appendChild(addRow);
            groupsContainer.appendChild(fieldset);

            newGroupInput.value = "";
            textInput.focus();
        };

        form.addEventListener("input", (event) => {
            if (event.target && event.target.matches("[data-new-category-input]")) {
                syncCardPreview();
            }
        });

        form.addEventListener("keydown", (event) => {
            if (event.key !== "Enter" || !event.target) {
                return;
            }
            if (event.target.matches("[data-new-category-input]")) {
                event.preventDefault();
                addTypedCategories(event.target.dataset.newCategoryInput);
            } else if (event.target.matches("[data-new-group-input]")) {
                event.preventDefault();
                addCustomGroup();
            }
        });

        form.addEventListener("click", (event) => {
            const categoryAction = event.target.closest("[data-rename-category-id], [data-visibility-category], [data-visibility-group]");
            if (categoryAction) {
                event.preventDefault();
                if (categoryAction.disabled) return;
                const body = new FormData();
                body.set("csrf", form.querySelector('input[name="csrf"]').value);
                const renameId = categoryAction.dataset.renameCategoryId;
                const categoryId = categoryAction.dataset.visibilityCategory;
                const group = categoryAction.dataset.visibilityGroup;
                if (renameId) {
                    const name = prompt("اسم التصنيف", categoryAction.dataset.categoryName);
                    if (name === null || !name.trim()) return;
                    body.set("action", "rename_category");
                    body.set("id", renameId);
                    body.set("name", name.trim());
                } else {
                    const hidden = categoryAction.dataset.hidden === "1";
                    body.set("action", (hidden ? "show_" : "hide_") + (categoryId ? "category" : "group"));
                    body.set(categoryId ? "id" : "slug", categoryId || group);
                }
                categoryAction.disabled = true;
                fetch(`${basePath}/manage/?page=category-manage`, { method: "POST", body })
                    .then(response => response.json())
                    .then(data => {
                        if (!data.ok) { alert(data.message); return; }
                        if (renameId) {
                            const item = categoryAction.closest(".category-item");
                            const name = body.get("name");
                            item.querySelector(".check-chip span").textContent = name;
                            item.querySelector("input").dataset.categoryName = name;
                            item.querySelector("[data-delete-category-id]").dataset.categoryName = name;
                            categoryAction.dataset.categoryName = name;
                        } else {
                            const nowHidden = categoryAction.dataset.hidden !== "1";
                            categoryAction.dataset.hidden = nowHidden ? "1" : "0";
                            categoryAction.textContent = nowHidden ? "إظهار" : "إخفاء";
                            categoryAction.closest(".category-item, fieldset").classList.toggle("is-hidden-item", nowHidden);
                        }
                    })
                    .catch(() => alert("تعذّر الاتصال بالخادم. حاول مرة ثانية."))
                    .finally(() => { categoryAction.disabled = false; });
                return;
            }
            const catBtn = event.target?.closest("[data-add-category-btn]");
            if (catBtn) {
                addTypedCategories(catBtn.dataset.addCategoryBtn);
                return;
            }
            if (event.target?.closest("[data-add-group-btn]")) {
                addCustomGroup();
                return;
            }

            /* ── Delete a category item (chip ×) ─────────────────────── */
            const delCatBtn = event.target?.closest("[data-delete-category-id]");
            if (delCatBtn) {
                event.preventDefault();
                if (delCatBtn.disabled) return;
                const catId   = delCatBtn.dataset.deleteCategoryId;
                const catName = delCatBtn.dataset.categoryName || catId;
                if (!confirm(`هل تريد حذف «${catName}» نهائيًا؟\nإذا كانت مرتبطة بمنح، سيرفض الخادم الحذف.`)) return;
                const csrf = form.querySelector('input[name="csrf"]')?.value || "";
                const body = new FormData();
                body.set("action", "delete_category");
                body.set("id", catId);
                body.set("csrf", csrf);
                delCatBtn.disabled = true;
                fetch(`${basePath}/manage/?page=category-manage`, { method: "POST", body })
                    .then((r) => r.json())
                    .then((data) => {
                        if (data.ok) {
                            delCatBtn.closest(".category-item")?.remove();
                        } else {
                            alert(data.message);
                        }
                    })
                    .catch(() => alert("تعذّر الاتصال بالخادم. حاول مرة ثانية."))
                    .finally(() => { delCatBtn.disabled = false; });
                return;
            }

            /* ── Rename a saved group ─────────────────────────────────── */
            const renameGroupBtn = event.target?.closest("[data-rename-group-btn]");
            if (renameGroupBtn) {
                event.preventDefault();
                if (renameGroupBtn.disabled) return;
                const slug    = renameGroupBtn.dataset.renameGroupBtn;
                const inp     = form.querySelector(`[data-group-rename-input="${slug}"]`);
                const newName = inp ? inp.value.trim() : "";
                if (!newName) { inp?.focus(); return; }
                const csrf = form.querySelector('input[name="csrf"]')?.value || "";
                const body = new FormData();
                body.set("action", "rename_group");
                body.set("slug", slug);
                body.set("name", newName);
                body.set("csrf", csrf);
                renameGroupBtn.disabled = true;
                fetch(`${basePath}/manage/?page=category-manage`, { method: "POST", body })
                    .then((r) => r.json())
                    .then((data) => {
                        if (data.ok) {
                            const fs  = form.querySelector(`[data-category-fieldset="${slug}"]`);
                            const leg = fs?.querySelector("legend");
                            if (leg) leg.textContent = newName;
                            renameGroupBtn.dataset.groupLabel = newName;
                        } else {
                            alert(data.message);
                        }
                    })
                    .catch(() => alert("تعذّر الاتصال بالخادم. حاول مرة ثانية."))
                    .finally(() => { renameGroupBtn.disabled = false; });
                return;
            }

            /* ── Delete an entire group ───────────────────────────────── */
            const delGroupBtn = event.target?.closest("[data-delete-group-slug]");
            if (delGroupBtn) {
                event.preventDefault();
                if (delGroupBtn.disabled) return;
                const slug      = delGroupBtn.dataset.deleteGroupSlug;
                const groupName = delGroupBtn.dataset.groupLabel || slug;
                if (!confirm(`هل تريد حذف التصنيف الرئيسي «${groupName}» وجميع عناصره نهائيًا؟`)) return;
                const csrf = form.querySelector('input[name="csrf"]')?.value || "";
                const body = new FormData();
                body.set("action", "delete_group");
                body.set("slug", slug);
                body.set("csrf", csrf);
                delGroupBtn.disabled = true;
                fetch(`${basePath}/manage/?page=category-manage`, { method: "POST", body })
                    .then((r) => r.json())
                    .then((data) => {
                        if (data.ok) {
                            form.querySelector(`[data-category-fieldset="${slug}"]`)?.remove();
                        } else {
                            alert(data.message);
                        }
                    })
                    .catch(() => alert("تعذّر الاتصال بالخادم. حاول مرة ثانية."))
                    .finally(() => { delGroupBtn.disabled = false; });
                return;
            }
        });

        const queueCurrentFormOffline = async (submitAction) => {
            if (!hasOfflineStorage) {
                return false;
            }
            const fd = new FormData(form);
            const fields = [];
            for (const [k, v] of fd.entries()) {
                if (k === "csrf" || k === "image" || k === "submit_action" || v instanceof File) {
                    continue;
                }
                fields.push([k, String(v)]);
            }
            const imageFile = imageInput?.files?.[0] || null;
            const actionUrl = form.getAttribute("action") || `${window.location.pathname}${window.location.search}`;
            const titleVal = titleInput ? titleInput.value.trim() : "";

            await addQueueItem({
                actionUrl,
                title: titleVal || "منحة جديدة",
                submitAction: submitAction || "draft",
                fields,
                image: imageFile ? { blob: imageFile, name: imageFile.name, type: imageFile.type } : null,
                createdAt: Date.now(),
                status: "pending",
                errorMessage: "",
            });

            await registerBackgroundSync();
            syncStatusNotice = `تم حفظ «${titleVal || "المنحة"}» محليًا، وستتم مزامنتها تلقائيًا عند توفر الإنترنت.`;

            const isCreatePage = !/\/edit\/?$/.test(window.location.pathname);
            if (isCreatePage) {
                form.reset();
                const requestKey = form.querySelector('input[name="request_key"]');
                if (requestKey) {
                    const bytes = crypto.getRandomValues(new Uint8Array(16));
                    requestKey.value = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
                }
                form.querySelectorAll('[data-dynamic-group="1"]').forEach((el) => el.remove());
                if (activeObjectUrl) {
                    URL.revokeObjectURL(activeObjectUrl);
                    activeObjectUrl = "";
                }
                showImageSrc("", "معاينة صورة البطاقة (نسبة أفقية 2:1):");
                form.querySelectorAll("select").forEach((sel) => sel.dispatchEvent(new Event("almanar:sync")));
                syncExpiryUi();
                syncCardPreview();
            }
            await renderSyncRegion();
            document.getElementById("admin-offline-sync")?.scrollIntoView({ behavior: "smooth", block: "nearest" });
            return true;
        };

        form.addEventListener("submit", async (event) => {
            if (!window.fetch || !window.FormData || !hasOfflineStorage) {
                return;
            }
            event.preventDefault();
            if (form.dataset.saving === "1") return;
            form.dataset.saving = "1";
            const submitAction = event.submitter?.value || "draft";

            if (navigator.onLine === false) {
                try {
                    await queueCurrentFormOffline(submitAction);
                } finally {
                    delete form.dataset.saving;
                }
                return;
            }

            const fd = new FormData(form);
            fd.set("submit_action", submitAction);
            const actionUrl = form.getAttribute("action") || `${window.location.pathname}${window.location.search}`;

            if (event.submitter) {
                event.submitter.disabled = true;
            }

            try {
                const res = await fetch(actionUrl, {
                    method: "POST",
                    body: fd,
                    credentials: "same-origin",
                });
                if (res.redirected) {
                    window.location.href = res.url;
                    return;
                }
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, "text/html");
                const newMain = doc.querySelector("main.admin-wrap");
                const curMain = document.querySelector("main.admin-wrap");
                if (newMain && curMain) {
                    curMain.replaceChildren(...Array.from(newMain.childNodes));
                    if (window.AlmanarSelect && typeof window.AlmanarSelect.enhanceAll === "function") {
                        window.AlmanarSelect.enhanceAll();
                    }
                    initEditorForm();
                    renderSyncRegion();
                    curMain.querySelector(".admin-alert")?.scrollIntoView({ block: "nearest" });
                    return;
                }
                window.location.reload();
            } catch (_) {
                if (event.submitter) {
                    event.submitter.disabled = false;
                }
                await queueCurrentFormOffline(submitAction);
            } finally {
                delete form.dataset.saving;
            }
        });

        syncExpiryUi();
        syncCardPreview();
    };

    const initDashboardSearch = () => {
        const dashForm = document.getElementById("dashboard-search-form");
        const dashResults = document.getElementById("dashboard-scholarships");
        if (!dashForm || !dashResults) {
            return;
        }

        const qInput = dashForm.querySelector('input[name="q"]');
        const statusSelect = dashForm.querySelector('select[name="status"]');
        let dashTimer = 0;
        let dashController = null;

        const buildDashUrl = (pageNumber = 1) => {
            const params = new URLSearchParams();
            if (qInput && qInput.value.trim() !== "") {
                params.set("q", qInput.value.trim());
            }
            if (statusSelect && statusSelect.value !== "") {
                params.set("status", statusSelect.value);
            }
            if (pageNumber > 1) {
                params.set("n", String(pageNumber));
            }
            const action = dashForm.getAttribute("action") || "/manage/dashboard";
            const qs = params.toString();
            return qs ? `${action}?${qs}` : action;
        };

        const fetchDash = async (url, pushHistory = false) => {
            if (navigator.onLine === false) {
                syncStatusNotice = "البحث المباشر وتعديل التصنيفات يتطلبان اتصالًا بالإنترنت؛ يمكنك إضافة المنح محليًا وستتم مزامنتها لاحقًا.";
                renderSyncRegion();
                return;
            }
            if (dashController) {
                dashController.abort();
            }
            dashController = new AbortController();
            const current = dashController;
            dashResults.setAttribute("aria-busy", "true");
            try {
                const response = await fetch(url, {
                    headers: { "X-Requested-With": "almanar-dashboard" },
                    signal: current.signal,
                    credentials: "same-origin",
                });
                if (response.redirected) {
                    window.location.href = response.url;
                    return;
                }
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                dashResults.innerHTML = await response.text();
                if (pushHistory) {
                    window.history.pushState(null, "", url);
                } else {
                    window.history.replaceState(null, "", url);
                }
            } catch (err) {
                if (err && err.name === "AbortError") {
                    return;
                }
                if (navigator.onLine === false || (err && err.name === "TypeError")) {
                    renderSyncRegion();
                    return;
                }
                window.location.href = url;
            } finally {
                if (dashController === current) {
                    dashResults.removeAttribute("aria-busy");
                }
            }
        };

        if (qInput) {
            qInput.addEventListener("input", () => {
                window.clearTimeout(dashTimer);
                dashTimer = window.setTimeout(() => {
                    fetchDash(buildDashUrl(1));
                }, 300);
            });
        }

        if (statusSelect) {
            statusSelect.addEventListener("change", () => {
                window.clearTimeout(dashTimer);
                dashTimer = window.setTimeout(() => fetchDash(buildDashUrl(1)), 350);
            });
        }

        dashForm.addEventListener("submit", (event) => {
            event.preventDefault();
            window.clearTimeout(dashTimer);
            fetchDash(buildDashUrl(1), true);
        });

        dashResults.addEventListener("click", (event) => {
            const link = event.target.closest('nav[aria-label="صفحات المنح"] a');
            if (!link) {
                return;
            }
            event.preventDefault();
            const href = link.getAttribute("href");
            if (href) {
                fetchDash(href, true);
            }
        });
    };

    initEditorForm();
    initDashboardSearch();
    if (syncContainer) {
        renderSyncRegion().then(() => {
            if (navigator.onLine !== false) {
                syncOfflineQueue();
            }
        });
    }

    window.addEventListener("online", () => {
        syncStatusNotice = "";
        syncOfflineQueue();
    });
    window.addEventListener("offline", () => {
        syncStatusNotice = "";
        renderSyncRegion();
    });

    if ("serviceWorker" in navigator) {
        navigator.serviceWorker.addEventListener("message", (event) => {
            if (event.data && event.data.type === "almanar-sync-complete") {
                const n = Number(event.data.count || 0);
                syncStatusNotice = n > 0
                    ? `تمت مزامنة ورفع ${n} ${n === 1 ? "منحة" : "منح"} في الخلفية بنجاح.`
                    : "";
                renderSyncRegion();
                refreshDashboardList();
            }
        });
    }

    document.addEventListener("submit", async (event) => {
        if (event.target && event.target.matches('form[action$="/logout"]')) {
            if (event.target.dataset.logoutReady === "1") return;
            event.preventDefault();
            const items = await getAllQueueItems();
            if (items.length && !window.confirm("توجد منح محفوظة على هذا الجهاز لم تُزامن. تسجيل الخروج سيحذفها من الجهاز. هل تريد المتابعة؟")) return;
            try {
                if (hasOfflineStorage) await withStore("readwrite", (store) => store.clear());
                if ("caches" in window) await caches.delete("almanar-admin-v1");
            } catch (_) {
                alert("تعذّر مسح البيانات المحلية. حاول مرة أخرى.");
                return;
            }
            event.target.dataset.logoutReady = "1";
            event.target.requestSubmit();
            return;
        }
        if (event.target && event.target.matches(".delete-form, .admin-inline-form") && navigator.onLine === false) {
            event.preventDefault();
            syncStatusNotice = "الحذف وإدارة التصنيفات يتطلبان اتصالًا بالإنترنت.";
            renderSyncRegion();
            document.getElementById("admin-offline-sync")?.scrollIntoView({ behavior: "smooth", block: "nearest" });
            return;
        }
        const confirmation = event.submitter?.dataset.confirm;
        if (confirmation && !window.confirm(confirmation)) {
            event.preventDefault();
        }
    });

    document.addEventListener("click", (event) => {
        const toggle = event.target.closest("[data-toggle-password]");
        if (!toggle) {
            return;
        }
        const input = document.getElementById(toggle.dataset.togglePassword);
        if (!input) {
            return;
        }
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        toggle.textContent = show ? "إخفاء" : "إظهار";
        toggle.setAttribute("aria-pressed", show ? "true" : "false");
        toggle.setAttribute("aria-label", show ? "إخفاء كلمة المرور" : "إظهار كلمة المرور");
    });
})();
