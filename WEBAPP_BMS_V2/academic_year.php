<?php
/**
 * ตั้งค่าปีการศึกษาที่ใช้งานในระบบ (ADMIN / เจ้าหน้าที่งานหลักสูตร)
 */
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!can_set_year($user)) {
    error_page(403, 'หน้านี้สำหรับผู้ดูแลระบบและเจ้าหน้าที่งานหลักสูตร', 'บัญชีของคุณไม่มีสิทธิ์กำหนดปีการศึกษา', $user);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $yearBe = (int)($_POST['year_be'] ?? 0);
    if ($yearBe < 2500 || $yearBe > 2700) {
        flash('ปีการศึกษาต้องอยู่ระหว่าง 2500 ถึง 2700', 'err');
        redirect('academic_year.php');
    }
    try {
        set_active_year($yearBe, $user);
        flash('กำหนดปีการศึกษาที่ใช้งานเป็น ' . $yearBe . ' แล้ว');
    } catch (Throwable $e) {
        flash('บันทึกปีการศึกษาไม่สำเร็จ: ' . $e->getMessage(), 'err');
    }
    redirect('academic_year.php');
}

$yearBe    = active_year();
$choices   = year_choices();
$settings  = app_settings();
$updatedBy = trim((string)($settings['updated_by'] ?? ''));
$updatedAt = (string)($settings['updated_at'] ?? '');
$pendingOther = (int)scalar(
    "SELECT COUNT(*) FROM TBReport WHERE status = 'PENDING' AND academic_year <> ?",
    [$yearBe]
);
$stats = one(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'PENDING'), 0) AS pending,
            COALESCE(SUM(status = 'APPROVED'), 0) AS approved
       FROM TBReport
      WHERE academic_year = ?",
    [$yearBe]
) ?? ['total' => 0, 'pending' => 0, 'approved' => 0];
$totalReports   = (int)($stats['total'] ?? 0);
$pendingReports = (int)($stats['pending'] ?? 0);
$approvedReports = (int)($stats['approved'] ?? 0);

$impacts = [
    ['home', 'หน้าหลักของครู', 'ปุ่มสร้างรายงานและสถานะรายงานจะอ้างอิงปีที่กำหนดไว้นี้'],
    ['report', 'การสร้างรายงานใหม่', 'รายงานใหม่จะได้รหัสของปีที่เลือก เช่น R' . $yearBe . '-001'],
    ['filter', 'ตัวกรองหน้ารายงานในกลุ่มสาระ', 'หน้ารายการจะเปิดที่ปีนี้ก่อนเสมอ และยังเลือกดูปีอื่นได้'],
];

page_head('ปีการศึกษา', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow"><?= h(role_label($user['role'])) ?> · ตั้งค่าปีการศึกษา</span>
    <h1>ปีการศึกษาที่ใช้งาน</h1>
    <p class="page-sub">ปีที่กำหนดไว้จะใช้กับหน้าหลักของครู การสร้างรายงาน และตัวกรองเริ่มต้นของหน้ารายงานในกลุ่มสาระ</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="dashboard.php"><?= ui_icon('home') ?>กลับหน้าหลัก</a>
  </div>
</div>

<div class="acy-layout">
  <div class="acy-main">
    <section class="acy-hero" aria-label="ปีการศึกษาปัจจุบัน">
      <div class="acy-hero__top">
        <span class="acy-hero__label"><?= ui_icon('calendar') ?>ปีการศึกษาที่ใช้งาน</span>
        <span class="acy-hero__chip"><span class="acy-hero__dot"></span>ใช้งานอยู่</span>
      </div>
      <div class="acy-hero__year"><?= $yearBe ?></div>
      <div class="acy-hero__caption">ปีการศึกษา (พ.ศ.)</div>
      <div class="acy-hero__meta">
        <div>
          <span>กำหนดโดย</span>
          <b><?= $updatedBy !== '' ? h($updatedBy) : 'ค่าเริ่มต้นของระบบ' ?></b>
        </div>
        <div>
          <span>กำหนดเมื่อ</span>
          <b><?= $updatedAt !== '' ? h(date_th($updatedAt)) : '-' ?></b>
        </div>
      </div>
    </section>

    <section class="card acy-form-card">
      <div class="card-head">
        <h2><?= ui_icon('edit') ?>เปลี่ยนปีการศึกษา</h2>
      </div>
      <p class="acy-form-lead">เลือกปีการศึกษาที่ต้องการใช้งาน แล้วกดบันทึก ระบบจะเปลี่ยนปีให้ทันทีทั้งเว็บ</p>

      <form method="post" action="academic_year.php">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="acy-picker">
          <div class="field">
            <label for="year_be">เลือกปีการศึกษาใหม่</label>
            <select id="year_be" name="year_be" required>
              <?php foreach ($choices as $y): ?>
                <option value="<?= (int)$y ?>" <?= (int)$y === $yearBe ? 'selected' : '' ?>>
                  <?= (int)$y ?><?= (int)$y === $yearBe ? ' · ใช้อยู่' : ((int)$y === $yearBe + 1 ? ' · ปีถัดไป' : '') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn acy-save" type="submit"><?= ui_icon('check') ?>บันทึกปีการศึกษา</button>
        </div>
      </form>

      <p class="acy-form-hint">
        <?= ui_icon('archive') ?>
        <span>รายงานของปีเดิมยังอยู่ครบและเปิดดูได้ตามปกติ ส่วนรายงานใหม่จะใช้รหัสของปีที่เลือก</span>
      </p>

      <?php if ($pendingOther > 0): ?>
        <div class="notice notice-warn acy-notice">
          <?= ui_icon('alert') ?>
          <div>
            <b>ยังมีรายงานรออนุมัติ <?= $pendingOther ?> ฉบับในปีการศึกษาอื่น</b>
            รายการเหล่านี้ไม่แสดงในคิวหน้าหลัก แต่ตรวจได้จาก<a href="review_list.php">หน้ารายงานในกลุ่มสาระ</a>
          </div>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <aside class="acy-side">
    <section class="card acy-side-card">
      <div class="card-head">
        <h2><?= ui_icon('shield') ?>ผลของการเปลี่ยนปี</h2>
      </div>
      <ul class="acy-impact">
        <?php foreach ($impacts as [$ico, $title, $desc]): ?>
          <li>
            <span class="acy-impact__ico"><?= ui_icon($ico) ?></span>
            <div>
              <b><?= h($title) ?></b>
              <span><?= h($desc) ?></span>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card acy-side-card">
      <div class="card-head">
        <h2><?= ui_icon('report') ?>ภาพรวมปี <?= $yearBe ?></h2>
        <a class="link-arrow" href="review_list.php?year_be=<?= $yearBe ?>">ดูรายงาน<?= ui_icon('arrow') ?></a>
      </div>
      <div class="acy-mini-grid">
        <div class="acy-mini">
          <b><?= $totalReports ?></b>
          <span>รายงานทั้งหมด</span>
        </div>
        <div class="acy-mini acy-mini--amber">
          <b><?= $pendingReports ?></b>
          <span>รออนุมัติ</span>
        </div>
        <div class="acy-mini acy-mini--green">
          <b><?= $approvedReports ?></b>
          <span>อนุมัติแล้ว</span>
        </div>
      </div>
    </section>
  </aside>
</div>
<?php page_foot(); ?>
