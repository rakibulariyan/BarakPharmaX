/**
 * BarakMediQ v1.0 — App JavaScript
 * Developed by Rakibul Ariyan
 */

/* ── Modal helpers (needed early by inline onclick) ── */
function openModal(id) { var el = document.getElementById(id); if (el) el.classList.add('open'); }
function closeModal(id) { var el = document.getElementById(id); if (el) el.classList.remove('open'); }

/* ── Bar chart ── */
function drawBarChart(containerId, values, color) {
  var el = document.getElementById(containerId);
  if (!el || !values || !values.length) return;
  var max = Math.max.apply(null, values.concat([1]));
  var html = '';
  for (var i = 0; i < values.length; i++) {
    var h = Math.max(4, Math.round((values[i] / max) * 88));
    var bg = color || '#0a2342';
    html += '<div style="flex:1;height:' + h + 'px;background:' + bg + ';border-radius:4px 4px 0 0;opacity:.78;transition:opacity .15s;cursor:default" title="\u20b9' + Number(values[i]).toLocaleString('en-IN') + '" onmouseover="this.style.opacity=1" onmouseout="this.style.opacity=.78"></div>';
  }
  el.style.display = 'flex';
  el.style.alignItems = 'flex-end';
  el.style.gap = '3px';
  el.innerHTML = html;
}

/* ── Payment method toggle ── */
function togglePayment() {
  var method = document.getElementById('payment_method');
  if (!method) return;
  document.querySelectorAll('.pay-detail').forEach(function (el) { el.style.display = 'none'; });
  var el = document.getElementById('pay_' + method.value);
  if (el) el.style.display = 'block';
}

/* ── PO row add ── */
var _poIdx = 1;
function addPORow(medOpts) {
  var i = _poIdx++;
  var div = document.createElement('div');
  div.className = 'po-item-row';
  div.style.cssText = 'display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:8px;margin-bottom:8px;align-items:end';
  div.innerHTML =
    '<div><select class="form-control" name="items[' + i + '][medicine_id]"><option value="">\u2014</option>' + medOpts + '</select></div>' +
    '<div><input class="form-control" type="number" name="items[' + i + '][qty]" min="1" placeholder="Qty"></div>' +
    '<div><input class="form-control" type="number" step="0.01" name="items[' + i + '][price]" placeholder="\u20b9 Price"></div>' +
    '<div style="padding-top:22px"><button type="button" class="btn btn-ghost btn-sm" style="color:var(--red)" onclick="if(document.querySelectorAll(\'.po-item-row\').length>1)this.closest(\'.po-item-row\').remove()">\u2715</button></div>';
  var rows = document.getElementById('poRows');
  if (rows) rows.appendChild(div);
}

/* ── Batch loader for POS ── */
function rebuildSearchSelect(sel) {
  if (!sel) return;
  if (sel._srchBuilt) {
    sel._srchBuilt = false;
    var wrap = sel.closest('.srch-sel-wrap');
    if (wrap) {
      wrap.parentNode.insertBefore(sel, wrap);
      wrap.remove();
    }
    if (sel._srchPanel && sel._srchPanel.parentNode) {
      sel._srchPanel.parentNode.removeChild(sel._srchPanel);
      sel._srchPanel = null;
    }
  }
  if (window.buildSearchSelect) window.buildSearchSelect(sel);
}

var _batchReqId = 0;

function loadBatches() {
  var med = document.getElementById('medicine_id');
  var bat = document.getElementById('batch_id');
  var st  = document.getElementById('stock_display');
  var mr  = document.getElementById('mrp_display');
  var ex  = document.getElementById('expiry_display');
  var bn  = document.getElementById('batch_display');
  var ew  = document.getElementById('exp_warn_badge');
  if (!med || !bat) return;
  if (ew) ew.style.display = 'none';
  if (!med.value) {
    bat.innerHTML = '<option value="">Select medicine first</option>';
    if (st) st.textContent = '\u2014';
    if (mr) mr.textContent = '\u2014';
    if (ex) ex.textContent = '\u2014';
    if (bn) bn.textContent = '\u2014';
    rebuildSearchSelect(bat);
    updateBatchInfo();
    return;
  }
  bat.innerHTML = '<option value="">Loading batches\u2026</option>';
  if (st) st.textContent = 'Loading\u2026';
  if (mr) mr.textContent = 'Loading\u2026';
  if (ex) ex.textContent = 'Loading\u2026';
  if (bn) bn.textContent = 'Loading\u2026';
  rebuildSearchSelect(bat);

  var reqId = ++_batchReqId;
  fetch('index.php?p=get_batches&mid=' + encodeURIComponent(med.value))
    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
    .then(function (h) {
      if (reqId !== _batchReqId) return;
      bat.innerHTML = h;
      rebuildSearchSelect(bat);
      updateBatchInfo();
    })
    .catch(function () {
      if (reqId !== _batchReqId) return;
      bat.innerHTML = '<option value="" disabled selected>Error loading batches</option>';
      if (st) st.textContent = 'Error';
      if (mr) mr.textContent = 'Error';
      if (ex) ex.textContent = 'Error';
      if (bn) bn.textContent = 'Error';
      rebuildSearchSelect(bat);
      updateBatchInfo();
    });
}

