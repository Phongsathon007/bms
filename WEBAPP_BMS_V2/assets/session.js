(function () {
  'use strict';

  var cfg = window.BENJAMA_SESSION;
  if (!cfg) return;

  var modal = document.getElementById('sessionModal');
  if (!modal) return;

  var titleEl    = document.getElementById('sessionModalTitle');
  var textEl     = document.getElementById('sessionModalText');
  var countEl    = document.getElementById('sessionModalCountdown');
  var primaryBtn = document.getElementById('sessionModalPrimary');
  var logoutBtn  = document.getElementById('sessionModalLogout');
  var iconEl     = document.getElementById('sessionModalIcon');

  var PING_THROTTLE = 60 * 1000; // ส่งping จากกิจกรรมอย่างมากทุก 1 นาที

  var clockSkew    = cfg.serverTime * 1000 - Date.now();
  var expiresAt    = cfg.expiresAt * 1000;
  var warnBeforeMs = cfg.warnBefore * 1000;

  var mode = null;        // null | 'warn' | 'expired'
  var currentPing = null;
  var lastPingAt = 0;
  var lastFocus = null;

  function serverNow() {
    return Date.now() + clockSkew;
  }

  function applyExpiry(data) {
    if (data && data.server_time) clockSkew = data.server_time * 1000 - Date.now();
    if (data && data.expires_at) expiresAt = data.expires_at * 1000;
  }

  function formatRemain(ms) {
    var total = Math.max(0, Math.ceil(ms / 1000));
    var h = Math.floor(total / 3600);
    var m = Math.floor((total % 3600) / 60);
    var s = total % 60;
    var parts = [];
    if (h > 0) parts.push(h + ' ชั่วโมง');
    if (h > 0 || m > 0) parts.push(m + ' นาที');
    parts.push(s + ' วินาที');
    return parts.join(' ');
  }

  function openModal(nextMode) {
    if (mode === nextMode && !modal.hidden) return;
    var wasHidden = modal.hidden;
    mode = nextMode;
    if (wasHidden) lastFocus = document.activeElement;
    modal.hidden = false;
    modal.setAttribute('data-mode', nextMode);

    if (nextMode === 'warn') {
      titleEl.textContent = 'เซสชันใกล้หมดอายุ';
      textEl.textContent = 'คุณไม่ได้ใช้งานระบบมาสักพัก เซสชันจะหมดอายุในอีก';
      countEl.textContent = '';
      primaryBtn.textContent = 'ทำงานต่อ';
      primaryBtn.setAttribute('aria-label', 'ทำงานต่อและต่ออายุเซสชัน');
      logoutBtn.hidden = false;
    } else {
      titleEl.textContent = 'เซสชันหมดอายุแล้ว';
      textEl.textContent = 'เพื่อความปลอดภัย กรุณาเข้าสู่ระบบอีกครั้ง';
      countEl.textContent = '';
      primaryBtn.textContent = 'ไปหน้าเข้าสู่ระบบ';
      primaryBtn.setAttribute('aria-label', 'ไปหน้าเข้าสู่ระบบ');
      logoutBtn.hidden = true;
    }

    if (wasHidden && primaryBtn.focus) primaryBtn.focus();
  }

  function closeModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    mode = null;
    if (lastFocus && lastFocus.focus) {
      try { lastFocus.focus(); } catch (e) {}
    }
    lastFocus = null;
  }

  function showExpired() {
    openModal('expired');
  }

  function ping(force) {
    if (mode === 'expired') return Promise.resolve(false);
    if (currentPing) return currentPing;

    var now = Date.now();
    if (!force && lastPingAt > 0 && now - lastPingAt < PING_THROTTLE) {
      return Promise.resolve(null);
    }
    lastPingAt = now;

    var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 10000) : null;

    currentPing = fetch(cfg.pingUrl, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'X-CSRF-Token': cfg.csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: new URLSearchParams({ csrf: cfg.csrf }),
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        return { status: res.status, data: data };
      });
    }).then(function (res) {
      currentPing = null;
      if (timer) clearTimeout(timer);
      if (res.status === 200 && res.data && res.data.ok) {
        applyExpiry(res.data);
        if (mode === 'warn') closeModal();
        return true;
      }
      if (res.status === 401) {
        showExpired();
        return false;
      }
      return false;
    }).catch(function () {
      currentPing = null;
      if (timer) clearTimeout(timer);
      return false;
    });

    return currentPing;
  }

  // ต่ออายุเมื่อมีกิจกรรมผู้ใช้ (throttle)
  function activityPing() {
    if (mode === 'expired') return;
    ping(false);
  }
  ['click', 'keydown', 'pointerdown', 'touchstart', 'scroll'].forEach(function (ev) {
    window.addEventListener(ev, activityPing, { passive: true, capture: true });
  });

  primaryBtn.addEventListener('click', function () {
    if (mode === 'expired') {
      window.location.href = cfg.loginUrl;
      return;
    }
    primaryBtn.disabled = true;
    ping(true).then(function (ok) {
      primaryBtn.disabled = false;
      if (ok === true) {
        closeModal();
      } else if (mode === 'warn') {
        // ยังต่ออายุไม่สำเร็จ (เช่น เน็ตหลุด) - รอ tick ถัดไปลองใหม่
      }
    });
  });

  logoutBtn.addEventListener('click', function () {
    var f = document.querySelector('form[action$="logout.php"]');
    if (f) {
      f.submit();
    } else {
      window.location.href = 'login.php';
    }
  });

  function tick() {
    if (mode === 'expired') return;
    var remain = expiresAt - serverNow();

    if (remain <= 0) {
      if (mode === 'warn') countEl.textContent = formatRemain(0);
      // ตรวจกับเซิร์ฟเวอร์ก่อนตัดสิน (เผื่ออีกแท็บหนึ่งต่ออายุไว้) - ถ้า 401 จะขึ้น modal expired เอง
      ping(true).then(function (ok) {
        if (ok !== true && mode !== 'expired') {
          showExpired();
        }
      });
      return;
    }

    if (remain <= warnBeforeMs) {
      openModal('warn');
      countEl.textContent = formatRemain(remain);
    } else if (mode === 'warn') {
      closeModal();
    }
  }

  setInterval(tick, 1000);
  tick();
})();
