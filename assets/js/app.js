(() => {
    const open = document.querySelector("[data-open-chat]");
    const close = document.querySelector("[data-close-chat]");
    const chat = document.querySelector("[data-chat]");
    const form = document.querySelector("[data-chat-form]");
    const input = document.querySelector("[data-chat-input]");
    const log = document.querySelector("[data-chat-log]");
    const status = document.querySelector("[data-chat-status]");
    const mic = document.querySelector("[data-mic]");
    if (!chat || !form || !input || !log) return;

    const show = (value) => {
        chat.hidden = !value;
        if (open) open.hidden = value;
        if (value) input.focus();
    };
    open?.addEventListener("click", () => show(true));
    close?.addEventListener("click", () => show(false));

    const append = (text, mine) => {
        const node = document.createElement("div");
        node.className = mine ? "me" : "ai";
        node.textContent = text;
        log.appendChild(node);
        log.scrollTop = log.scrollHeight;
    };

    const count = () => {
        if (status) status.textContent = input.value.length ? input.value.length + " ตัวอักษร" : "";
    };
    input.addEventListener("input", () => {
        input.style.height = "auto";
        input.style.height = Math.min(input.scrollHeight, 160) + "px";
        count();
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        const text = input.value.trim();
        if (!text) return;
        append(text, true);
        input.value = "";
        count();
        const body = new FormData(form);
        body.set("message", text);
        try {
            const response = await fetch(form.action, { method: "POST", body, headers: { Accept: "application/json" } });
            const data = await response.json();
            append(data.reply || "ตอบกลับไม่ได้ในตอนนี้ค่ะ", false);
        } catch (error) {
            append("ส่งข้อความไม่สำเร็จ ลองใหม่อีกครั้งค่ะ", false);
        }
    });

    input.addEventListener("keydown", (event) => {
        if (event.key === "Enter" && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    document.querySelectorAll("[data-prompt]").forEach((button) => {
        button.addEventListener("click", () => {
            input.value = button.getAttribute("data-prompt") || "";
            form.requestSubmit();
        });
    });

    let recognition = null;
    mic?.addEventListener("click", () => {
        const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!Speech) {
            append("เบราว์เซอร์นี้ยังไม่รองรับการพิมพ์ด้วยเสียง แนะนำให้ใช้ Google Chrome หรือ Microsoft Edge ค่ะ", false);
            return;
        }
        if (recognition) {
            recognition.stop();
            recognition = null;
            mic.classList.remove("on");
            return;
        }
        recognition = new Speech();
        recognition.lang = "th-TH";
        recognition.continuous = true;
        recognition.interimResults = true;
        const base = input.value;
        recognition.onresult = (event) => {
            let finalText = "";
            let interim = "";
            for (let i = 0; i < event.results.length; i += 1) {
                const piece = event.results[i][0].transcript;
                if (event.results[i].isFinal) finalText += piece;
                else interim += piece;
            }
            input.value = (base + " " + finalText + interim).trim();
            count();
        };
        recognition.onerror = (event) => {
            if (event.error === "not-allowed") {
                append("ไม่ได้รับอนุญาตให้ใช้ไมโครโฟน กรุณาอนุญาตการเข้าถึงไมโครโฟนในเบราว์เซอร์ค่ะ", false);
            }
        };
        recognition.onend = () => {
            recognition = null;
            mic.classList.remove("on");
        };
        recognition.start();
        mic.classList.add("on");
    });
})();

(() => {
    let overlay = null;
    let timer = null;
    let stepTimer = null;

    const build = () => {
        overlay = document.createElement("div");
        overlay.className = "busy-overlay";
        overlay.hidden = true;
        overlay.setAttribute("role", "alertdialog");
        overlay.setAttribute("aria-live", "polite");
        overlay.innerHTML =
            '<div class="busy-box">' +
            '<div class="busy-spin" aria-hidden="true"></div>' +
            '<p class="busy-title"></p>' +
            '<div class="busy-step"></div>' +
            '<div class="busy-bar" aria-hidden="true"></div>' +
            '<div class="busy-meta">ผ่านไป <span class="busy-time">0:00</span> นาที</div>' +
            '<div class="busy-warn">กรุณาอย่าปิดหรือรีเฟรชหน้านี้จนกว่าจะเสร็จ</div>' +
            "</div>";
        document.body.appendChild(overlay);
    };

    const show = (form) => {
        if (!overlay) build();
        const steps = (form.dataset.busySteps || "กำลังดำเนินการ").split("|");
        const stepEl = overlay.querySelector(".busy-step");
        const timeEl = overlay.querySelector(".busy-time");
        const warnEl = overlay.querySelector(".busy-warn");
        overlay.querySelector(".busy-title").textContent = form.dataset.busyOverlay || "กำลังดำเนินการ";
        warnEl.textContent = "กรุณาอย่าปิดหรือรีเฟรชหน้านี้จนกว่าจะเสร็จ";
        stepEl.textContent = steps[0] + "…";
        timeEl.textContent = "0:00";
        overlay.hidden = false;
        const start = Date.now();
        let index = 0;
        timer = setInterval(() => {
            const seconds = Math.floor((Date.now() - start) / 1000);
            timeEl.textContent = Math.floor(seconds / 60) + ":" + String(seconds % 60).padStart(2, "0");
            if (seconds === 90) warnEl.textContent = "ใช้เวลานานกว่าปกติ (เครือข่ายช้าหรือ migration ใหญ่) ระบบยังทำงานอยู่ กรุณารอ";
            if (seconds === 320) warnEl.textContent = "เกินเวลาที่กำหนด หากหน้าไม่เปลี่ยนให้เปิดหน้าอัปเดตระบบใหม่เพื่อดูผลล่าสุด";
        }, 1000);
        // ขยับขั้นทุก ~6 วินาทีแล้วค้างที่ขั้นสุดท้าย
        stepTimer = setInterval(() => {
            if (index >= steps.length - 1) return;
            index += 1;
            stepEl.classList.add("is-fading");
            setTimeout(() => {
                stepEl.textContent = steps[index] + "…";
                stepEl.classList.remove("is-fading");
            }, 300);
        }, 6000);
        // ปิดปุ่มหลังเบราว์เซอร์ส่งฟอร์มแล้ว เพื่อกันกดซ้ำ
        document.querySelectorAll("form[data-busy-overlay] button").forEach((button) => {
            button.disabled = true;
        });
    };

    const hide = () => {
        clearInterval(timer);
        clearInterval(stepTimer);
        if (overlay) overlay.hidden = true;
        document.querySelectorAll("form[data-busy-overlay] button").forEach((button) => {
            button.disabled = false;
        });
    };

    document.addEventListener("submit", (event) => {
        const button = event.submitter && event.submitter.dataset.confirm ? event.submitter : null;
        const form = button ? null : event.target.closest("form[data-confirm]");
        const message = button ? button.dataset.confirm : form?.dataset.confirm;
        if ((button || form) && !window.confirm(message || "ยืนยัน?")) {
            event.preventDefault();
        }
    });

    document.addEventListener("submit", (event) => {
        const form = event.target.closest("form[data-busy-overlay]");
        if (!form) return;
        setTimeout(() => {
            if (!event.defaultPrevented) show(form);
        }, 0);
    });

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) hide();
    });
})();