function updateBatchInfo() {
  var bat = document.getElementById('batch_id');
  var st  = document.getElementById('stock_display');
  var mr  = document.getElementById('mrp_display');
  var ex  = document.getElementById('expiry_display');
  var bn  = document.getElementById('batch_display');
  var ew  = document.getElementById('exp_warn_badge');
  var qty = document.getElementById('qty');
  var addBtn = document.getElementById('addCartBtn');
  if (!bat) return;
  var opt = bat.options[bat.selectedIndex];
  var valid = opt && opt.value && !opt.disabled;
  var s = valid && opt.dataset ? opt.dataset.stock : '';
  var m = valid && opt.dataset ? opt.dataset.mrp : '';
  var e = valid && opt.dataset ? opt.dataset.expiry : '';
  var b = valid && opt.dataset ? opt.dataset.batch : '';
  var soon = valid && opt.dataset && opt.dataset.expiringSoon === '1';

  if (st) st.textContent = s || '\u2014';
  if (mr) mr.textContent = m ? '\u20b9' + parseFloat(m).toFixed(2) : '\u2014';
  if (ex) ex.textContent = e || '\u2014';
  if (bn) bn.textContent = b || '\u2014';
  if (ew) ew.style.display = soon ? 'inline-block' : 'none';
  if (qty) {
    if (s) { qty.max = s; if (parseInt(qty.value, 10) > parseInt(s, 10)) qty.value = s; }
    else { qty.removeAttribute('max'); }
  }
  if (addBtn) addBtn.disabled = !valid;
}

/* ── Sidebar (global so onclick attributes can call these) ── */
function openSidebar() {
  var s = document.getElementById('sidebar');
  var o = document.getElementById('mobOverlay');
  if (s) s.classList.add('open');
  if (o) o.classList.add('open');
}
function closeSidebar() {
  var s = document.getElementById('sidebar');
  var o = document.getElementById('mobOverlay');
  if (s) s.classList.remove('open');
  if (o) o.classList.remove('open');
}

/* ── Everything that needs DOM ready ── */
document.addEventListener('DOMContentLoaded', function () {

  /* Sidebar toggle - bind events in DOMContentLoaded */
  var _sb = document.getElementById('sidebar');
  var _ov = document.getElementById('mobOverlay');
  var _btn = document.getElementById('menuBtn');

  if (_btn) {
    _btn.addEventListener('click', openSidebar);
    _btn.addEventListener('touchend', function (e) { e.preventDefault(); openSidebar(); });
  }
  if (_ov) {
    _ov.addEventListener('click', closeSidebar);
    _ov.addEventListener('touchend', function (e) { e.preventDefault(); closeSidebar(); });
  }

  /* Alert auto-dismiss */
  document.querySelectorAll('.alert').forEach(function (el) {
    setTimeout(function () {
      el.style.transition = 'opacity .4s';
      el.style.opacity = '0';
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 400);
    }, 4500);
  });

  /* Close notification dropdown on outside click */
  var _notifBtn = document.getElementById('notifBtn');
  var _notifDrop = document.getElementById('notifDrop');
  if (_notifBtn && _notifDrop) {
    _notifBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      _notifDrop.style.display = _notifDrop.style.display === 'block' ? 'none' : 'block';
    });
    document.addEventListener('click', function (e) {
      if (_notifDrop.style.display === 'block' && !_notifDrop.contains(e.target)) {
        _notifDrop.style.display = 'none';
      }
    });
  }

  /* data-confirm links */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (el && !confirm(el.getAttribute('data-confirm'))) e.preventDefault();
  });

  /* Escape closes modals, sidebar, and notification dropdown */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.modal-overlay.open').forEach(function (m) { m.classList.remove('open'); });
      closeSidebar();
      if (_notifDrop && _notifDrop.style.display === 'block') {
        _notifDrop.style.display = 'none';
        if (_notifBtn) _notifBtn.setAttribute('aria-expanded', 'false');
      }
    }
  });

  /* Click outside modal closes it */
  document.querySelectorAll('.modal-overlay').forEach(function (m) {
    m.addEventListener('click', function (e) { if (e.target === m) m.classList.remove('open'); });
  });

  /* Payment method init */
  togglePayment();
  var pmEl = document.getElementById('payment_method');
  if (pmEl) pmEl.addEventListener('change', togglePayment);

  /* Highlight active nav link */
  var params = new URLSearchParams(location.search);
  var pg = params.get('p') || '';
  document.querySelectorAll('.sb-nav a').forEach(function (a) {
    var hp = new URLSearchParams(a.search || '');
    if (hp.get('p') === pg) a.classList.add('active');
  });
});

