<?php
require_once __DIR__ . '/inc/layout.php';

if (current_user()) {
    redirect('dashboard.php');
}

$err = '';
$expired = isset($_GET['expired']);
$now = time();
$maxFails  = 5;
$lockSecs  = 300;

// กัน brute-force: ถ้าล็อกอยู่ให้แจ้งเวลา แล้วข้ามการตรวจรหัสผ่าน
$lockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);
if ($lockedUntil > $now) {
    $waitMin = (int)ceil(($lockedUntil - $now) / 60);
    $err = "ลองเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารออีก {$waitMin} นาทีแล้วลองใหม่";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $row = one('SELECT * FROM TBUsers WHERE username = ?', [$username]);
    if ($row && password_verify($password, $row['password'])) {
        unset($_SESSION['login_fails'], $_SESSION['login_locked_until']);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (string)$row['user_id'];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['csrf']); // ออก token ใหม่หลังล็อกอิน
        redirect('dashboard.php');
    }
    $fails = (int)($_SESSION['login_fails'] ?? 0) + 1;
    if ($fails >= $maxFails) {
        $_SESSION['login_fails'] = 0;
        $_SESSION['login_locked_until'] = $now + $lockSecs;
        $err = 'ลองเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารออีก 5 นาทีแล้วลองใหม่';
    } else {
        $_SESSION['login_fails'] = $fails;
        $left = $maxFails - $fails;
        $err = "ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง (เหลือโอกาสอีก {$left} ครั้ง)";
    }
}

page_head('เข้าสู่ระบบ');
?>
<div class="auth-shell">
  <section class="auth-aside">
    <a class="auth-brand" href="login.php">
      <span class="crest crest-lg crest--img"><img src="assets/LOGO_BMS.png" alt="<?= h(SCHOOL_NAME) ?>"></span>
      <span>
        <b><?= h(SCHOOL_NAME) ?></b>
        <small><?= h(APP_TITLE) ?></small>
      </span>
    </a>

    <div class="auth-copy">
      <span class="eyebrow eyebrow-light">ระบบรายงานออนไลน์</span>
      <h1>รายงานการใช้<br>หลักสูตรสถานศึกษา</h1>
      <p>รวมข้อมูลการสอน การนิเทศ และผลสัมฤทธิ์ของครูไว้ในที่เดียว พร้อมติดตามการตรวจอนุมัติอย่างโปร่งใส</p>
    </div>

    <ul class="auth-list">
      <li><?= ui_icon('check') ?><span>กรอกรายงานครบทั้ง 3 ส่วนในที่เดียว</span></li>
      <li><?= ui_icon('check') ?><span>ติดตามสถานะการตรวจและอนุมัติได้ทันที</span></li>
      <li><?= ui_icon('check') ?><span>พิมพ์หรือบันทึกเป็น PDF เพื่อจัดเก็บ</span></li>
    </ul>

    <div class="auth-note"><?= h(SCHOOL_NAME) ?> · ระบบรายงานการใช้หลักสูตรสถานศึกษา</div>
  </section>

  <section class="auth-card">
    <div class="auth-card-head">
      <span class="eyebrow">ยินดีต้อนรับ</span>
      <h2>เข้าสู่ระบบ</h2>
      <p>ใช้บัญชีที่โรงเรียนออกให้เพื่อเข้าใช้งาน</p>
    </div>

    <?php if ($expired): ?><div class="flash flash-warn">เซสชันของคุณหมดอายุแล้ว กรุณาเข้าสู่ระบบอีกครั้ง</div><?php endif; ?>
    <?php if ($err): ?><div class="flash flash-err"><?= h($err) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <div class="field">
        <label class="f" for="u">ชื่อผู้ใช้ <span class="req">*</span></label>
        <div class="input-wrap">
          <?= ui_icon('user') ?>
          <input id="u" type="text" name="username" required autofocus value="<?= h($_POST['username'] ?? '') ?>">
        </div>
      </div>
      <div class="field">
        <label class="f" for="p">รหัสผ่าน <span class="req">*</span></label>
        <div class="input-wrap has-toggle">
          <?= ui_icon('lock') ?>
          <input id="p" type="password" name="password" required>
          <button class="pw-toggle" type="button" data-pw-toggle="#p" aria-label="แสดงรหัสผ่าน" aria-pressed="false">
            <span class="pw-ico-on"><?= ui_icon('eye') ?></span>
            <span class="pw-ico-off"><?= ui_icon('eye-off') ?></span>
          </button>
        </div>
      </div>
      <button class="btn btn-block" type="submit">เข้าสู่ระบบ <?= ui_icon('arrow') ?></button>
    </form>

    <p class="auth-help">ลืมรหัสผ่าน? กรุณาติดต่อผู้ดูแลระบบหรือหัวหน้ากลุ่มสาระ</p>
  </section>
</div>
<?php page_foot();