(() => {
    const nav = document.getElementById("app-nav");
    const toggle = document.querySelector("[data-nav-toggle]");
    const backdrop = document.querySelector(".nav-backdrop");
    if (!nav || !toggle) return;
    const small = window.matchMedia("(max-width: 980px)");
    const set = (open) => {
        document.body.classList.toggle("nav-open", open);
        toggle.setAttribute("aria-expanded", open ? "true" : "false");
        if (backdrop) backdrop.hidden = !open;
        if (open) nav.querySelector("nav a.active, nav a")?.focus({ preventScroll: true });
    };

    // จอกว้าง: ยุบเมนูเหลือแถบไอคอน จอเล็ก: เปิดเมนูแบบเลื่อนเข้า
    const root = document.documentElement;
    const save = (key, value) => { try { localStorage.setItem(key, value); } catch (error) { /* ใช้งานต่อได้โดยไม่จำค่า */ } };
    const sync = () => {
        const rail = !small.matches && root.classList.contains("nav-rail");
        const label = small.matches ? "เปิดเมนู" : rail ? "ขยายเมนู" : "ยุบเมนู";
        toggle.setAttribute("aria-label", label);
        toggle.title = label;
        toggle.setAttribute("aria-expanded", small.matches || rail ? "false" : "true");
        nav.querySelectorAll("nav a").forEach((link) => {
            if (rail) link.title = link.textContent.trim();
            else link.removeAttribute("title");
        });
    };
    toggle.addEventListener("click", () => {
        if (small.matches) { set(!document.body.classList.contains("nav-open")); return; }
        save("vec_nav_rail", root.classList.toggle("nav-rail") ? "1" : "0");
        sync();
    });
    // จอเล็ก: เลื่อนแถบแท็บตั้งค่าให้เห็นแท็บที่เปิดอยู่
    const tabs = document.querySelector(".settings-tabs");
    const current = tabs?.querySelector(".on");
    if (current) tabs.scrollLeft = current.offsetLeft - (tabs.clientWidth - current.offsetWidth) / 2;

    const groups = [...nav.querySelectorAll("[data-nav-group]")];
    groups.forEach((group) => {
        const button = group.querySelector(".nav-label");
        button.addEventListener("click", () => {
            button.setAttribute("aria-expanded", group.classList.toggle("closed") ? "false" : "true");
            save("vec_nav_closed", groups.filter((item) => item.classList.contains("closed")).map((item) => item.dataset.navGroup).join(","));
        });
    });
    sync();
    document.querySelectorAll("[data-nav-close]").forEach((node) => node.addEventListener("click", () => set(false)));
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && document.body.classList.contains("nav-open")) { set(false); toggle.focus(); }
    });
    small.addEventListener("change", () => { set(false); sync(); });
})();
