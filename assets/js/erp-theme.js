/**
 * BarakMediQ — Enterprise ERP Theme, Accessibility & Keyboard Shortcut Engine
 */
(function () {
  'use strict';

  var THEME_KEY = 'barakmediq_theme';
  var SB_KEY    = 'barakmediq_sb_collapsed';

  function resolveTheme(pref) {
    if (pref === 'dark' || pref === 'light') return pref;
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }

  function announce(msg) {
    var live = document.getElementById('erpLiveRegion');
    if (live) {
      live.textContent = '';
      setTimeout(function () { live.textContent = msg; }, 20);
    }
  }
  window.erpAnnounce = announce;

  function applyTheme(pref) {
    var resolved = resolveTheme(pref);
    document.documentElement.setAttribute('data-theme', resolved);
    document.documentElement.setAttribute('data-bs-theme', resolved);
    var sel = document.getElementById('erpThemeSelect');
    if (sel && sel.value !== pref) sel.value = pref;
  }

  window.setErpTheme = function (pref) {
    try { localStorage.setItem(THEME_KEY, pref); } catch (e) {}
    applyTheme(pref);
    announce('Theme changed to ' + pref + ' mode');
  };

  /* ── Modal Focus Management & Trap (WCAG 2.2 AA) ── */
  var _lastFocus = null;
  function getFocusable(container) {
    return Array.prototype.slice.call(
      container.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')
    ).filter(function (el) { return el.offsetParent !== null; });
  }

  var _origOpenModal = window.openModal;
  window.openModal = function (id) {
    _lastFocus = document.activeElement;
    if (typeof _origOpenModal === 'function') _origOpenModal(id);
    else {
      var el = document.getElementById(id);
      if (el) el.classList.add('open');
    }
    var modal = document.getElementById(id);
    if (modal) {
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');
      var layout = document.querySelector('.app-layout');
      if (layout) layout.setAttribute('aria-hidden', 'true');
      var focusables = getFocusable(modal);
      if (focusables.length) focusables[0].focus();
    }
  };

  var _origCloseModal = window.closeModal;
  window.closeModal = function (id) {
    if (typeof _origCloseModal === 'function') _origCloseModal(id);
    else {
      var el = document.getElementById(id);
      if (el) el.classList.remove('open');
    }
    if (!document.querySelector('.modal-overlay.open')) {
      var layout = document.querySelector('.app-layout');
      if (layout) layout.removeAttribute('aria-hidden');
    }
    if (_lastFocus && typeof _lastFocus.focus === 'function') {
      _lastFocus.focus();
      _lastFocus = null;
    }
  };

  document.addEventListener('keydown', function (e) {
    var openModalEl = document.querySelector('.modal-overlay.open');
    if (openModalEl && e.key === 'Escape') {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (openModalEl.id) window.closeModal(openModalEl.id);
      else openModalEl.classList.remove('open');
      return;
    }
    if (openModalEl && e.key === 'Tab') {
      var focusables = getFocusable(openModalEl);
      if (!focusables.length) return;
      var first = focusables[0];
      var last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  });

  /* ── Global Search Quick-Jump ── */
  window.filterErpNav = function (q) {
    var list = document.getElementById('erpSearchResults');
    if (!list) return;
    var term = (q || '').toLowerCase().trim();
    list.querySelectorAll('a').forEach(function (a) {
      var txt = (a.textContent || '').toLowerCase();
      a.style.display = (!term || txt.indexOf(term) !== -1) ? 'flex' : 'none';
    });
  };

  /* ── DOM Ready Init ── */
  document.addEventListener('DOMContentLoaded', function () {
    var pref = 'light';
    try { pref = localStorage.getItem(THEME_KEY) || 'system'; } catch (e) {}
    applyTheme(pref);

    if (window.matchMedia) {
      window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
        var cur = 'system';
        try { cur = localStorage.getItem(THEME_KEY) || 'system'; } catch (e) {}
        if (cur === 'system') applyTheme('system');
      });
    }

    // Desktop sidebar collapse restore
    try {
      if (localStorage.getItem(SB_KEY) === '1' && window.innerWidth > 1024) {
        document.body.classList.add('sb-collapsed');
      }
    } catch (e) {}

    var sbToggle = document.getElementById('sbCollapseBtn');
    if (sbToggle) {
      sbToggle.addEventListener('click', function () {
        var collapsed = document.body.classList.toggle('sb-collapsed');
        sbToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        try { localStorage.setItem(SB_KEY, collapsed ? '1' : '0'); } catch (e) {}
      });
    }

    // Expandable sidebar groups
    document.querySelectorAll('.sb-group-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var targetId = btn.getAttribute('aria-controls');
        var list = targetId ? document.getElementById(targetId) : null;
        if (!list) return;
        var expanded = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        list.classList.toggle('collapsed', expanded);
      });
    });

    // Configurable Global & POS Keyboard Shortcuts (conflict-free)
    var defaultShortcuts = {
      'h': 'index.php?p=dashboard',
      's': 'index.php?p=sales',
      'm': 'index.php?p=medicines',
      'p': 'index.php?p=purchase',
      'i': 'index.php?p=batches',
      'r': 'index.php?p=reports'
    };
    var shortcuts = Object.assign({}, defaultShortcuts, window.ERP_SHORTCUTS || {});
    try {
      var savedSc = JSON.parse(localStorage.getItem('barakmediq_shortcuts') || 'null');
      if (savedSc && typeof savedSc === 'object') shortcuts = Object.assign(shortcuts, savedSc);
    } catch (e) {}

    document.addEventListener('keydown', function (e) {
      var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
      var isTyping = (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable));

      // Ctrl+Shift+K -> Global Search (no browser conflict)
      if (e.ctrlKey && e.shiftKey && !e.altKey && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault();
        if (document.getElementById('erpSearchModal')) window.openModal('erpSearchModal');
        return;
      }
      // Ctrl+/ -> Shortcut Help
      if (e.ctrlKey && !e.altKey && e.key === '/') {
        e.preventDefault();
        if (document.getElementById('erpHelpModal')) window.openModal('erpHelpModal');
        return;
      }

      if (isTyping) return;

      // '/' -> Quick Search when not typing
      if (!e.ctrlKey && !e.altKey && !e.metaKey && e.key === '/') {
        e.preventDefault();
        if (document.getElementById('erpSearchModal')) window.openModal('erpSearchModal');
        return;
      }

      // Alt+Shift+P -> Print Invoice (no browser F10 conflict)
      if (e.altKey && e.shiftKey && !e.ctrlKey && (e.key === 'p' || e.key === 'P')) {
        var printBtn = document.querySelector('.no-print button[onclick*="print"]');
        if (printBtn) {
          e.preventDefault();
          window.print();
          return;
        }
      }

      // Alt+Key App Shortcuts (Alt+H replaces Alt+D to avoid browser address bar focus)
      if (e.altKey && !e.ctrlKey && !e.shiftKey) {
        var k = (e.key || '').toLowerCase();
        if (shortcuts[k]) {
          e.preventDefault();
          window.location.href = shortcuts[k];
          return;
        }
      }

      // POS Contextual Shortcuts (F2-F9, avoiding F10 browser menu bar)
      var posMed = document.getElementById('medicine_id');
      if (posMed) {
        if (e.key === 'F2' || e.key === 'F3') {
          e.preventDefault();
          var wrap = posMed.closest('.srch-sel-wrap');
          var disp = wrap ? wrap.querySelector('.srch-sel-display') : posMed;
          if (disp) disp.click ? disp.click() : disp.focus();
        } else if (e.key === 'F4') {
          e.preventDefault();
          var custSel = document.querySelector('select[name="customer_id"]');
          if (custSel) {
            var cWrap = custSel.closest('.srch-sel-wrap');
            var cDisp = cWrap ? cWrap.querySelector('.srch-sel-display') : custSel;
            if (cDisp) cDisp.click ? cDisp.click() : cDisp.focus();
          }
        } else if (e.key === 'F6') {
          e.preventDefault();
          var discSel = document.querySelector('select[name="discount_id"]');
          if (discSel) discSel.focus();
        } else if (e.key === 'F8') {
          e.preventDefault();
          var paySel = document.getElementById('payment_method');
          if (paySel) paySel.focus();
        } else if (e.key === 'F9') {
          e.preventDefault();
          var finBtn = document.querySelector('form[action="index.php?p=finalize"] button[type="submit"]');
          if (finBtn) finBtn.focus();
        }
      }
    });
  });
})();
