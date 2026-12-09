/*!
 * Aurelia Grand — front-end behaviour (vanilla ES2020, no dependencies).
 * Every module is attached to data-ag-* hooks. The server stays authoritative:
 * prices, availability and permissions are always recomputed server-side.
 */
(() => {
  'use strict';

  const AG = (window.AG = window.AG || {});

  // ======================================================================
  // Core helpers
  // ======================================================================
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || '';
  /** App base path without a trailing slash: '' at a domain root, '/folder' in a sub-folder. */
  const appBase = () => meta('app-base').replace(/\/+$/, '');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const SYMBOL = '৳';
  const money = (n, decimals = false, symbol = SYMBOL) => {
    const v = Number(n) || 0;
    const s = v.toLocaleString('en-US', { minimumFractionDigits: decimals ? 2 : 0, maximumFractionDigits: decimals ? 2 : 0 });
    return `${symbol} ${s}`;
  };

  const debounce = (fn, ms = 250) => {
    let t;
    return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
  };

  /** Fetch wrapper: JSON in/out, CSRF header, consistent {ok,message,data,status}. */
  async function api(url, { method = 'GET', body = null, params = null } = {}) {
    let target = url;
    if (params) {
      const qs = new URLSearchParams();
      Object.entries(params).forEach(([k, v]) => {
        if (Array.isArray(v)) v.forEach((x) => qs.append(`${k}[]`, x));
        else if (v !== undefined && v !== null) qs.append(k, v);
      });
      target += (target.includes('?') ? '&' : '?') + qs.toString();
    }
    const headers = { 'X-Requested-With': 'fetch', Accept: 'application/json', 'X-CSRF-Token': meta('csrf-token') };
    let payload = body;
    if (body && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      payload = JSON.stringify(body);
    }
    let res;
    try {
      res = await fetch(target, { method, headers, body: method === 'GET' ? undefined : payload, credentials: 'same-origin' });
    } catch (e) {
      return { ok: false, status: 0, message: 'We could not reach the server. Please check your connection and try again.', data: {} };
    }
    let json = null;
    try { json = await res.json(); } catch (e) { /* non-JSON */ }
    if (!json) {
      return { ok: false, status: res.status, message: res.status === 403 ? 'Your session may have expired. Please refresh the page and try again.' : 'Something went wrong. Please try again.', data: {} };
    }
    return { ok: !!json.ok && res.ok, status: res.status, message: json.message || '', data: json.data || {} };
  }

  AG.api = api;
  AG.money = money;

  // ======================================================================
  // Toasts (flash messages + async feedback)
  // ======================================================================
  const TOAST_ICONS = {
    success: '<path d="M20 6 9 17l-5-5"/>',
    error: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    warning: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
  };

  function toast(type, message, timeout = 5200) {
    if (!message) return;
    let host = $('[data-ag-toasts]');
    if (!host) {
      host = document.createElement('div');
      host.className = 'ag-toasts';
      host.setAttribute('aria-live', 'polite');
      host.dataset.agToasts = '';
      document.body.appendChild(host);
    }
    const kind = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
    const el = document.createElement('div');
    el.className = `ag-toast ag-toast--${kind === 'warning' ? 'error' : kind}`;
    el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    el.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="mt-0.5 h-4 w-4 shrink-0 text-brass" aria-hidden="true">${TOAST_ICONS[kind]}</svg>
      <p class="flex-1">${esc(message)}</p>
      <button type="button" class="-mr-1 -mt-0.5 opacity-60 hover:opacity-100" aria-label="Dismiss"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="h-4 w-4" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>`;
    host.appendChild(el);
    requestAnimationFrame(() => el.classList.add('is-visible'));
    const close = () => { el.classList.remove('is-visible'); setTimeout(() => el.remove(), 350); };
    el.querySelector('button').addEventListener('click', close);
    if (timeout && kind !== 'error') setTimeout(close, timeout);
    else if (timeout) setTimeout(close, timeout * 2);
  }
  AG.toast = toast;

  function initFlashes() {
    const node = $('#ag-flashes');
    if (node) {
      try { (JSON.parse(node.textContent || '[]') || []).forEach((f) => toast(f.type, f.message)); } catch (e) { /* ignore */ }
    }
    // Toast queued before a client-side reload
    const queued = sessionStorage.getItem('ag-toast');
    if (queued) {
      sessionStorage.removeItem('ag-toast');
      try { const t = JSON.parse(queued); toast(t.type, t.message); } catch (e) { /* ignore */ }
    }
  }

  const reloadWithToast = (type, message) => {
    if (message) sessionStorage.setItem('ag-toast', JSON.stringify({ type, message }));
    window.location.reload();
  };

  // ======================================================================
  // Button loading state
  // ======================================================================
  const SPINNER = '<svg class="ag-spinner" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.22-8.56"/></svg>';

  function setLoading(btn, on) {
    if (!btn) return;
    if (on) {
      if (btn.classList.contains('is-loading')) return;
      btn.dataset.agLabel = btn.innerHTML;
      btn.style.minWidth = `${btn.offsetWidth}px`;
      btn.classList.add('is-loading');
      btn.setAttribute('aria-busy', 'true');
      btn.disabled = true;
      btn.innerHTML = SPINNER + '<span class="sr-only">Working…</span>';
    } else {
      if (!btn.classList.contains('is-loading')) return;
      btn.classList.remove('is-loading');
      btn.removeAttribute('aria-busy');
      btn.disabled = false;
      btn.innerHTML = btn.dataset.agLabel || btn.innerHTML;
      btn.style.minWidth = '';
    }
  }
  AG.setLoading = setLoading;

  // ======================================================================
  // Dialogs: drawers and modals (focus trap, ESC, overlay, restore focus)
  // ======================================================================
  const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
  const stack = [];
  let overlay = null;

  function getOverlay() {
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.className = 'ag-overlay';
      overlay.hidden = true;
      overlay.addEventListener('click', () => stack.length && closeDialog(stack[stack.length - 1]));
      document.body.appendChild(overlay);
    }
    return overlay;
  }

  function openDialog(el, opener = null) {
    if (!el || stack.includes(el)) return;
    el._agOpener = opener || document.activeElement;
    const ov = getOverlay();
    ov.hidden = false;
    el.hidden = false;
    stack.push(el);
    document.body.classList.add('ag-locked');
    requestAnimationFrame(() => {
      ov.classList.add('is-open');
      el.classList.add('is-open');
    });
    const focusTarget = $('[autofocus]', el) || $$(FOCUSABLE, el).find((n) => !n.closest('[hidden]')) || el;
    if (focusTarget === el) el.setAttribute('tabindex', '-1');
    setTimeout(() => focusTarget.focus({ preventScroll: true }), reducedMotion ? 0 : 60);
  }

  function closeDialog(el) {
    const i = stack.indexOf(el);
    if (i === -1) return;
    stack.splice(i, 1);
    el.classList.remove('is-open');
    const done = () => { if (!el.classList.contains('is-open')) el.hidden = true; };
    reducedMotion ? done() : setTimeout(done, 380);
    if (!stack.length) {
      overlay?.classList.remove('is-open');
      setTimeout(() => { if (!stack.length && overlay) overlay.hidden = true; }, reducedMotion ? 0 : 300);
      document.body.classList.remove('ag-locked');
    }
    // Server-opened drawers: tidy the URL so a refresh does not reopen them.
    if (el.dataset.agCloseHref) {
      try { history.replaceState(null, '', el.dataset.agCloseHref); } catch (e) { /* ignore */ }
    }
    el._agOpener?.focus?.({ preventScroll: true });
  }
  AG.openDialog = openDialog;
  AG.closeDialog = closeDialog;

  function initDialogs() {
    document.addEventListener('click', (e) => {
      const opener = e.target.closest('[data-ag-open]');
      if (opener) {
        e.preventDefault();
        openDialog($(opener.dataset.agOpen), opener);
        return;
      }
      const closer = e.target.closest('[data-ag-close]');
      if (closer) {
        const dlg = closer.closest('.ag-drawer, .ag-modal');
        if (dlg) { e.preventDefault(); closeDialog(dlg); }
      }
    });
    document.addEventListener('keydown', (e) => {
      if (!stack.length) return;
      const top = stack[stack.length - 1];
      if (e.key === 'Escape') { e.preventDefault(); closeDialog(top); return; }
      if (e.key === 'Tab') {
        const nodes = $$(FOCUSABLE, top).filter((n) => n.offsetParent !== null || n === document.activeElement);
        if (!nodes.length) return;
        const first = nodes[0];
        const last = nodes[nodes.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
    $$('[data-ag-autoopen]').forEach((el) => openDialog(el, null));
  }

  /** Promise-based confirm dialog styled like the rest of the site. */
  function confirmDialog(message, { okText = 'Continue', danger = false } = {}) {
    return new Promise((resolve) => {
      const el = document.createElement('div');
      el.className = 'ag-modal';
      el.setAttribute('role', 'alertdialog');
      el.setAttribute('aria-modal', 'true');
      el.hidden = true;
      const id = `agc-${Date.now()}`;
      el.setAttribute('aria-labelledby', id);
      el.innerHTML = `<div class="p-7">
          <p id="${id}" class="font-display text-[26px] leading-snug">${esc(message)}</p>
          <div class="mt-7 flex flex-wrap justify-end gap-2">
            <button type="button" class="ag-btn ag-btn--ghost" data-r="0">Go back</button>
            <button type="button" class="ag-btn ${danger ? 'ag-btn--danger' : 'ag-btn--primary'}" data-r="1">${esc(okText)}</button>
          </div></div>`;
      document.body.appendChild(el);
      let answered = false;
      const finish = (v) => {
        if (answered) return;
        answered = true;
        closeDialog(el);
        setTimeout(() => el.remove(), 420);
        resolve(v);
      };
      el.addEventListener('click', (e) => { const b = e.target.closest('[data-r]'); if (b) finish(b.dataset.r === '1'); });
      // ESC / overlay close resolves false
      const obs = new MutationObserver(() => { if (!el.classList.contains('is-open') && !answered && !stack.includes(el)) finish(false); });
      obs.observe(el, { attributes: true, attributeFilter: ['class'] });
      openDialog(el);
      setTimeout(() => $('[data-r="1"]', el)?.focus(), 80);
    });
  }
  AG.confirm = confirmDialog;

  // ======================================================================
  // Navigation: header, user menu, mobile nav, admin sidebar
  // ======================================================================
  function initHeader() {
    const header = $('[data-ag-header]');
    if (!header || header.dataset.agHeader !== 'transparent') return;
    const update = () => {
      const solid = window.scrollY > 40 || document.body.classList.contains('ag-nav-open');
      header.classList.toggle('is-solid', solid);
      header.classList.toggle('is-transparent', !solid);
    };
    update();
    window.addEventListener('scroll', update, { passive: true });
  }

  function initMenus() {
    $$('[data-ag-menu]').forEach((menu) => {
      const btn = $('[data-ag-menu-toggle]', menu);
      const panel = $('[data-ag-menu-panel]', menu);
      if (!btn || !panel) return;
      const set = (open) => {
        panel.classList.toggle('hidden', !open);
        btn.setAttribute('aria-expanded', String(open));
      };
      btn.addEventListener('click', (e) => { e.stopPropagation(); set(panel.classList.contains('hidden')); });
      document.addEventListener('click', (e) => { if (!menu.contains(e.target)) set(false); });
      menu.addEventListener('keydown', (e) => { if (e.key === 'Escape') { set(false); btn.focus(); } });
    });
  }

  function initMobileNav() {
    const nav = $('[data-ag-mobile-nav]');
    if (!nav) return;
    const openBtn = $('[data-ag-mobile-open]');
    const set = (open) => {
      nav.classList.toggle('hidden', !open);
      nav.classList.toggle('flex', open);
      document.body.classList.toggle('ag-locked', open);
      openBtn?.setAttribute('aria-expanded', String(open));
      if (open) $('[data-ag-mobile-close]', nav)?.focus();
      else openBtn?.focus();
    };
    openBtn?.addEventListener('click', () => set(true));
    $('[data-ag-mobile-close]', nav)?.addEventListener('click', () => set(false));
    $$('[data-ag-mobile-link]', nav).forEach((a) => a.addEventListener('click', () => set(false)));
    nav.addEventListener('keydown', (e) => { if (e.key === 'Escape') set(false); });
  }

  function initAdminSidebar() {
    const side = $('[data-ag-admin-sidebar]');
    if (!side) return;
    const backdrop = $('[data-ag-admin-backdrop]');
    const set = (open) => {
      side.classList.toggle('-translate-x-full', !open);
      backdrop?.classList.toggle('hidden', !open);
      document.body.classList.toggle('ag-locked', open);
      if (open) $('[data-ag-admin-close]', side)?.focus();
    };
    $('[data-ag-admin-open]')?.addEventListener('click', () => set(true));
    $('[data-ag-admin-close]', side)?.addEventListener('click', () => set(false));
    backdrop?.addEventListener('click', () => set(false));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !side.classList.contains('-translate-x-full') && window.innerWidth < 1024) set(false); });
  }

  // ======================================================================
  // Form controls
  // ======================================================================
  function initCounters(root = document) {
    $$('[data-ag-counter]', root).forEach((c) => {
      if (c._agInit) return;
      c._agInit = true;
      const input = $('input, output', c);
      const min = Number(c.dataset.min ?? 0);
      const max = Number(c.dataset.max ?? 99);
      const [dec, inc] = $$('button[data-step]', c);
      const sync = () => {
        const v = Number(input.value) || 0;
        if (dec) dec.disabled = v <= min;
        if (inc) inc.disabled = v >= max;
      };
      $$('button[data-step]', c).forEach((b) => b.addEventListener('click', () => {
        const v = Math.min(max, Math.max(min, (Number(input.value) || 0) + Number(b.dataset.step)));
        if (String(v) !== input.value) {
          input.value = v;
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        sync();
      }));
      c._agSync = sync;
      sync();
    });
  }

  function initRadioCards() {
    document.addEventListener('change', (e) => {
      const input = e.target;
      if (input.type !== 'radio' || !input.closest('[data-ag-radio-card]')) return;
      $$(`input[type="radio"][name="${CSS.escape(input.name)}"]`).forEach((r) => {
        r.closest('[data-ag-radio-card]')?.classList.toggle('is-selected', r.checked);
      });
    });
  }

  function initToggles() {
    $$('[data-ag-toggle]').forEach((btn) => {
      const target = $(btn.dataset.agToggle);
      if (!target) return;
      btn.addEventListener('click', () => {
        const open = target.classList.toggle('hidden') === false;
        btn.setAttribute('aria-expanded', String(open));
      });
    });
    $$('[data-ag-focus]').forEach((a) => a.addEventListener('click', () => {
      const t = $(a.dataset.agFocus);
      if (!t) return;
      const panel = t.closest('.hidden');
      if (panel) { panel.classList.remove('hidden'); $(`[data-ag-toggle="#${panel.id}"]`)?.setAttribute('aria-expanded', 'true'); }
      setTimeout(() => t.focus(), 50);
    }));
  }

  function initAutosubmit() {
    document.addEventListener('change', (e) => {
      const el = e.target;
      const hook = el.closest('[data-ag-autosubmit]');
      if (!hook) return;
      const form = hook.tagName === 'FORM' ? hook : el.form;
      if (!form) return;
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else form.submit();
    });
  }

  function initTabs() {
    $$('[data-ag-tabs]').forEach((wrap) => {
      const tabs = $$('[role="tab"]', wrap);
      const select = (tab, focus = true) => {
        tabs.forEach((t) => {
          const on = t === tab;
          t.setAttribute('aria-selected', String(on));
          t.tabIndex = on ? 0 : -1;
          const panel = document.getElementById(t.getAttribute('aria-controls'));
          if (panel) panel.hidden = !on;
        });
        if (focus) tab.focus();
        try { history.replaceState(null, '', `#${tab.id.replace(/^tab-/, '')}`); } catch (e) { /* ignore */ }
      };
      tabs.forEach((t, i) => {
        t.addEventListener('click', () => select(t));
        t.addEventListener('keydown', (e) => {
          const dir = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
          if (dir) { e.preventDefault(); select(tabs[(i + dir + tabs.length) % tabs.length]); }
          if (e.key === 'Home') { e.preventDefault(); select(tabs[0]); }
          if (e.key === 'End') { e.preventDefault(); select(tabs[tabs.length - 1]); }
        });
      });
      const fromHash = location.hash && $(`#tab-${CSS.escape(location.hash.slice(1))}`, wrap);
      if (fromHash) select(fromHash, false);
    });
  }

  function initPrint() {
    $$('[data-ag-print]').forEach((b) => b.addEventListener('click', () => window.print()));
  }

  // ---- Validation ------------------------------------------------------
  function fieldMessage(input) {
    const v = input.validity;
    const name = (input.labels?.[0]?.textContent || 'This field').trim().replace(/\s*\(.*\)$/, '');
    if (v.valueMissing) return input.type === 'checkbox' ? 'Please tick this box to continue.' : `${name} is required.`;
    if (v.typeMismatch && input.type === 'email') return 'Please enter a valid email address.';
    if (v.tooShort) return `${name} must be at least ${input.minLength} characters.`;
    if (v.rangeUnderflow) return `${name} must be at least ${input.min}.`;
    if (v.rangeOverflow) return `${name} must be at most ${input.max}.`;
    if (v.patternMismatch) return `${name} is not in the expected format.`;
    if (v.stepMismatch) return `${name} has too many decimal places.`;
    if (v.customError) return input.validationMessage;
    return input.validationMessage || `${name} is invalid.`;
  }

  function showFieldError(input, message) {
    const wrap = input.closest('div, label') || input.parentElement;
    let p = wrap.querySelector(':scope > .ag-field-error[data-client]');
    const server = wrap.querySelector(':scope > .ag-field-error:not([data-client])');
    if (!message) {
      input.removeAttribute('aria-invalid');
      p?.remove();
      return;
    }
    server?.remove();
    if (!p) {
      p = document.createElement('p');
      p.className = 'ag-field-error';
      p.dataset.client = '';
      p.id = `err-${input.id || input.name || Math.random().toString(36).slice(2)}`.replace(/[^\w-]/g, '_');
      (input.closest('.ag-check') || input).insertAdjacentElement('afterend', p);
    }
    p.textContent = message;
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', p.id);
  }

  function validateInput(input) {
    if (input.dataset.match) {
      const other = $(input.dataset.match);
      input.setCustomValidity(other && input.value !== other.value ? 'Passwords do not match.' : '');
    }
    if (input.type === 'file' && input.dataset.agMaxBytes && input.files?.[0]) {
      const max = Number(input.dataset.agMaxBytes);
      input.setCustomValidity(input.files[0].size > max ? `The file is larger than ${Math.round(max / 1048576)} MB.` : '');
    }
    const ok = input.checkValidity();
    showFieldError(input, ok ? '' : fieldMessage(input));
    return ok;
  }

  function initValidation() {
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (!form.matches('[data-ag-validate]')) return;
      const fields = $$('input, select, textarea', form).filter((f) => !f.disabled && f.type !== 'hidden' && f.willValidate);
      let first = null;
      fields.forEach((f) => { if (!validateInput(f) && !first) first = f; });
      if (first) {
        e.preventDefault();
        e.stopImmediatePropagation();
        first.focus();
      }
    }, true);
    document.addEventListener('blur', (e) => {
      const f = e.target;
      if (f.form?.matches?.('[data-ag-validate]') && f.willValidate && (f.value !== '' || f.getAttribute('aria-invalid'))) validateInput(f);
    }, true);
    document.addEventListener('change', (e) => {
      const f = e.target;
      if (f.type === 'file' && f.dataset.agMaxBytes) validateInput(f);
    });
  }

  // ---- Confirm + loading + AJAX forms --------------------------------------
  function initForms() {
    // Confirmation before submit (capture so it runs before AJAX handlers).
    document.addEventListener('submit', async (e) => {
      const form = e.target;
      if (!form.dataset.agConfirm || form._agConfirmed) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      const ok = await confirmDialog(form.dataset.agConfirm, { okText: 'Yes, continue', danger: /delete|remove|cancel/i.test(form.dataset.agConfirm) });
      if (!ok) return;
      form._agConfirmed = true;
      if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit();
      setTimeout(() => { form._agConfirmed = false; }, 0);
    }, true);

    // Loading state on classic submits.
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (e.defaultPrevented || !form.matches('[data-ag-loading]') || form.matches('[data-ag-ajax-form]')) return;
      setLoading(e.submitter || $('[type="submit"]', form), true);
    });

    // Fetch-powered forms.
    document.addEventListener('submit', async (e) => {
      const form = e.target;
      if (!form.matches('[data-ag-ajax-form]') || e.defaultPrevented) return;
      e.preventDefault();
      const btn = e.submitter || $('[type="submit"]', form);
      setLoading(btn, true);
      const fd = new FormData(form);
      const res = await api(form.getAttribute('action') || window.location.href, { method: 'POST', body: fd });
      setLoading(btn, false);
      if (!res.ok) {
        toast('error', res.message || 'That did not work. Please try again.');
        const errors = res.data?.errors || {};
        Object.entries(errors).forEach(([name, msg]) => {
          const f = form.elements[name];
          if (f && f.nodeType === 1) showFieldError(f, msg);
        });
        return;
      }
      if (form.hasAttribute('data-ag-reload')) {
        const warn = res.data?.warning;
        if (warn) sessionStorage.setItem('ag-toast', JSON.stringify({ type: 'warning', message: `${res.message} ${warn}` }));
        reloadWithToast('success', warn ? '' : res.message);
        return;
      }
      toast('success', res.message);
      if (res.data?.warning) toast('warning', res.data.warning);
      if (form.hasAttribute('data-reset-on-success')) form.reset();
    });

    // Restore buttons when navigating back (bfcache).
    window.addEventListener('pageshow', (e) => { if (e.persisted) $$('.is-loading').forEach((b) => setLoading(b, false)); });
  }

  /** Dashboard quick actions: <button data-ag-action="check-in" data-id="12" data-confirm="…"> */
  function initQuickActions() {
    document.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-ag-action]');
      if (!btn) return;
      e.preventDefault();
      if (btn.dataset.confirm && !(await confirmDialog(btn.dataset.confirm, { okText: btn.textContent.trim() }))) return;
      setLoading(btn, true);
      const res = await api(`${appBase()}/actions/admin_action.php`, { method: 'POST', body: { action: btn.dataset.agAction, id: Number(btn.dataset.id) } });
      if (res.ok) reloadWithToast('success', res.message);
      else { setLoading(btn, false); toast('error', res.message); }
    });
  }

  // ======================================================================
  // Date helpers shared by search, filters and booking
  // ======================================================================
  const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const parseISO = (s) => { const [y, m, d] = String(s).split('-').map(Number); return new Date(y, (m || 1) - 1, d || 1); };
  const addDays = (s, n) => { const d = parseISO(s); d.setDate(d.getDate() + n); return iso(d); };
  const nightsBetween = (a, b) => Math.round((parseISO(b) - parseISO(a)) / 86400000);
  const fmtDate = (s, opts = { weekday: 'short', day: 'numeric', month: 'short' }) => parseISO(s).toLocaleDateString('en-GB', opts);

  /** Keeps check-out after check-in (by at least minNights). Returns an error string or ''. */
  function linkDates(ciInput, coInput, minNights = 1) {
    const today = iso(new Date());
    const sync = () => {
      if (!ciInput.value) return;
      const minCo = addDays(ciInput.value, minNights);
      coInput.min = minCo;
      if (!coInput.value || coInput.value < minCo) coInput.value = minCo;
    };
    ciInput.addEventListener('change', sync);
    sync();
    return () => {
      if (!ciInput.value || !coInput.value) return 'Please choose your arrival and departure dates.';
      if (ciInput.value < today) return 'Arrival cannot be in the past.';
      if (nightsBetween(ciInput.value, coInput.value) < minNights) return `Please stay at least ${minNights} night${minNights > 1 ? 's' : ''}.`;
      return '';
    };
  }

  function initFilters() {
    const form = $('[data-ag-filters]');
    if (!form) return;
    const ci = $('[name="check_in"]', form);
    const co = $('[name="check_out"]', form);
    if (!ci || !co) return;
    const minN = Number(form.dataset.minNights || 1);
    ci.addEventListener('change', () => {
      if (ci.value && (!co.value || co.value <= ci.value)) co.value = addDays(ci.value, minN);
    });
    form.addEventListener('submit', (e) => {
      if ((ci.value && !co.value) || (!ci.value && co.value)) {
        e.preventDefault();
        toast('error', 'Please choose both an arrival and a departure date, or neither.');
      } else if (ci.value && co.value && nightsBetween(ci.value, co.value) < minN) {
        e.preventDefault();
        toast('error', `Departure must be at least ${minN} night${minN > 1 ? 's' : ''} after arrival.`);
      }
    });
  }

  // ======================================================================
  // Home page: live availability search
  // ======================================================================
  function initSearch() {
    const form = $('[data-ag-search]');
    if (!form) return;
    const results = $('[data-ag-search-results]');
    const list = $('[data-ag-search-list]');
    const summary = $('[data-ag-search-summary]');
    const more = $('[data-ag-search-more]');
    const errorEl = $('[data-ag-search-error]');
    const base = appBase();
    const ci = form.elements.check_in;
    const co = form.elements.check_out;
    const check = linkDates(ci, co, Number(form.dataset.minNights || 1));

    const showError = (msg) => {
      errorEl.textContent = msg;
      errorEl.classList.toggle('hidden', !msg);
    };

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = check();
      showError(err);
      if (err) return;
      const params = {
        action: 'search', check_in: ci.value, check_out: co.value,
        adults: form.elements.adults.value, children: form.elements.children.value, rooms: form.elements.rooms.value,
      };
      const btn = $('[type="submit"]', form);
      setLoading(btn, true);
      results.classList.remove('hidden');
      list.innerHTML = '<div class="ag-skeleton my-6 h-44"></div><div class="ag-skeleton mb-6 h-44"></div>';
      summary.textContent = 'Checking live availability…';
      results.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });

      const res = await api(`${base}/actions/booking_action.php`, { params });
      setLoading(btn, false);
      if (!res.ok) {
        list.innerHTML = '';
        summary.textContent = '';
        results.classList.add('hidden');
        showError(res.message);
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      const d = res.data;
      const guestQs = `adults=${params.adults}&children=${params.children}&rooms=${params.rooms}`;
      more.href = `${base}/rooms.php?check_in=${d.check_in}&check_out=${d.check_out}&${guestQs}`;
      const fitting = d.types.filter((t) => t.fits);
      summary.textContent = `${d.dates_label} · ${d.nights} night${d.nights > 1 ? 's' : ''} · ${fitting.length} of ${d.types.length} categories available for your party`;

      if (!d.types.length || d.total_free === 0) {
        list.innerHTML = `<div class="py-16 text-center">
            <p class="font-display text-[34px]">Fully committed for these dates</p>
            <p class="mx-auto mt-3 max-w-md text-stone">Every room is taken for ${esc(d.dates_label)}. Try moving your stay by a day or two, or call our reservations team.</p></div>`;
        return;
      }
      list.innerHTML = d.types.map((t) => {
        const bookHref = `${base}/book.php?check_in=${d.check_in}&check_out=${d.check_out}&${guestQs}&type=${t.id}`;
        const availability = t.available === 0
          ? '<span class="text-[#8C4A3C]">Sold out for these dates</span>'
          : t.fits
            ? `<span class="text-[#4E7360]">${t.available} room${t.available > 1 ? 's' : ''} left</span>`
            : `<span class="text-stone">Only ${t.available} room${t.available > 1 ? 's' : ''} free — your party needs ${t.rooms_needed}</span>`;
        return `<article class="grid gap-6 py-8 md:grid-cols-[280px_1fr_auto] md:items-center md:gap-10 ${t.fits ? '' : 'opacity-60'}">
            <a href="${esc(base)}/rooms.php?type=${encodeURIComponent(t.slug)}" class="ag-frame block aspect-[4/3]"><img src="${esc(t.image)}" alt="" class="h-full w-full object-cover" loading="lazy"></a>
            <div>
              <h3 class="font-display text-[32px] leading-tight">${esc(t.name)}</h3>
              <p class="mt-2 max-w-xl text-[15px] text-charcoal/75">${esc(t.short_description)}</p>
              <p class="mt-3 text-[13px] text-stone">${t.size_sqm} m² · ${esc(t.bed_type)} · up to ${t.capacity_adults} adults${t.capacity_children ? ` + ${t.capacity_children} children` : ''}</p>
              <p class="mt-2 text-[13px]">${availability}</p>
            </div>
            <div class="md:text-right">
              <p class="text-[13px] text-stone">${esc(t.price_label)} per night</p>
              <p class="font-display text-[30px] leading-none">${esc(t.stay_label)}</p>
              <p class="mt-1 text-[12px] text-stone">${t.rooms_needed > 1 ? `${t.rooms_needed} rooms · ` : ''}${d.nights} night${d.nights > 1 ? 's' : ''}, before VAT</p>
              ${t.fits ? `<a href="${esc(bookHref)}" class="ag-btn ag-btn--primary mt-4">Reserve</a>` : ''}
            </div>
          </article>`;
      }).join('');
    });
  }

  // ======================================================================
  // Charts (dependency-free SVG bars)
  // ======================================================================
  function renderBarChart(el) {
    let series;
    try { series = JSON.parse(el.dataset.series || '[]'); } catch (e) { series = []; }
    const w = Math.max(240, el.clientWidth);
    const h = Math.max(160, el.clientHeight);
    const pad = { t: 12, r: 8, b: 26, l: 46 };
    const fmt = el.dataset.format || 'int';
    const currency = el.dataset.currency || SYMBOL;
    const values = series.map((s) => Number(s.value) || 0);
    const rawMax = Number(el.dataset.max) || Math.max(1, ...values);
    const niceMax = (() => {
      if (el.dataset.max) return rawMax;
      const p = 10 ** Math.floor(Math.log10(rawMax));
      return Math.ceil(rawMax / p) * p;
    })();
    const short = (v) => {
      if (fmt === 'percent') return `${Math.round(v)}%`;
      if (fmt === 'money') {
        if (v >= 1e6) return `${currency}${(v / 1e6).toFixed(v >= 1e7 ? 0 : 1)}m`;
        if (v >= 1e3) return `${currency}${Math.round(v / 1e3)}k`;
        return `${currency}${Math.round(v)}`;
      }
      return String(Math.round(v));
    };
    const full = (v) => (fmt === 'money' ? money(v, false, currency) : fmt === 'percent' ? `${v}%` : String(v));
    const iw = w - pad.l - pad.r;
    const ih = h - pad.t - pad.b;
    const n = Math.max(1, series.length);
    const slot = iw / n;
    const bw = Math.max(2, Math.min(42, slot * 0.62));
    const every = Number(el.dataset.labelEvery) || Math.max(1, Math.ceil(n / Math.floor(iw / 46)));
    const ticks = 4;
    let svg = `<svg class="ag-chart" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" role="presentation">`;
    for (let i = 0; i <= ticks; i++) {
      const y = pad.t + ih - (ih * i) / ticks;
      svg += `<line class="grid" x1="${pad.l}" x2="${w - pad.r}" y1="${y}" y2="${y}"/>`;
      svg += `<text x="${pad.l - 8}" y="${y + 4}" text-anchor="end">${esc(short((niceMax * i) / ticks))}</text>`;
    }
    series.forEach((s, i) => {
      const v = Number(s.value) || 0;
      const bh = niceMax ? (ih * Math.min(v, niceMax)) / niceMax : 0;
      const x = pad.l + slot * i + (slot - bw) / 2;
      const y = pad.t + ih - bh;
      svg += `<rect class="bar" x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${bw.toFixed(1)}" height="${Math.max(v > 0 ? 1 : 0, bh).toFixed(1)}"><title>${esc(s.label)}: ${esc(full(v))}</title></rect>`;
      if (i % every === 0 || i === n - 1 && n <= 8) {
        svg += `<text x="${(x + bw / 2).toFixed(1)}" y="${h - 8}" text-anchor="middle">${esc(s.label)}</text>`;
      }
    });
    svg += '</svg>';
    // Accessible data table fallback
    const table = `<div class="sr-only"><table><caption>${esc(el.getAttribute('aria-label') || 'Chart data')}</caption><tbody>${series.map((s) => `<tr><th scope="row">${esc(s.label)}</th><td>${esc(full(Number(s.value) || 0))}</td></tr>`).join('')}</tbody></table></div>`;
    el.innerHTML = svg + table;
    el.removeAttribute('role');
  }

  function initCharts() {
    const charts = $$('[data-ag-chart]');
    if (!charts.length) return;
    charts.forEach(renderBarChart);
    if ('ResizeObserver' in window) {
      const ro = new ResizeObserver(debounce((entries) => entries.forEach((en) => renderBarChart(en.target)), 120));
      charts.forEach((c) => ro.observe(c));
    }
  }

  // ======================================================================
  // Booking stepper (book.php)
  // ======================================================================
  function initBooking() {
    const root = $('[data-ag-booking]');
    const cfgNode = $('#ag-book-config');
    if (!root || !cfgNode) return;
    const cfg = JSON.parse(cfgNode.textContent);
    const form = $('[data-ag-book-form]', root);
    const panels = $$('section[data-step]', form);
    const labels = $$('[data-step-label]');
    const endpoint = cfg.endpoints.action;
    const cur = cfg.currency || SYMBOL;
    const m = (v) => money(v, false, cur);

    const state = {
      step: 0,
      search: null,           // last availability payload
      selection: {},          // typeId -> qty
      picked: {},             // typeId -> [roomId]
      freeRooms: [],          // physical rooms for chosen types
      services: {},           // serviceId -> qty
      quote: null,
      quoteSeq: 0,
    };

    const el = {
      ci: form.elements.check_in,
      co: form.elements.check_out,
      adults: form.elements.adults,
      children: form.elements.children,
      roomsWanted: form.elements.rooms_wanted,
      typeList: $('[data-type-list]', form),
      availSummary: $('[data-availability-summary]', form),
      roomPicker: $('[data-room-picker]', form),
      companionsWrap: $('[data-companions-wrap]', form),
      companions: $('[data-companions]', form),
      serviceList: $('[data-service-list]', form),
      review: $('[data-review]', form),
      sumDates: $('[data-sum-dates]', root),
      sumLines: $('[data-sum-lines]', root),
      sumTotals: $('[data-sum-totals]', root),
      sumLoading: $('[data-sum-loading]', root),
      discountRow: $('[data-discount-row]', root),
    };

    const checkDates = linkDates(el.ci, el.co, cfg.minNights);
    const guests = () => (Number(el.adults.value) || 1) + (Number(el.children.value) || 0);
    const nights = () => nightsBetween(el.ci.value, el.co.value);
    const totalSelected = () => Object.values(state.selection).reduce((a, b) => a + b, 0);

    // ---------------- errors
    const stepError = (msg) => {
      const p = $('[data-step-error]', panels[state.step]);
      if (!p) { if (msg) toast('error', msg); return; }
      p.textContent = msg || '';
      p.classList.toggle('hidden', !msg);
      if (msg) p.setAttribute('role', 'alert');
    };
    const clearFieldErrors = () => $$('[data-error-for]', form).forEach((p) => { p.textContent = ''; p.classList.add('hidden'); });
    const fieldError = (key, msg) => {
      const p = $(`[data-error-for="${key}"]`, form);
      if (!p) return false;
      p.textContent = msg;
      p.classList.remove('hidden');
      return true;
    };

    // ---------------- step navigation
    function go(step) {
      state.step = step;
      panels.forEach((p, i) => { p.hidden = i !== step; });
      labels.forEach((l, i) => {
        l.classList.toggle('is-current', i === step);
        l.classList.toggle('is-done', i < step);
        if (i === step) l.setAttribute('aria-current', 'step'); else l.removeAttribute('aria-current');
      });
      labels[step]?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reducedMotion ? 'auto' : 'smooth' });
      const heading = $('h2', panels[step]);
      if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
      const top = root.getBoundingClientRect().top + window.scrollY - 180;
      if (window.scrollY > top) window.scrollTo({ top, behavior: reducedMotion ? 'auto' : 'smooth' });
      stepError('');
    }

    // ---------------- summary
    function renderSummary() {
      if (el.ci.value && el.co.value && nights() > 0) {
        el.sumDates.textContent = `${fmtDate(el.ci.value)} – ${fmtDate(el.co.value, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })} · ${nights()} night${nights() > 1 ? 's' : ''} · ${guests()} guest${guests() > 1 ? 's' : ''}`;
      }
      const q = state.quote;
      if (!q) {
        el.sumLines.innerHTML = '<p class="text-ivory/50">Select rooms to see the price.</p>';
        el.sumTotals.hidden = true;
        return;
      }
      el.sumLines.innerHTML = q.room_lines.map((l) => `<div class="flex justify-between gap-4"><span>${l.quantity} × ${esc(l.name)}<span class="block text-[12px] text-ivory/55">${esc(l.rate_label)} × ${l.nights} night${l.nights > 1 ? 's' : ''}</span></span><span class="whitespace-nowrap">${esc(l.total_label)}</span></div>`).join('')
        + q.service_lines.map((l) => `<div class="flex justify-between gap-4 text-ivory/80"><span>${esc(l.name)}<span class="block text-[12px] text-ivory/50">${esc(l.explain)}</span></span><span class="whitespace-nowrap">${esc(l.total_label)}</span></div>`).join('');
      const set = (k, v) => { const n = $(`[data-t="${k}"]`, el.sumTotals); if (n) n.textContent = v; };
      set('subtotal', q.labels.subtotal);
      set('services_amount', q.labels.services_amount);
      set('discount_amount', q.labels.discount_amount);
      set('discount_label', q.discount_label);
      set('tax_rate', String(Number(q.tax_rate)));
      set('tax_amount', q.labels.tax_amount);
      set('total_amount', q.labels.total_amount);
      el.discountRow.hidden = !(Number(q.discount_amount) > 0);
      el.sumTotals.hidden = false;
    }

    function payload() {
      return {
        action: 'quote',
        check_in: el.ci.value,
        check_out: el.co.value,
        adults: Number(el.adults.value),
        children: Number(el.children.value),
        rooms: { ...state.selection },
        services: { ...state.services },
      };
    }

    /** Authoritative server quote. Returns {ok, message}. */
    async function requestQuote() {
      if (!totalSelected()) { state.quote = null; renderSummary(); return { ok: false, message: 'Please choose at least one room.' }; }
      const seq = ++state.quoteSeq;
      el.sumLoading.classList.remove('hidden');
      const res = await api(endpoint, { method: 'POST', body: payload() });
      if (seq !== state.quoteSeq) return { ok: res.ok, message: res.message, stale: true };
      el.sumLoading.classList.add('hidden');
      if (res.ok) { state.quote = res.data; } else { state.quote = null; }
      renderSummary();
      return res;
    }
    const quoteSoon = debounce(async () => {
      const res = await requestQuote();
      if (!res.ok && !res.stale && state.step === 1 && totalSelected()) stepError(res.message);
      else if (res.ok && state.step === 1) stepError('');
    }, 300);

    // ---------------- step 0 → availability
    async function loadAvailability() {
      el.typeList.innerHTML = '<div class="ag-skeleton h-40"></div><div class="ag-skeleton h-40"></div>';
      const res = await api(endpoint, { params: {
        action: 'search', check_in: el.ci.value, check_out: el.co.value,
        adults: el.adults.value, children: el.children.value, rooms: el.roomsWanted.value,
      } });
      if (!res.ok) return res;
      state.search = res.data;
      // Keep only selections that are still possible.
      const avail = Object.fromEntries(res.data.types.map((t) => [t.id, t.available]));
      Object.keys(state.selection).forEach((id) => {
        state.selection[id] = Math.min(state.selection[id], avail[id] || 0);
        if (!state.selection[id]) delete state.selection[id];
      });
      // Pre-select the category the guest came for.
      if (!totalSelected() && cfg.prefill.type) {
        const t = res.data.types.find((x) => x.id === Number(cfg.prefill.type));
        if (t && t.available > 0) state.selection[t.id] = Math.min(t.available, Math.max(1, t.rooms_needed));
        cfg.prefill.type = 0;
      }
      renderTypes();
      return res;
    }

    function renderTypes() {
      const d = state.search;
      el.availSummary.textContent = `${d.dates_label} · ${d.total_free} room${d.total_free === 1 ? '' : 's'} free`;
      if (!d.total_free) {
        el.typeList.innerHTML = `<div class="ag-panel px-6 py-14 text-center"><p class="font-display text-[30px]">No rooms are free for these dates</p><p class="mt-2 text-stone">Please go back and try different dates.</p></div>`;
        return;
      }
      el.typeList.innerHTML = d.types.map((t) => {
        const qty = state.selection[t.id] || 0;
        const max = Math.min(t.available, cfg.maxRooms);
        const sold = t.available === 0;
        return `<article class="ag-option grid gap-5 p-4 sm:grid-cols-[180px_1fr_auto] sm:items-center ${qty ? 'is-selected' : ''} ${sold ? 'opacity-55' : ''}" data-type="${t.id}">
            <div class="ag-frame aspect-[4/3]"><img src="${esc(t.image)}" alt="" class="h-full w-full object-cover" loading="lazy"></div>
            <div>
              <h3 class="font-display text-[26px] leading-tight">${esc(t.name)}</h3>
              <p class="mt-1 text-[14px] text-charcoal/70">${esc(t.short_description)}</p>
              <p class="mt-2 text-[12px] text-stone">${t.size_sqm} m² · ${esc(t.bed_type)} · sleeps ${t.capacity_adults}${t.capacity_children ? ` + ${t.capacity_children} child${t.capacity_children > 1 ? 'ren' : ''}` : ''}</p>
              <p class="mt-1 text-[12px] ${sold ? 'text-[#8C4A3C]' : 'text-[#4E7360]'}">${sold ? 'Sold out for these dates' : `${t.available} available`}</p>
            </div>
            <div class="flex items-center justify-between gap-5 sm:block sm:text-right">
              <p><span class="font-display text-[26px]">${esc(t.price_label)}</span><span class="block text-[12px] text-stone">per room, per night</span></p>
              ${sold ? '' : `<div class="ag-counter mt-0 w-[130px] sm:mt-3 sm:ml-auto" data-ag-counter data-min="0" data-max="${max}">
                <button type="button" data-step="-1" aria-label="One fewer ${esc(t.name)}"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14"/></svg></button>
                <input type="text" readonly value="${qty}" aria-label="${esc(t.name)} rooms" data-qty="${t.id}">
                <button type="button" data-step="1" aria-label="One more ${esc(t.name)}"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg></button>
              </div>`}
            </div>
          </article>`;
      }).join('');
      initCounters(el.typeList);
    }

    el.typeList.addEventListener('change', (e) => {
      const input = e.target.closest('[data-qty]');
      if (!input) return;
      const id = Number(input.dataset.qty);
      const qty = Number(input.value);
      if (qty > 0 && totalSelected() - (state.selection[id] || 0) + qty > cfg.maxRooms) {
        input.value = state.selection[id] || 0;
        input.closest('[data-ag-counter]')._agSync?.();
        stepError(`A single reservation can include up to ${cfg.maxRooms} rooms.`);
        return;
      }
      if (qty > 0) state.selection[id] = qty; else delete state.selection[id];
      delete state.picked[id];
      input.closest('[data-type]').classList.toggle('is-selected', qty > 0);
      quoteSoon();
    });

    // ---------------- step 2 → physical rooms
    async function loadRooms() {
      const typeIds = Object.keys(state.selection).map(Number);
      el.roomPicker.innerHTML = '<div class="ag-skeleton h-24"></div>';
      const res = await api(endpoint, { params: { action: 'rooms', check_in: el.ci.value, check_out: el.co.value, types: typeIds.join(',') } });
      if (!res.ok) return res;
      state.freeRooms = res.data.rooms;
      // Drop picks that are no longer free.
      const freeIds = new Set(state.freeRooms.map((r) => r.id));
      Object.keys(state.picked).forEach((tid) => { state.picked[tid] = state.picked[tid].filter((id) => freeIds.has(id)); });
      renderRoomPicker();
      return res;
    }

    function renderRoomPicker() {
      const byType = {};
      state.freeRooms.forEach((r) => { (byType[r.room_type_id] = byType[r.room_type_id] || []).push(r); });
      el.roomPicker.innerHTML = Object.entries(state.selection).map(([tid, qty]) => {
        const rooms = byType[tid] || [];
        const picked = state.picked[tid] || [];
        const name = rooms[0]?.type_name || state.search.types.find((t) => t.id === Number(tid))?.name || '';
        return `<fieldset data-pick-type="${tid}" data-qty="${qty}">
            <legend class="flex w-full flex-wrap items-baseline justify-between gap-2">
              <span class="font-display text-[24px]">${esc(name)}</span>
              <span class="text-[13px] text-stone" data-pick-count>${picked.length ? `${picked.length} of ${qty} chosen` : `Choose up to ${qty}, or let us assign`}</span>
            </legend>
            <div class="mt-4 flex flex-wrap gap-2">
              ${rooms.map((r) => `<button type="button" class="ag-room-chip" data-room="${r.id}" aria-pressed="${picked.includes(r.id)}">${esc(r.room_number)}<small class="mt-1 font-sans text-[10px] tracking-wide text-stone">Floor ${r.floor}</small></button>`).join('')}
            </div>
          </fieldset>`;
      }).join('');
    }

    el.roomPicker.addEventListener('click', (e) => {
      const chip = e.target.closest('[data-room]');
      if (!chip) return;
      const fs = chip.closest('[data-pick-type]');
      const tid = fs.dataset.pickType;
      const qty = Number(fs.dataset.qty);
      const id = Number(chip.dataset.room);
      const list = state.picked[tid] || (state.picked[tid] = []);
      const i = list.indexOf(id);
      if (i >= 0) list.splice(i, 1);
      else {
        if (list.length >= qty) {
          const dropped = list.shift();
          $(`[data-room="${dropped}"]`, fs)?.setAttribute('aria-pressed', 'false');
        }
        list.push(id);
      }
      chip.setAttribute('aria-pressed', String(list.includes(id)));
      $('[data-pick-count]', fs).textContent = list.length ? `${list.length} of ${qty} chosen${list.length < qty ? ' — we will assign the rest' : ''}` : `Choose up to ${qty}, or let us assign`;
    });

    // ---------------- step 3 → guests
    function prefillGuest() {
      const g = cfg.guest || {};
      [['first_name', 'g-fn'], ['last_name', 'g-ln'], ['email', 'g-em'], ['phone', 'g-ph']].forEach(([k, id]) => {
        const input = document.getElementById(id);
        if (input && !input.value && g[k]) input.value = g[k];
      });
    }

    function renderCompanions() {
      const adults = Number(el.adults.value) || 1;
      const children = Number(el.children.value) || 0;
      const rows = [];
      for (let i = 1; i < adults; i++) rows.push({ type: 'adult', label: `Adult ${i + 1}` });
      for (let i = 0; i < children; i++) rows.push({ type: 'child', label: `Child ${i + 1}` });
      const existing = $$('[data-companion]', el.companions).map((r) => ({ fn: $('[data-fn]', r).value, ln: $('[data-ln]', r).value }));
      el.companionsWrap.hidden = rows.length === 0;
      el.companions.innerHTML = rows.map((r, i) => `<div class="grid items-end gap-3 sm:grid-cols-[110px_1fr_1fr]" data-companion>
          <span class="pb-3 text-[13px] text-stone">${esc(r.label)}</span>
          <div><label class="sr-only" for="c-fn-${i}">${esc(r.label)} first name</label><input class="ag-input" id="c-fn-${i}" name="companions[${i}][first_name]" maxlength="80" placeholder="First name" data-fn value="${esc(existing[i]?.fn || '')}"></div>
          <div><label class="sr-only" for="c-ln-${i}">${esc(r.label)} last name</label><input class="ag-input" id="c-ln-${i}" name="companions[${i}][last_name]" maxlength="80" placeholder="Last name" data-ln value="${esc(existing[i]?.ln || '')}"></div>
          <input type="hidden" name="companions[${i}][guest_type]" value="${r.type}">
        </div>`).join('');
    }

    function validateGuest() {
      clearFieldErrors();
      const name = /^[\p{L}][\p{L} '\-.]{0,79}$/u;
      const checks = [
        ['g-fn', 'guest_first_name', (v) => name.test(v), 'Please enter the lead guest\'s first name.'],
        ['g-ln', 'guest_last_name', (v) => name.test(v), 'Please enter the lead guest\'s last name.'],
        ['g-em', 'guest_email', (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v), 'Please enter a valid email address.'],
        ['g-ph', 'guest_phone', (v) => /^\+?[0-9 ()\-]{7,20}$/.test(v), 'Please enter a valid phone number, e.g. +880 1711 000000.'],
      ];
      let first = null;
      checks.forEach(([id, key, test, msg]) => {
        const input = document.getElementById(id);
        const ok = test(input.value.trim());
        input.toggleAttribute('aria-invalid', !ok);
        if (!ok) { fieldError(key, msg); first = first || input; }
      });
      const bad = $$('[data-companion] input.ag-input', el.companions).find((i) => i.value.trim() && !name.test(i.value.trim()));
      if (bad) { stepError('Guest names may only contain letters.'); first = first || bad; }
      if (first) first.focus();
      return !first;
    }

    // ---------------- step 4 → services
    function renderServices() {
      if (el.serviceList.childElementCount) { syncServiceLimits(); return; }
      el.serviceList.innerHTML = cfg.services.map((s) => {
        const counted = s.pricing_unit === 'per_person' || s.pricing_unit === 'per_night';
        return `<div class="ag-option flex flex-col gap-4 p-5" data-service="${s.id}" data-unit="${s.pricing_unit}">
            <label class="flex cursor-pointer gap-4">
              <span class="mt-0.5 text-brass-deep">${s.icon_svg}</span>
              <span class="flex-1">
                <span class="block font-medium">${esc(s.name)}</span>
                <span class="mt-1 block text-[13px] leading-relaxed text-charcoal/70">${esc(s.description)}</span>
                <span class="mt-2 block text-[13px]">${m(s.price)} <span class="text-stone">${esc(s.unit_label)}</span></span>
              </span>
              <input type="checkbox" class="mt-1 h-5 w-5 shrink-0 accent-[#172B26]" data-service-toggle aria-label="Add ${esc(s.name)}">
            </label>
            ${counted ? `<div class="hidden items-center justify-between gap-3 border-t border-line pt-3 text-[13px]" data-service-qty-wrap>
                <span class="text-stone">${s.pricing_unit === 'per_person' ? 'Guests' : 'Rooms'}</span>
                <div class="ag-counter w-[124px]" data-ag-counter data-min="1" data-max="1">
                  <button type="button" data-step="-1" aria-label="Fewer"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14"/></svg></button>
                  <input type="text" readonly value="1" data-service-qty aria-label="${esc(s.name)} quantity">
                  <button type="button" data-step="1" aria-label="More"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg></button>
                </div></div>` : ''}
          </div>`;
      }).join('');
      initCounters(el.serviceList);
      syncServiceLimits();
    }

    function syncServiceLimits() {
      $$('[data-service]', el.serviceList).forEach((card) => {
        const c = $('[data-ag-counter]', card);
        if (!c) return;
        const max = card.dataset.unit === 'per_person' ? guests() : Math.max(1, totalSelected());
        c.dataset.max = String(max);
        const input = $('[data-service-qty]', c);
        if (Number(input.value) > max) input.value = max;
        c._agSync?.();
        const id = Number(card.dataset.service);
        if (state.services[id]) state.services[id] = Number(input.value);
      });
    }

    el.serviceList.addEventListener('change', (e) => {
      const card = e.target.closest('[data-service]');
      if (!card) return;
      const id = Number(card.dataset.service);
      const on = $('[data-service-toggle]', card).checked;
      const qtyInput = $('[data-service-qty]', card);
      const wrap = $('[data-service-qty-wrap]', card);
      if (wrap) { wrap.classList.toggle('hidden', !on); wrap.classList.toggle('flex', on); }
      if (on) {
        if (qtyInput && e.target.matches('[data-service-toggle]') && card.dataset.unit === 'per_person') {
          qtyInput.value = String(guests());
          $('[data-ag-counter]', card)._agSync?.();
        }
        state.services[id] = qtyInput ? Number(qtyInput.value) : 1;
      } else delete state.services[id];
      card.classList.toggle('is-selected', on);
      requestQuote();
    });

    // ---------------- step 5 → review
    function renderReview() {
      const q = state.quote;
      const g = (id) => document.getElementById(id).value.trim();
      const picked = Object.values(state.picked).flat();
      const roomNumbers = picked.map((id) => state.freeRooms.find((r) => r.id === id)?.room_number).filter(Boolean);
      const companions = $$('[data-companion]', el.companions).map((r) => `${$('[data-fn]', r).value.trim()} ${$('[data-ln]', r).value.trim()}`.trim()).filter(Boolean);
      const row = (label, value, step) => `<div class="flex flex-wrap items-start justify-between gap-3 p-5">
          <div><p class="text-[12px] uppercase tracking-[0.18em] text-stone">${label}</p><div class="mt-1.5 text-[15px]">${value}</div></div>
          <button type="button" class="ag-link text-[13px] text-stone" data-goto="${step}">Edit</button></div>`;
      el.review.innerHTML = [
        row('Stay', `${esc(fmtDate(el.ci.value, { weekday: 'long', day: 'numeric', month: 'long' }))} – ${esc(fmtDate(el.co.value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))}<span class="block text-[13px] text-stone">${q.nights} night${q.nights > 1 ? 's' : ''} · ${q.adults} adult${q.adults > 1 ? 's' : ''}${q.children ? `, ${q.children} child${q.children > 1 ? 'ren' : ''}` : ''}</span>`, 0),
        row('Rooms', q.room_lines.map((l) => `${l.quantity} × ${esc(l.name)}`).join('<br>') + `<span class="block text-[13px] text-stone">${roomNumbers.length ? `Room ${esc(roomNumbers.join(', '))}${roomNumbers.length < q.rooms_count ? ' + assigned on confirmation' : ''}` : 'Room numbers assigned on confirmation'}</span>`, 1),
        row('Lead guest', `${esc(g('g-fn'))} ${esc(g('g-ln'))}<span class="block text-[13px] text-stone">${esc(g('g-em'))} · ${esc(g('g-ph'))}</span>${companions.length ? `<span class="block text-[13px] text-stone">With ${esc(companions.join(', '))}</span>` : ''}`, 3),
        row('Enhancements', q.service_lines.length ? q.service_lines.map((l) => `${esc(l.name)} <span class="text-stone">· ${esc(l.total_label)}</span>`).join('<br>') : '<span class="text-stone">None added</span>', 4),
        `<div class="flex items-baseline justify-between bg-[#FBF9F4] p-5"><span class="font-display text-[22px]">Total, including VAT</span><span class="ag-numeral text-[30px]">${esc(q.labels.total_amount)}</span></div>`,
      ].join('');
    }

    el.review.addEventListener('click', (e) => {
      const b = e.target.closest('[data-goto]');
      if (b) go(Number(b.dataset.goto));
    });

    // ---------------- transitions
    async function next(btn) {
      stepError('');
      if (state.step === 0) {
        const err = checkDates();
        if (err) { stepError(err); return; }
        if (nights() > cfg.maxNights) { stepError(`Online reservations are limited to ${cfg.maxNights} nights. Please contact us for longer stays.`); return; }
        setLoading(btn, true);
        const res = await loadAvailability();
        setLoading(btn, false);
        if (!res.ok) { stepError(res.message); return; }
        renderSummary();
        go(1);
        if (totalSelected()) quoteSoon();
        return;
      }
      if (state.step === 1) {
        if (!totalSelected()) { stepError('Please choose at least one room.'); return; }
        setLoading(btn, true);
        const q = await requestQuote();
        if (!q.ok) { setLoading(btn, false); stepError(q.message); return; }
        const r = await loadRooms();
        setLoading(btn, false);
        if (!r.ok) { stepError(r.message); return; }
        go(2);
        return;
      }
      if (state.step === 2) { prefillGuest(); renderCompanions(); go(3); return; }
      if (state.step === 3) { if (!validateGuest()) return; renderServices(); go(4); return; }
      if (state.step === 4) {
        setLoading(btn, true);
        const q = await requestQuote();
        setLoading(btn, false);
        if (!q.ok) { stepError(q.message); return; }
        renderReview();
        go(5);
      }
    }

    form.addEventListener('click', (e) => {
      const n = e.target.closest('[data-next]');
      if (n) { e.preventDefault(); next(n); return; }
      const p = e.target.closest('[data-prev]');
      if (p) { e.preventDefault(); go(Math.max(0, state.step - 1)); }
    });

    // Changing dates/party after step 0 invalidates later steps.
    [el.ci, el.co, el.adults, el.children, el.roomsWanted].forEach((i) => i.addEventListener('change', () => {
      state.quote = null;
      renderSummary();
    }));

    // Enter key moves forward instead of submitting early.
    form.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.tagName === 'INPUT' && state.step < 5) {
        e.preventDefault();
        const n = $('[data-next]', panels[state.step]);
        if (n) next(n);
      }
    });

    // ---------------- submit
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearFieldErrors();
      stepError('');
      const accept = form.elements.accept_policy;
      if (!accept.checked) { fieldError('accept_policy', 'Please tick to confirm you have read the policy.'); accept.focus(); return; }
      const btn = $('[data-submit]', form);
      setLoading(btn, true);
      const fd = new FormData(form);
      fd.delete('rooms_wanted');
      Object.entries(state.selection).forEach(([tid, qty]) => fd.append(`rooms[${tid}]`, qty));
      Object.entries(state.services).forEach(([sid, qty]) => fd.append(`services[${sid}]`, qty));
      Object.values(state.picked).flat().forEach((id) => fd.append('room_ids[]', id));
      const res = await api(endpoint, { method: 'POST', body: fd });
      if (res.ok && res.data.redirect) {
        window.location.href = res.data.redirect;
        return;
      }
      setLoading(btn, false);
      const errors = res.data?.errors || {};
      const keys = Object.keys(errors);
      if (res.status === 409) {
        toast('error', res.message);
        const r = await loadAvailability();
        state.picked = {};
        go(1);
        if (r.ok) quoteSoon();
        stepError(res.message);
        return;
      }
      if (keys.some((k) => k.startsWith('guest_') || k === 'companions')) {
        go(3);
        keys.forEach((k) => fieldError(k, errors[k]));
        if (errors.companions) stepError(errors.companions);
        return;
      }
      if (keys.some((k) => ['check_in', 'check_out', 'adults', 'children'].includes(k))) {
        go(0);
        keys.forEach((k) => fieldError(k, errors[k]));
        stepError(res.message);
        return;
      }
      if (keys.includes('rooms')) { go(1); stepError(res.message); return; }
      if (errors.accept_policy) { fieldError('accept_policy', errors.accept_policy); return; }
      stepError(res.message || 'We could not complete your reservation. Please try again.');
    });

    renderSummary();
  }

  // ======================================================================
  // Boot
  // ======================================================================
  function boot() {
    initFlashes();
    initDialogs();
    initHeader();
    initMenus();
    initMobileNav();
    initAdminSidebar();
    initCounters();
    initRadioCards();
    initToggles();
    initAutosubmit();
    initTabs();
    initPrint();
    initValidation();
    initForms();
    initQuickActions();
    initFilters();
    initSearch();
    initCharts();
    initBooking();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
