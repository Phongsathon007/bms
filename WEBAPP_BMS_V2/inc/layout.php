<?php
require_once __DIR__ . '/helpers.php';

/** ไอคอน SVG แบบเส้น (ไม่พึ่งไลบรารีภายนอก) */
function ui_icon(string $name, string $class = 'ico'): string
{
    $icons = [
        'home'     => '<path d="M3 10.7 12 3l9 7.7"/><path d="M5.5 9.2V21h13V9.2"/><path d="M9.5 21v-6h5v6"/>',
        'report'   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="m10.9 12.1 8-8"/><path d="m15.5 7.5 2 2M17.5 5.5l2 2"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'archive'  => '<rect x="3" y="4" width="18" height="5" rx="1.5"/><path d="M5 9v10.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V9"/><path d="M10 13h4"/>',
        'check'    => '<path d="m5 12 4 4L19 6"/>',
        'alert'    => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 4.3 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.3a2 2 0 0 0-3.4 0z"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'  => '<path d="M3 3l18 18"/><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.2"/><path d="M6.6 6.7A17.4 17.4 0 0 0 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4.1-.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'db'       => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v7c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path d="M4 12v7c0 1.66 3.58 3 8 3s8-1.34 8-3v-7"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 19h16"/>',
        'upload'   => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M4 19h16"/>',
        'history'  => '<path d="M3 12a9 9 0 1 0 2.8-6.5L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'trash'    => '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
        'shield'   => '<path d="M12 3 4 6v6c0 5 3.4 8 8 9 4.6-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'filter'   => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
    ];
    $path = $icons[$name] ?? '';
    if ($path === '') {
        return '';
    }
    return '<svg class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $path . '</svg>';
}

/** ตัวนำหน้า relative path: หน้าใน /admin/ ต้องถอยขึ้นหนึ่งชั้น */
function layout_base(): string
{
    return strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false ? '../' : '';
}

