/* ============================================================
   PRINT preview - ปรับสเกลกระดาษ A4 ให้พอดีจอบนมือถือ/แท็บเล็ต
   (การพิมพ์จริงใช้ A4 100% ผ่าน @media print)
   ============================================================ */
(function () {
  'use strict';
  var sheet = document.querySelector('.print-stage .sheet');
  var val = document.getElementById('printZoomVal');
  if (!sheet) return;

  var PAPER_PX = 793.7008; // 21cm ที่ 96dpi
  var current = 1;
  var autoFit = true;

  function viewportWidth() {
    return document.documentElement.clientWidth || window.innerWidth || 1024;
  }

  function fitZoom() {
    var vw = viewportWidth();
    if (vw > 1023) return 1;
    var gutter = vw <= 767 ? 20 : 28;
    return Math.max(0.2, Math.min(1, (vw - gutter) / PAPER_PX));
  }

  function apply(z) {
    current = Math.max(0.25, Math.min(1.5, Math.round(z * 1000) / 1000));
    sheet.style.zoom = current;
    if (val) val.textContent = Math.round(current * 100) + '%';
  }

  function applyFit() {
    autoFit = true;
    apply(fitZoom());
  }

  document.querySelectorAll('.ph-zoom [data-zoom]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var act = btn.getAttribute('data-zoom');
      if (act === 'fit') {
        applyFit();
      } else if (act === 'in') {
        autoFit = false;
        apply(current + 0.15);
      } else if (act === 'out') {
        autoFit = false;
        apply(current - 0.15);
      }
    });
  });

  window.addEventListener('resize', function () {
    if (autoFit) apply(fitZoom());
  });

  applyFit();
})();