/* ── Searchable Select Component ────────────────────────────────── */
/* Desktop: floating panel below trigger                            */
/* Mobile: fullscreen modal overlay (like native mobile pickers)    */
(function () {
  var isMobile = function () { return window.innerWidth <= 768; };

  // Shared backdrop for mobile modal mode
  var backdrop = null;
  function getBackdrop() {
    if (!backdrop) {
      backdrop = document.createElement('div');
      backdrop.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(6,15,30,.55);z-index:99998;transition:opacity .15s';
      document.body.appendChild(backdrop);
    }
    return backdrop;
  }

  function buildSearchSelect(sel) {
    if (sel._srchBuilt) return;
    sel._srchBuilt = true;
    var wrap = document.createElement('div');
    wrap.className = 'srch-sel-wrap';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('srch-sel-hidden');

    var opts = Array.from(sel.options);
    var display = document.createElement('div');
    display.className = 'srch-sel-display';
    display.setAttribute('tabindex', '0');
    display.setAttribute('role', 'combobox');
    display.setAttribute('aria-expanded', 'false');
    display.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
        e.preventDefault();
        display.click();
      }
    });
    var textEl = document.createElement('span');
    textEl.className = 'srch-sel-text' + (sel.value ? '' : ' srch-sel-placeholder');
    textEl.textContent = sel.value ? (sel.options[sel.selectedIndex] || {}).text : (sel.dataset.placeholder || '— Select —');
    var arrow = document.createElement('span');
    arrow.className = 'srch-sel-arrow';
    arrow.innerHTML = '<svg viewBox="0 0 12 8" width="12" height="8" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 1 6 7 11 1"/></svg>';
    display.appendChild(textEl); display.appendChild(arrow);
    wrap.appendChild(display);

    // Panel appended to BODY
    var panel = document.createElement('div');
    panel.className = 'srch-sel-panel';
    document.body.appendChild(panel);
    sel._srchPanel = panel;

    // Header row with title + close button (mobile only)
    var hdrRow = document.createElement('div');
    hdrRow.className = 'srch-sel-hdr';
    var hdrTitle = document.createElement('span');
    hdrTitle.className = 'srch-sel-hdr-title';
    hdrTitle.textContent = sel.dataset.placeholder || 'Select Option';
    var hdrClose = document.createElement('button');
    hdrClose.type = 'button';
    hdrClose.className = 'srch-sel-hdr-close';
    hdrClose.setAttribute('aria-label', 'Close');
    hdrClose.innerHTML = '&#x2715;';
    hdrClose.addEventListener('click', function (e) { e.stopPropagation(); close(); });
    hdrRow.appendChild(hdrTitle); hdrRow.appendChild(hdrClose);
    panel.appendChild(hdrRow);

    var inputWrap = document.createElement('div');
    inputWrap.className = 'srch-sel-input-wrap';
    var input = document.createElement('input');
    input.type = 'text';
    input.className = 'srch-sel-input';
    input.placeholder = 'Search...'; input.autocomplete = 'off';
    var clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'srch-sel-clear';
    clearBtn.setAttribute('aria-label', 'Clear search');
    clearBtn.innerHTML = '&#x2715;';
    clearBtn.style.display = 'none';
    clearBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      input.value = '';
      clearBtn.style.display = 'none';
      renderOpts('');
      input.focus();
    });
    inputWrap.appendChild(input); inputWrap.appendChild(clearBtn); panel.appendChild(inputWrap);
    var list = document.createElement('div');
    list.className = 'srch-sel-list';
    list.setAttribute('role', 'listbox');
    panel.appendChild(list);

    function applyDesktopStyle() {
      panel.classList.remove('is-mobile');
      panel.style.left = '';
      panel.style.width = '';
      panel.style.top = '';
      panel.style.bottom = '';
      panel.style.maxHeight = '';
    }

    function applyMobileStyle() {
      panel.classList.add('is-mobile');
      panel.style.left = '';
      panel.style.width = '';
      panel.style.top = '';
      panel.style.bottom = '';
      panel.style.maxHeight = '';
    }

    applyDesktopStyle(); // default

    function positionPanel() {
      if (isMobile()) return; // mobile uses bottom sheet, no positioning needed
      var rect = display.getBoundingClientRect();
      var vpH = window.innerHeight;
      var vpW = window.innerWidth;
      var spaceBelow = vpH - rect.bottom - 8;
      var spaceAbove = rect.top - 8;
      var minH = 180;

      if (spaceBelow >= minH || spaceBelow >= spaceAbove) {
        panel.style.top = (rect.bottom + 2) + 'px';
        panel.style.bottom = 'auto';
        panel.style.maxHeight = Math.max(minH, Math.min(320, spaceBelow)) + 'px';
      } else {
        panel.style.bottom = (vpH - rect.top + 2) + 'px';
        panel.style.top = 'auto';
        panel.style.maxHeight = Math.max(minH, Math.min(320, spaceAbove)) + 'px';
      }

      var panelW = Math.max(rect.width, 240);
      var leftPos = rect.left;
      if (leftPos + panelW > vpW - 8) leftPos = vpW - panelW - 8;
      if (leftPos < 4) leftPos = 4;
      panel.style.left = leftPos + 'px';
      panel.style.width = Math.min(panelW, vpW - 8) + 'px';
    }

    var activeIdx = -1;

    function updateHighlight(items) {
      items.forEach(function (el, idx) {
        el.classList.toggle('highlighted', idx === activeIdx);
      });
      if (activeIdx >= 0 && items[activeIdx]) {
        items[activeIdx].scrollIntoView({ block: 'nearest' });
      }
    }

    function appendHighlighted(el, text, q) {
      if (!q) { el.textContent = text; return; }
      var lower = text.toLowerCase();
      var idx = lower.indexOf(q);
      if (idx === -1) { el.textContent = text; return; }
      if (idx > 0) el.appendChild(document.createTextNode(text.slice(0, idx)));
      var mark = document.createElement('mark');
      mark.className = 'srch-hl';
      mark.textContent = text.slice(idx, idx + q.length);
      el.appendChild(mark);
      if (idx + q.length < text.length) el.appendChild(document.createTextNode(text.slice(idx + q.length)));
    }

    function renderOpts(filter) {
      list.innerHTML = '';
      activeIdx = -1;
      var q = (filter || '').trim().toLowerCase();
      clearBtn.style.display = q ? 'inline-flex' : 'none';
      var shown = 0;
      opts = Array.from(sel.options);
      opts.forEach(function (o) {
        if (!o.value && !o.text.trim()) return;
        var hay = ((o.dataset && o.dataset.search ? o.dataset.search + ' ' : '') + o.text).toLowerCase();
        if (q && hay.indexOf(q) === -1) return;
        var item = document.createElement('div');
        item.className = 'srch-sel-opt';
        item.setAttribute('role', 'option');
        appendHighlighted(item, o.text, q);
        item._optRef = o;
        if (o.disabled) {
          item.classList.add('disabled');
          item.setAttribute('aria-disabled', 'true');
        } else {
          if (o.value === sel.value) {
            item.classList.add('selected');
            item.setAttribute('aria-selected', 'true');
          }
          item.addEventListener('mousedown', function (e) { e.preventDefault(); selectOpt(o); });
          item.addEventListener('touchend', function (e) { e.preventDefault(); selectOpt(o); });
        }
        list.appendChild(item);
        shown++;
      });
      if (shown === 0) {
        var none = document.createElement('div');
        none.className = 'srch-sel-opt no-results';
        none.textContent = 'No results found';
        list.appendChild(none);
      }
    }

    function selectOpt(o) {
      if (!o || o.disabled) return;
      sel.value = o.value;
      if (o.value) {
        textEl.textContent = o.text;
        textEl.classList.remove('srch-sel-placeholder');
      } else {
        textEl.textContent = sel.dataset.placeholder || o.text || '— Select —';
        textEl.classList.add('srch-sel-placeholder');
      }
      close();
      var ev = new Event('change', { bubbles: true });
      sel.dispatchEvent(ev);
    }

    function open() {
      // Close any other open panels first
      document.querySelectorAll('._srch-open').forEach(function (p) {
        p.classList.remove('open', '_srch-open');
      });

      if (isMobile()) {
        applyMobileStyle();
        var bk = getBackdrop();
        bk.style.display = 'block';
        bk.onclick = function () { close(); };
      } else {
        applyDesktopStyle();
        positionPanel();
      }

      panel.classList.add('open', '_srch-open');
      display.classList.add('open');
      display.setAttribute('aria-expanded', 'true');
      renderOpts('');
      input.value = '';
      // Delay focus slightly on mobile to let animation settle
      setTimeout(function () { input.focus(); }, isMobile() ? 100 : 0);
    }

    function close() {
      panel.classList.remove('open', '_srch-open');
      display.classList.remove('open');
      display.setAttribute('aria-expanded', 'false');
      input.blur();
      var bk = getBackdrop();
      bk.style.display = 'none';
      bk.onclick = null;
    }

    input.addEventListener('keydown', function (e) {
      var items = Array.from(list.querySelectorAll('.srch-sel-opt:not(.disabled):not(.no-results)'));
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (items.length) { activeIdx = (activeIdx + 1) % items.length; updateHighlight(items); }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (items.length) { activeIdx = (activeIdx - 1 + items.length) % items.length; updateHighlight(items); }
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (activeIdx >= 0 && items[activeIdx]) {
          selectOpt(items[activeIdx]._optRef);
        } else if (items.length === 1) {
          selectOpt(items[0]._optRef);
        }
      } else if (e.key === 'Escape') {
        e.preventDefault();
        close();
        display.focus();
      }
    });

    display.addEventListener('click', function (e) {
      e.stopPropagation();
      if (panel.classList.contains('_srch-open')) close(); else open();
    });
    input.addEventListener('input', function () { renderOpts(input.value); });
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target) && !panel.contains(e.target)) close();
    });
    window.addEventListener('scroll', function () { if (panel.classList.contains('_srch-open') && !isMobile()) positionPanel(); }, true);
    window.addEventListener('resize', function () { if (panel.classList.contains('_srch-open')) { if (isMobile()) applyMobileStyle(); else { applyDesktopStyle(); positionPanel(); } } });
  }

  // Auto-init all selects with data-searchable attribute
  function initAll() {
    document.querySelectorAll('select[data-searchable]').forEach(buildSearchSelect);
  }
  document.addEventListener('DOMContentLoaded', initAll);
  window.initSearchableSelects = initAll;
  window.buildSearchSelect = buildSearchSelect;
})();