/** หัวหน้าเว็บ + เมนู */
function page_head(string $title, ?array $user = null): void
{
    $GLOBALS['__layout_user'] = $user;
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $base   = layout_base(); // '' สำหรับหน้าในราก, '../' สำหรับหน้าใน /admin/

    $homeOn    = in_array($script, ['dashboard.php', 'report.php', 'create_report.php'], true);
    $reviewOn  = in_array($script, ['review.php', 'review_list.php'], true);
    $profileOn = $script === 'profile.php';
    $yearOn    = $script === 'academic_year.php';
    $passOn    = $script === 'password.php';
    $canProfile = $user && in_array($user['role'], ['TEACHER', 'DEPT_HEAD', 'CURRICULUM_OFFICER', 'DIRECTOR'], true) && !empty($user['teacher_id']);

    // เมนูผู้ดูแลระบบ (แสดงเฉพาะ ADMIN และเฉพาะเมื่ออยู่ในโฟลเดอร์ /admin/)
    $isAdmin    = $user && ($user['role'] ?? '') === 'ADMIN';
    $inAdminDir = $base === '../';
    $adminOn    = [
        'overview' => $inAdminDir && $script === 'index.php',
        'tables'   => $inAdminDir && in_array($script, ['tables.php', 'table.php', 'row.php'], true),
        'backup'   => $inAdminDir && $script === 'backup.php',
        'restore'  => $inAdminDir && $script === 'restore.php',
        'audit'    => $inAdminDir && $script === 'audit.php',
    ];

    $initial = '';
    if ($user) {
        $first   = trim((string)($user['teacher_name'] ?? ''));
        $initial = $first !== ''
            ? (function_exists('mb_substr') ? mb_substr($first, 0, 1, 'UTF-8') : substr($first, 0, 1))
            : '';
    }
    // ADMIN อาจไม่มีข้อมูลครูผูกอยู่ → แสดงชื่อผู้ใช้แทน
    $displayName = $user ? trim(teacher_name($user)) : '';
    if ($user && $displayName === '') {
        $displayName = (string)($user['username'] ?? '');
    }
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b4634">
<title><?= h($title) ?> - <?= h(APP_TITLE) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $base ?>assets/app.css?v=<?= @filemtime(__DIR__ . '/../assets/app.css') ?: '1' ?>">
</head>
<body class="<?= $user ? 'app' : 'auth' ?>">
<a class="skip-link" href="#main">ข้ามไปที่เนื้อหา</a>

<?php if ($user): ?>
<aside class="sidebar" id="sidebar" aria-label="เมนูหลัก">
  <a class="side-brand" href="<?= $base ?>dashboard.php">
    <span class="crest">บ.</span>
    <span class="side-brand-copy">
      <b><?= h(SCHOOL_NAME) ?></b>
      <small><?= h(APP_TITLE) ?></small>
    </span>
  </a>

  <nav class="side-nav">
    <span class="side-label">เมนูหลัก</span>
    <a class="<?= $homeOn ? 'is-active' : '' ?>" href="<?= $base ?>dashboard.php"<?= $homeOn ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('home') ?><span>หน้าหลัก</span>
    </a>
    <?php if (is_manager($user)): ?>
    <a class="<?= $reviewOn ? 'is-active' : '' ?>" href="<?= $base ?>review_list.php"<?= $reviewOn ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('report') ?><span>รายงานในกลุ่มสาระ</span>
    </a>
    <?php endif; ?>
    <?php if ($canProfile): ?>
    <a class="<?= $profileOn ? 'is-active' : '' ?>" href="<?= $base ?>profile.php"<?= $profileOn ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('user') ?><span>ข้อมูลส่วนตัว</span>
    </a>
    <?php endif; ?>
    <?php if ($user && can_set_year($user)): ?>
    <a class="<?= $yearOn ? 'is-active' : '' ?>" href="<?= $base ?>academic_year.php"<?= $yearOn ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('calendar') ?><span>ปีการศึกษา</span>
    </a>
    <?php endif; ?>
    <a class="<?= $passOn ? 'is-active' : '' ?>" href="<?= $base ?>password.php"<?= $passOn ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('key') ?><span>เปลี่ยนรหัสผ่าน</span>
    </a>

    <?php if ($isAdmin): ?>
    <span class="side-label">ผู้ดูแลระบบ</span>
    <a class="<?= $adminOn['overview'] ? 'is-active' : '' ?>" href="<?= $base ?>admin/index.php"<?= $adminOn['overview'] ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('db') ?><span>ภาพรวมฐานข้อมูล</span>
    </a>
    <a class="<?= $adminOn['tables'] ? 'is-active' : '' ?>" href="<?= $base ?>admin/tables.php"<?= $adminOn['tables'] ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('list') ?><span>ตารางทั้งหมด</span>
    </a>
    <a class="<?= $adminOn['backup'] ? 'is-active' : '' ?>" href="<?= $base ?>admin/backup.php"<?= $adminOn['backup'] ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('download') ?><span>สำรองข้อมูล</span>
    </a>
    <a class="<?= $adminOn['restore'] ? 'is-active' : '' ?>" href="<?= $base ?>admin/restore.php"<?= $adminOn['restore'] ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('upload') ?><span>กู้คืนข้อมูล</span>
    </a>
    <a class="<?= $adminOn['audit'] ? 'is-active' : '' ?>" href="<?= $base ?>admin/audit.php"<?= $adminOn['audit'] ? ' aria-current="page"' : '' ?>>
      <?= ui_icon('history') ?><span>ประวัติการใช้งาน</span>
    </a>
    <?php endif; ?>
  </nav>

  <div class="side-foot">
    <div class="side-user">
      <span class="avatar"><?= $initial !== '' ? h($initial) : ui_icon('user') ?></span>
      <span class="side-user-copy">
        <b><?= h($displayName) ?></b>
        <small><?= h(role_label($user['role'])) ?></small>
      </span>
    </div>
    <form class="logout-form" method="post" action="<?= $base ?>logout.php">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button class="side-logout" type="submit"><?= ui_icon('logout') ?><span>ออกจากระบบ</span></button>
    </form>
  </div>
</aside>
<div class="scrim" data-nav-close aria-hidden="true"></div>

<div class="app-body">
  <header class="topbar">
    <button class="menu-btn" type="button" aria-label="เปิดเมนู" aria-controls="sidebar" aria-expanded="false">
      <?= ui_icon('menu') ?>
    </button>
    <a class="topbar-brand" href="<?= $base ?>dashboard.php">
      <span class="crest crest-sm">บ.</span>
      <span><?= h(SCHOOL_NAME) ?></span>
    </a>
    <div class="topbar-greet">
      <span>ยินดีต้อนรับกลับ</span>
      <b><?= h($displayName) ?></b>
    </div>
    <div class="topbar-spacer"></div>
    <?php if ($canProfile): ?>
    <a class="icon-btn" href="<?= $base ?>profile.php" title="ข้อมูลส่วนตัว">
      <?= ui_icon('user') ?><span>ข้อมูลส่วนตัว</span>
    </a>
    <?php endif; ?>
    <a class="icon-btn" href="<?= $base ?>password.php" title="เปลี่ยนรหัสผ่าน">
      <?= ui_icon('key') ?><span>เปลี่ยนรหัสผ่าน</span>
    </a>
    <form class="logout-form" method="post" action="<?= $base ?>logout.php">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button class="icon-btn icon-btn-danger" type="submit" title="ออกจากระบบ">
        <?= ui_icon('logout') ?><span>ออกจากระบบ</span>
      </button>
    </form>
  </header>
  <main id="main" class="page">
<?php else: ?>
  <main id="main" class="page page-auth">
<?php endif; ?>

<?php if ($user): ?>
<?php foreach (flashes() as $f): ?>
  <div class="flash <?= $f['t'] === 'err' ? 'flash-err' : 'flash-ok' ?>"><?= h($f['m']) ?></div>
<?php endforeach; ?>
<?php endif;
}

