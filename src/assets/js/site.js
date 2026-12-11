// Nautischer Verein Rostock: progressive enhancement only. Every page works without this file.

/* ---------- Navigation: inline when the row fits, a popover when it does not ---------- */
function initNav() {
  const header = document.querySelector("[data-header]");
  if (!header) return;
  const inner = header.querySelector("[data-header-inner]");
  const menu = header.querySelector("#site-menu");
  let lastWidth = 0;

  const layout = () => {
    const width = inner.clientWidth;
    const wasWide = header.classList.contains("is-wide");
    // Collapsed: only re-measure when the header has grown (avoids thrashing).
    if (!wasWide && width <= lastWidth) { lastWidth = width; return; }
    lastWidth = width;
    const wasOpen = menu.matches(":popover-open");
    header.classList.add("is-measuring", "is-wide");
    menu.removeAttribute("popover");
    const fits = inner.scrollWidth <= inner.clientWidth;
    if (!fits) {
      header.classList.remove("is-wide");
      menu.setAttribute("popover", "auto");
      if (wasOpen) menu.showPopover();
    }
    requestAnimationFrame(() => header.classList.remove("is-measuring"));
  };

  // The button says what it will do: open, or close while the menu is open
  const label = header.querySelector("[data-menu-label]");
  if (label) {
    const open = label.textContent;
    menu.addEventListener("toggle", (e) => { label.textContent = e.newState === "open" ? label.dataset.close : open; });
  }

  const ro = new ResizeObserver(layout);
  ro.observe(header);
  ro.observe(menu);
  document.fonts?.ready.then(layout);
}

/* ---------- Feature stack: mark the step whose photograph is in view ---------- */
function initStack() {
  document.querySelectorAll("[data-stack]").forEach((stack) => {
    const steps = [...stack.querySelectorAll("[data-step]")];
    const frames = [...stack.querySelectorAll("[data-frame]")];
    if (!steps.length || !frames.length) return;
    stack.classList.add("is-live");
    const set = (i) => steps.forEach((s, j) => s.classList.toggle("is-active", i === j));
    set(0);
    const io = new IntersectionObserver(
      (entries) => {
        entries.forEach((e) => { if (e.isIntersecting) set(frames.indexOf(e.target)); });
      },
      { rootMargin: "-45% 0px -45% 0px" }
    );
    frames.forEach((f) => io.observe(f));
  });
}

/* ---------- Forms ----------
 * Validate on blur and submit, clear on input, focus the first invalid field.
 * With an endpoint (data-endpoint) the form posts there. Without one, it opens
 * the visitor's e-mail program with the message prepared, and says so.
 */
function initForms() {
  document.querySelectorAll("form[data-form]").forEach((form) => {
    const status = form.querySelector("[data-status]");
    const msgs = JSON.parse(form.dataset.messages || "{}");
    const fields = [...form.querySelectorAll("input, textarea, select")].filter((f) => f.name && f.type !== "hidden" && !f.closest(".hp"));

    const errorEl = (f) => {
      const id = f.type === "radio" ? `${f.name}-error` : `${f.id}-error`;
      return form.querySelector(`#${CSS.escape(id)}`);
    };
    const message = (f) => {
      if (f.validity.valueMissing) return f.dataset.missing || msgs.missing;
      if (f.validity.typeMismatch) return f.dataset.mismatch || msgs.mismatch;
      if (f.validity.patternMismatch) return f.dataset.mismatch || msgs.mismatch;
      return f.validationMessage;
    };
    const show = (f) => {
      const ok = f.checkValidity();
      const group = f.type === "radio" ? form.querySelectorAll(`input[name="${f.name}"]`) : [f];
      group.forEach((g) => g.setAttribute("aria-invalid", String(!ok)));
      const el = errorEl(f);
      if (el) el.textContent = ok ? "" : message(f);
      return ok;
    };
    const clear = (f) => {
      if (f.getAttribute("aria-invalid") === "true" && f.checkValidity()) show(f);
    };

    fields.forEach((f) => {
      f.addEventListener("blur", () => { if (f.dataset.touched) show(f); });
      f.addEventListener("input", () => { f.dataset.touched = "1"; clear(f); });
      f.addEventListener("change", () => { f.dataset.touched = "1"; if (f.type === "radio" || f.type === "checkbox") show(f); });
    });

    form.setAttribute("novalidate", "");
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      const invalid = fields.filter((f) => !show(f));
      if (invalid.length) {
        status.textContent = msgs.fix || "";
        invalid[0].focus();
        return;
      }
      if (form.querySelector(".hp input")?.value) return; // spam trap
      const button = form.querySelector('button[type="submit"]');
      const data = new FormData(form);
      data.delete("website");

      const endpoint = form.dataset.endpoint;
      if (!endpoint) {
        const lines = [];
        for (const [k, v] of data.entries()) {
          if (!String(v).trim()) continue;
          const label = form.querySelector(`[name="${CSS.escape(k)}"]`)?.dataset.label || k;
          lines.push(`${label}: ${v}`);
        }
        const href = `mailto:${form.dataset.mailto}?subject=${encodeURIComponent(form.dataset.subject)}&body=${encodeURIComponent(lines.join("\n"))}`;
        status.textContent = msgs.mailto || "";
        window.location.href = href;
        return;
      }

      button.disabled = true;
      button.setAttribute("aria-busy", "true");
      status.textContent = msgs.sending || "";
      try {
        const res = await fetch(endpoint, { method: "POST", body: data, headers: { Accept: "application/json" } });
        if (!res.ok) throw new Error(String(res.status));
        form.reset();
        status.textContent = msgs.sent || "";
      } catch {
        status.textContent = msgs.failed || "";
      } finally {
        button.disabled = false;
        button.removeAttribute("aria-busy");
      }
    });
  });
}

// Popover polyfill only where the browser lacks it
if (!Object.hasOwn(HTMLElement.prototype, "popover")) {
  import("https://cdn.jsdelivr.net/npm/@oddbird/popover-polyfill@0.6.1/dist/popover.min.js").catch(() => {});
}

initNav();
initStack();
initForms();
