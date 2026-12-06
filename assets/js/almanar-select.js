(() => {
    const createSvg = (pathD, cls) => {
        const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
        svg.setAttribute("viewBox", "0 0 24 24");
        svg.setAttribute("width", "18");
        svg.setAttribute("height", "18");
        svg.setAttribute("fill", "none");
        svg.setAttribute("stroke", "currentColor");
        svg.setAttribute("stroke-width", "2.2");
        svg.setAttribute("stroke-linecap", "round");
        svg.setAttribute("stroke-linejoin", "round");
        svg.setAttribute("aria-hidden", "true");
        svg.setAttribute("class", cls);
        const polyline = document.createElementNS("http://www.w3.org/2000/svg", "polyline");
        polyline.setAttribute("points", pathD);
        svg.appendChild(polyline);
        return svg;
    };

    const instances = new Set();

    const closeAll = (except = null) => {
        for (const inst of instances) {
            if (inst.root !== except) {
                inst.setOpen(false);
            }
        }
    };

    const enhanceSelect = (select) => {
        if (!select || select.dataset.enhanced === "1") {
            return;
        }
        select.dataset.enhanced = "1";

        const root = document.createElement("div");
        root.className = "almanar-select";
        root.dataset.open = "false";

        const trigger = document.createElement("button");
        trigger.type = "button";
        trigger.className = "almanar-select-btn";
        trigger.setAttribute("aria-haspopup", "listbox");
        trigger.setAttribute("aria-expanded", "false");

        const labelSpan = document.createElement("span");
        labelSpan.className = "almanar-select-label";
        trigger.appendChild(labelSpan);
        trigger.appendChild(createSvg("6 9 12 15 18 9", "almanar-select-chevron"));

        const menu = document.createElement("ul");
        menu.className = "almanar-select-menu";
        menu.setAttribute("role", "listbox");
        menu.tabIndex = -1;

        const optionEls = [];
        let focusedIndex = -1;

        const syncDisplay = () => {
            const selectedOpt = select.options[select.selectedIndex] || select.options[0];
            labelSpan.textContent = selectedOpt ? selectedOpt.textContent.trim() : "";
            root.classList.toggle("has-value", select.value !== "");
            optionEls.forEach((li, idx) => {
                const isSel = idx === select.selectedIndex;
                li.classList.toggle("is-selected", isSel);
                li.setAttribute("aria-selected", isSel ? "true" : "false");
            });
        };

        const setFocusIndex = (next) => {
            if (!optionEls.length) {
                return;
            }
            const bounded = Math.max(0, Math.min(optionEls.length - 1, next));
            focusedIndex = bounded;
            optionEls.forEach((li, idx) => li.classList.toggle("is-focused", idx === bounded));
            optionEls[bounded].scrollIntoView({ block: "nearest" });
        };

        const setOpen = (open) => {
            const isOpen = Boolean(open);
            if (isOpen) {
                closeAll(root);
                const rect = trigger.getBoundingClientRect();
                const spaceBelow = window.innerHeight - rect.bottom;
                const spaceAbove = rect.top;
                root.classList.toggle("is-dropup", spaceBelow < 240 && spaceAbove > spaceBelow);
                setFocusIndex(Math.max(0, select.selectedIndex));
            }
            root.dataset.open = isOpen ? "true" : "false";
            trigger.setAttribute("aria-expanded", isOpen ? "true" : "false");
        };

        const chooseOption = (idx) => {
            if (idx < 0 || idx >= select.options.length) {
                return;
            }
            const changed = select.selectedIndex !== idx;
            select.selectedIndex = idx;
            syncDisplay();
            setOpen(false);
            trigger.focus();
            if (changed) {
                select.dispatchEvent(new Event("change", { bubbles: true }));
            }
        };

        Array.from(select.options).forEach((opt, idx) => {
            const li = document.createElement("li");
            li.className = "almanar-select-option";
            li.setAttribute("role", "option");
            li.dataset.value = opt.value;

            const text = document.createElement("span");
            text.textContent = opt.textContent.trim();
            li.appendChild(text);
            li.appendChild(createSvg("20 6 9 17 4 12", "almanar-select-check"));

            li.addEventListener("click", (event) => {
                event.preventDefault();
                event.stopPropagation();
                chooseOption(idx);
            });
            menu.appendChild(li);
            optionEls.push(li);
        });

        select.classList.add("almanar-select-native");
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");
        select.parentNode.insertBefore(root, select);
        root.appendChild(select);
        root.appendChild(trigger);
        root.appendChild(menu);

        syncDisplay();
        instances.add({ root, setOpen });

        const labelEl = select.closest("label") || (select.id ? document.querySelector(`label[for="${CSS.escape(select.id)}"]`) : null);
        if (labelEl) {
            labelEl.addEventListener("click", (event) => {
                if (event.target.closest(".almanar-select")) {
                    return;
                }
                event.preventDefault();
                setOpen(root.dataset.open !== "true");
                trigger.focus();
            });
        }

        trigger.addEventListener("click", (event) => {
            event.preventDefault();
            event.stopPropagation();
            setOpen(root.dataset.open !== "true");
        });

        trigger.addEventListener("keydown", (event) => {
            const isOpen = root.dataset.open === "true";
            if (event.key === "ArrowDown") {
                event.preventDefault();
                if (!isOpen) {
                    setOpen(true);
                } else {
                    setFocusIndex(focusedIndex + 1);
                }
            } else if (event.key === "ArrowUp") {
                event.preventDefault();
                if (!isOpen) {
                    setOpen(true);
                } else {
                    setFocusIndex(focusedIndex - 1);
                }
            } else if (event.key === "Home" && isOpen) {
                event.preventDefault();
                setFocusIndex(0);
            } else if (event.key === "End" && isOpen) {
                event.preventDefault();
                setFocusIndex(optionEls.length - 1);
            } else if ((event.key === "Enter" || event.key === " ") && isOpen) {
                event.preventDefault();
                chooseOption(focusedIndex >= 0 ? focusedIndex : select.selectedIndex);
            } else if (event.key === "Escape" && isOpen) {
                event.preventDefault();
                setOpen(false);
            } else if (event.key === "Tab" && isOpen) {
                setOpen(false);
            }
        });

        select.addEventListener("change", syncDisplay);
        select.addEventListener("almanar:sync", syncDisplay);
    };

    document.addEventListener("click", (event) => {
        if (!event.target.closest(".almanar-select")) {
            closeAll();
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            closeAll();
        }
    });

    window.AlmanarSelect = {
        enhanceAll(container = document) {
            container.querySelectorAll("select").forEach(enhanceSelect);
        },
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => window.AlmanarSelect.enhanceAll());
    } else {
        window.AlmanarSelect.enhanceAll();
    }
})();
