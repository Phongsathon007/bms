/* ============================================================
   Responsive helper - มือถือ/แท็บเล็ต
   - เติม data-label ให้เซลล์ตารางจากหัวตาราง เพื่อแสดงเป็นการ์ด
   - เปิด/ปิด bottom sheet เมนู "เพิ่มเติม"
   ============================================================ */
(function () {
  'use strict';

  function cleanLabel(el) {
    if (!el) return '';
    var c = el.cloneNode(true);
    c.querySelectorAll('.req, .sum-th-sub, .col-meta, svg, .sort-ind, button, .col-flag').forEach(function (n) {
      n.parentNode && n.parentNode.removeChild(n);
    });
    return (c.textContent || '').replace(/\s+/g, ' ').trim();
  }

  function headerLabels(table) {
    var headRow = null;
    var thead = table.querySelector('thead');
    if (thead) {
      var rows = thead.querySelectorAll('tr');
      if (rows.length) headRow = rows[rows.length - 1];
    }
    if (!headRow) return [];
    var map = [];
    var col = 0;
    Array.prototype.forEach.call(headRow.children, function (th) {
      var span = parseInt(th.getAttribute('colspan') || '1', 10) || 1;
      var text = cleanLabel(th);
      for (var i = 0; i < span; i++) map[col + i] = text;
      col += span;
    });
    return map;
  }

  function labelTable(table) {
    if (table.hasAttribute('data-no-cards')) return;
    if (table.closest('[data-no-cards]')) return;
    if (table.classList.contains('no-cards')) return;
    var labels = headerLabels(table);
    if (!labels.length || !labels.some(Boolean)) return;
    table.setAttribute('data-mobile-cards', '');

    table.querySelectorAll('tbody tr, tfoot tr').forEach(function (tr) {
      var cells = Array.prototype.slice.call(tr.children);
      if (!cells.length) return;
      if (cells.length === 1 && (parseInt(cells[0].getAttribute('colspan') || '1', 10) || 1) > 1) {
        tr.classList.add('rc-span-row');
        return;
      }
      if (tr.closest('tfoot')) tr.classList.add('rc-foot-row');
      if (tr.classList.contains('p2-empty')) return;
      var isP2 = table.classList.contains('p2-table');
      var inFoot = !!tr.closest('tfoot');
      var skipLabel = isP2 && inFoot;
      var idx = 0;
      cells.forEach(function (td) {
        var span = parseInt(td.getAttribute('colspan') || '1', 10) || 1;
        var label = labels[idx] || '';
        if (!skipLabel && !td.hasAttribute('data-label') && label) td.setAttribute('data-label', label);
        if (idx === 0 && !isP2) td.classList.add('rc-title');
        if (span > 1) td.classList.add('rc-span');
        if (td.querySelector('input, select, textarea, button, .row-actions, .btn, .sum-dept-link')) {
          td.classList.add('rc-control');
        }
        // ห่อเนื้อหาในเซลล์เพื่อจัดกลุ่ม label / value บนการ์ด
        if (!td.classList.contains('rc-title') && td.childNodes.length) {
          var val = document.createElement('span');
          val.className = 'rc-val';
          while (td.firstChild) val.appendChild(td.firstChild);
          td.appendChild(val);
        }
        idx += span;
      });
    });
  }

  function initTables() {
    document.querySelectorAll('table').forEach(labelTable);
  }

  /* ---------- bottom sheet ---------- */
  function initSheet() {
    var sheet = document.getElementById('mobileSheet');
    if (!sheet) return;
    var openBtn = document.querySelector('[data-sheet-open]');
    var lastFocus = null;

    function open() {
      lastFocus = document.activeElement;
      sheet.hidden = false;
      document.body.classList.add('sheet-open');
      if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
      requestAnimationFrame(function () { sheet.classList.add('is-open'); });
      var closeBtn = sheet.querySelector('.msheet__close');
      if (closeBtn) closeBtn.focus();
    }
    function close() {
      sheet.classList.remove('is-open');
      document.body.classList.remove('sheet-open');
      if (openBtn) openBtn.setAttribute('aria-expanded', 'false');
      var done = function () {
        if (!sheet.classList.contains('is-open')) sheet.hidden = true;
      };
      setTimeout(done, 220);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    if (openBtn) openBtn.addEventListener('click', function () {
      if (sheet.hidden) open(); else close();
    });
    sheet.querySelectorAll('[data-sheet-close]').forEach(function (el) {
      el.addEventListener('click', close);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !sheet.hidden) close();
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 767 && !sheet.hidden) close();
    });
  }

  function boot() {
    initTables();
    initSheet();
    if (document.querySelector('.tab-step-nav')) document.body.classList.add('has-step-nav');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