/* ── PWA Service Worker & Install Prompt (Desktop + Mobile) ── */
(function () {
  var cfg = window.__BMQ_PWA__ || {};
  var swUrl = cfg.swUrl || './sw.js';
  var scope = cfg.scope || './';

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(swUrl, { scope: scope }).catch(function () {});
    });
  }

  var deferredPrompt = null;
  var isStandalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
    || window.navigator.standalone === true;
  var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent || '') && !window.MSStream;

  function getInstallButtons() {
    return document.querySelectorAll('#pwaInstallBtn, [data-pwa-install]');
  }

  function setInstallVisible(show) {
    getInstallButtons().forEach(function (btn) {
      btn.style.display = show ? (btn.dataset.display || 'inline-flex') : 'none';
    });
  }

  function showIosHint() {
    var existing = document.getElementById('bmqIosInstallHint');
    if (existing) existing.remove();
    var box = document.createElement('div');
    box.id = 'bmqIosInstallHint';
    box.style.cssText = 'position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:9999;background:#0a2342;color:#fff;padding:12px 16px;border-radius:12px;box-shadow:0 10px 28px rgba(0,0,0,.25);max-width:92vw;width:360px;font-size:.85rem;line-height:1.45;display:flex;align-items:flex-start;gap:10px';
    box.innerHTML = '<div style="flex:1"><strong>Install App</strong><br>Tap the <strong>Share</strong> button in Safari, then tap <strong>Add to Home Screen</strong>.</div>'
      + '<button type="button" aria-label="Close" style="background:none;border:0;color:#cbd5e1;font-size:1.1rem;cursor:pointer;padding:0 4px;line-height:1">&times;</button>';
    box.querySelector('button').onclick = function () { box.remove(); };
    document.body.appendChild(box);
    setTimeout(function () { if (box.parentNode) box.remove(); }, 9000);
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    if (!isStandalone) setInstallVisible(true);
  });

  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    setInstallVisible(false);
  });

  document.addEventListener('DOMContentLoaded', function () {
    if (isStandalone) {
      setInstallVisible(false);
      return;
    }
    if (deferredPrompt || isIos) {
      setInstallVisible(true);
    }
    getInstallButtons().forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (deferredPrompt) {
          deferredPrompt.prompt();
          deferredPrompt.userChoice.then(function (res) {
            if (res && res.outcome === 'accepted') setInstallVisible(false);
            deferredPrompt = null;
          }).catch(function () {});
        } else if (isIos) {
          showIosHint();
        }
      });
    });
  });
})();
