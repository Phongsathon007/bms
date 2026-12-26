<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $old = $_POST['old'] ?? '';
    $new = $_POST['new'] ?? '';
    $new2 = $_POST['new2'] ?? '';
    $row = one('SELECT password FROM TBUsers WHERE user_id = ?', [$user['user_id']]);

    if (!$row || !password_verify($old, $row['password'])) {
        flash('รหัสผ่านเดิมไม่ถูกต้อง', 'err');
    } elseif (strlen($new) < 8) {
        flash('รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร', 'err');
    } elseif ($new !== $new2) {
        flash('รหัสผ่านใหม่ทั้งสองช่องไม่ตรงกัน', 'err');
    } else {
        q('UPDATE TBUsers SET password = ? WHERE user_id = ?',
          [password_hash($new, PASSWORD_DEFAULT), $user['user_id']]);
        flash('เปลี่ยนรหัสผ่านแล้ว');
    }
    redirect('password.php');
}

page_head('เปลี่ยนรหัสผ่าน', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">บัญชีของฉัน</span>
    <h1>เปลี่ยนรหัสผ่าน</h1>
    <p class="page-sub">ตั้งรหัสผ่านใหม่ที่จำง่ายและปลอดภัยสำหรับการเข้าใช้งานครั้งถัดไป</p>
  </div>
</div>

<div class="card" style="max-width:560px;margin-inline:auto">
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div class="field">
      <label class="f" for="old">รหัสผ่านเดิม <span class="req">*</span></label>
      <div class="input-wrap">
        <?= ui_icon('lock') ?>
        <input id="old" type="password" name="old" required autocomplete="current-password">
      </div>
    </div>
    <div class="field">
      <label class="f" for="new">รหัสผ่านใหม่ <span class="req">*</span></label>
      <div class="input-wrap">
        <?= ui_icon('key') ?>
        <input id="new" type="password" name="new" required autocomplete="new-password">
      </div>
    </div>
    <div class="field">
      <label class="f" for="new2">รหัสผ่านใหม่ (อีกครั้ง) <span class="req">*</span></label>
      <div class="input-wrap">
        <?= ui_icon('key') ?>
        <input id="new2" type="password" name="new2" required autocomplete="new-password">
      </div>
    </div>
    <p class="hint">รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร</p>
    <div style="display:flex;justify-content:flex-end;margin-top:14px;">
      <button class="btn" type="submit"><?= ui_icon('check') ?>บันทึกรหัสผ่านใหม่</button>
    </div>
  </form>
</div>
<?php page_foot(); ?>
