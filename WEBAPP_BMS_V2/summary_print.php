<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!can_view_summary($user)) {
    error_page(
        403,
        'หน้านี้สำหรับผู้ดูแลระบบ เจ้าหน้าที่งานหลักสูตร และผู้บริหาร',
        'บัญชีของคุณไม่มีสิทธิ์เข้าถึงรายงานสรุป',
        $user
    );
}

$years = year_options();
$yearBe = (int)($_GET['year_be'] ?? 0);
if (!in_array($yearBe, $years, true)) {
    $yearBe = active_year();
}

page_head('พิมพ์รายงานสรุป', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">พิมพ์รายงานสรุป · ปีการศึกษา <?= h((string)$yearBe) ?></span>
    <h1>พิมพ์รายงานสรุป</h1>
    <p class="page-sub">หน้านี้เปิดในแท็บใหม่สำหรับพิมพ์รายงานสรุปเป็น PDF</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="summary.php?year_be=<?= (int)$yearBe ?>">
      <?= ui_icon('arrow') ?>กลับหน้ารายงานสรุป
    </a>
  </div>
</div>

<div class="card">
  <div class="empty-state">
    <span class="empty-icon"><?= ui_icon('report') ?></span>
    <b>รอฟอร์มก่อน</b>
    <p>ยังไม่สามารถพิมพ์ PDF ได้จนกว่าจะได้รับฟอร์มรายงานสรุปทางการ</p>
  </div>
</div>
<?php page_foot(); ?>