function page_foot(): void
{
    $user = $GLOBALS['__layout_user'] ?? null;
    $base = layout_base();
    ?>
</main>
<script>
(function () {
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    var input = document.querySelector(btn.getAttribute('data-pw-toggle'));
    if (!input) return;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.classList.toggle('is-visible', show);
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
      input.focus();
    });
  });
})();
</script>
<?php if ($user): ?>
      <footer class="foot">
        <span><?= h(SCHOOL_NAME) ?> · <?= h(APP_TITLE) ?></span>
      </footer>
    </div>

    <div class="session-modal" id="sessionModal" hidden>
      <div class="session-modal__card" role="dialog" aria-modal="true"
           aria-labelledby="sessionModalTitle" aria-describedby="sessionModalText">
        <span class="session-modal__icon" id="sessionModalIcon" aria-hidden="true">!</span>
        <h3 id="sessionModalTitle">เซสชันใกล้หมดอายุ</h3>
        <p id="sessionModalText"></p>
        <p class="session-modal__countdown" id="sessionModalCountdown" aria-live="polite"></p>
        <div class="session-modal__actions">
          <button type="button" class="btn btn-line" id="sessionModalLogout">ออกจากระบบ</button>
          <button type="button" class="btn" id="sessionModalPrimary">ทำงานต่อ</button>
        </div>
      </div>
    </div>

    <script>
    window.BENJAMA_SESSION = <?= json_encode([
        'lifetime'    => SESSION_LIFETIME,
        'warnBefore'  => SESSION_WARN_BEFORE,
        'expiresAt'   => (int)($_SESSION['last_activity'] ?? time()) + SESSION_LIFETIME,
        'serverTime'  => time(),
        'pingUrl'     => $base . 'session_ping.php',
        'loginUrl'    => $base . 'login.php?expired=1',
        'csrf'        => csrf_token(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="<?= $base ?>assets/session.js?v=<?= @filemtime(__DIR__ . '/../assets/session.js') ?: '1' ?>"></script>
    <script>
    (function () {
      var body = document.body;
      var btn = document.querySelector('.menu-btn');
      var scrim = document.querySelector('[data-nav-close]');
      function setOpen(open) {
        body.classList.toggle('nav-open', open);
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
      if (btn) btn.addEventListener('click', function () { setOpen(!body.classList.contains('nav-open')); });
      if (scrim) scrim.addEventListener('click', function () { setOpen(false); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
      document.querySelectorAll('.side-nav a').forEach(function (a) {
        a.addEventListener('click', function () { if (window.innerWidth < 1024) setOpen(false); });
      });
      window.addEventListener('resize', function () { if (window.innerWidth >= 1024) setOpen(false); });
    })();
    </script>
<?php else: ?>
      <footer class="foot foot-auth">
        <span><?= h(SCHOOL_NAME) ?> · <?= h(APP_TITLE) ?></span>
      </footer>
<?php endif; ?>
</body>
</html><?php
}

/** หน้าแจ้งข้อผิดพลาด (400 / 403 / 404) ในธีมเดียวกับเว็บ พร้อมปุ่มกลับหน้าหลักและย้อนกลับ */
function error_page(int $code, string $title, string $message, ?array $user = null): void
{
    http_response_code($code);
    [$reason, $icon, $tone] = [
        400 => ['Bad Request', 'alert', 'err-other'],
        403 => ['Forbidden', 'shield', 'err-403'],
        404 => ['Not Found', 'search', 'err-404'],
    ][$code] ?? ['Error', 'alert', 'err-other'];
    $backUrl = layout_base() . 'dashboard.php';

    page_head($title, $user);
    ?>
    <div class="error-page">
      <div class="error-card <?= $tone ?>" role="alert">
        <span class="error-code"><?= $code ?> <?= h($reason) ?></span>
        <span class="error-icon" aria-hidden="true"><?= ui_icon($icon) ?></span>
        <h1><?= h($title) ?></h1>
        <p><?= h($message) ?></p>
        <div class="error-actions">
          <a class="btn" href="<?= h($backUrl) ?>"><?= ui_icon('home') ?>กลับหน้าหลัก</a>
          <a class="btn btn-line" href="<?= h($backUrl) ?>" onclick="if (window.history.length > 1) { window.history.back(); return false; }"><?= ui_icon('arrow') ?>ย้อนกลับ</a>
        </div>
      </div>
    </div>
    <?php
    page_foot();
    exit;
}

/** 404 ไม่พบรายงาน - ใช้ร่วมกันทุกหน้าที่เปิดรายงาน */
function error_report_not_found(string $id, array $user): void
{
    error_page(404, 'ไม่พบรายงาน', 'ไม่พบรายงานรหัส ' . ($id !== '' ? $id : '-') . ' ในระบบ หรือรายงานอาจถูกลบไปแล้ว', $user);
}

/** 403 ไม่มีสิทธิ์เปิดรายงาน - ใช้ร่วมกันทุกหน้าที่เปิดรายงาน */
function error_report_denied(array $user): void
{
    error_page(403, 'คุณไม่มีสิทธิ์เปิดรายงานฉบับนี้', 'รายงานฉบับนี้เป็นของครูท่านอื่น และบัญชีของคุณไม่มีสิทธิ์เข้าถึง', $user);
}

/** ป้ายสถานะรายงาน */
function badge(string $status): string
{
    return '<span class="badge ' . status_class($status) . '">' . h(status_label($status)) . '</span>';
}
