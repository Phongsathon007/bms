<?php
require_once __DIR__ . '/inc/layout.php';

$user    = require_login();
$isAdmin = (($user['role'] ?? '') === 'ADMIN');
$canSetYear = can_set_year($user);

// หน้าหลักไม่มีฟอร์มสำหรับบทบาทอื่น - กัน POST ที่ไม่ใช่ ADMIN
if (!$isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    error_page(403, 'ไม่อนุญาตให้ทำรายการนี้', 'หน้าหลักไม่มีรายการที่บัญชีของคุณส่งได้', $user);
}

$yearBe = (int)(current_year()['year_be'] ?? DEFAULT_YEAR_BE);
$myId   = trim((string)($user['teacher_id'] ?? ''));

// รายงานของฉันทุกปี
$mine = $myId ? all(
    'SELECT r.*
       FROM TBReport r
      WHERE r.teacher_id = ?
      ORDER BY r.academic_year DESC',
    [$myId]
) : [];

$current = null;
foreach ($mine as $m) {
    if ((int)$m['academic_year'] === $yearBe) {
        $current = $m;
    }
}

// คิวรออนุมัติ (สำหรับประธานกลุ่มสาระ / เจ้าหน้าที่หลักสูตร / ผู้บริหาร / ผู้ดูแล)
$queue = [];
if (is_manager($user)) {
    $where = "r.status = 'PENDING'";
    $params = [];
    if ($user['role'] === 'DEPT_HEAD' && !empty($user['dept_id'])) {
        $where .= ' AND t.dept_id = ?';
        $params[] = $user['dept_id'];
    }
    $where .= ' AND r.academic_year = ?';
    $params[] = $yearBe;
    $queue = all(
        "SELECT r.report_id, r.status, r.submitted_at, r.academic_year,
                t.teacher_id, t.prefix, t.teacher_name, d.dept_name
           FROM TBReport r
           JOIN TBTeacher t    ON t.teacher_id = r.teacher_id
           JOIN TBDepartment d ON d.dept_id = t.dept_id
          WHERE $where
          ORDER BY r.submitted_at",
        $params
    );
}

$displayName = trim(teacher_name($user));
if ($displayName === '') {
    $displayName = (string)($user['username'] ?? '');
}
$greeting = $isAdmin ? 'สวัสดี, ' . $displayName : ($displayName !== '' ? 'สวัสดี คุณ' . teacher_name_plain($user) : 'สวัสดี');
$yearLabel = $yearBe;
$editableCurrent = $current && in_array($current['status'], ['DRAFT', 'REVISION'], true);

page_head('หน้าหลัก', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow"><?= $isAdmin
        ? 'สำหรับผู้ดูแลระบบ · ADMIN · ปีการศึกษา ' . $yearLabel
        : 'ภาพรวมรายงาน · ปีการศึกษา ' . $yearLabel ?></span>
    <h1><?= h($greeting) ?></h1>
    <p class="page-sub"><?= $isAdmin
        ? 'จัดการข้อมูลครู ผู้ใช้งาน รายงาน และสำรองข้อมูลได้จากเมนูผู้ดูแลระบบ'
        : 'ติดตามสถานะรายงานการใช้หลักสูตรและรายการที่ต้องดำเนินการของคุณ' ?></p>
  </div>
  <?php if ($isAdmin): ?>
  <div class="page-actions">
    <a class="btn btn-line" href="admin/index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
    <a class="btn" href="admin/backup.php"><?= ui_icon('download') ?>สำรองข้อมูล</a>
  </div>
  <?php elseif ($myId): ?>
  <div class="page-actions">
    <?php if ($current): ?>
      <?php if ($editableCurrent): ?>
        <a class="btn" href="report.php?id=<?= h(rawurlencode((string)$current['report_id'])) ?>"><?= ui_icon('edit') ?>เขียนรายงานต่อ</a>
      <?php else: ?>
        <a class="btn" href="report.php?id=<?= h(rawurlencode((string)$current['report_id'])) ?>&amp;tab=1"><?= ui_icon('eye') ?>ดูรายงาน</a>
      <?php endif; ?>
      <a class="btn btn-line" href="print.php?id=<?= h(rawurlencode((string)$current['report_id'])) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์ / PDF</a>
    <?php else: ?>
      <form method="post" action="create_report.php">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="year_be" value="<?= $yearLabel ?>">
        <button class="btn" type="submit"><?= ui_icon('plus') ?>สร้างรายงานปี <?= $yearLabel ?></button>
      </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($isAdmin): ?>

<div class="card">
  <div class="card-head">
    <h2>เมนูผู้ดูแลระบบ</h2>
  </div>
  <p class="muted" style="margin:0 0 1rem">จัดการข้อมูลในฐานข้อมูล สำรองและกู้คืนข้อมูลได้จากหน้าด้านล่าง</p>
  <div class="row-actions">
    <a class="btn btn-line" href="admin/index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
    <a class="btn btn-line" href="admin/tables.php"><?= ui_icon('list') ?>ตารางทั้งหมด</a>
    <a class="btn btn-line" href="admin/backup.php"><?= ui_icon('download') ?>สำรองข้อมูล</a>
    <a class="btn btn-line" href="admin/restore.php"><?= ui_icon('upload') ?>กู้คืนข้อมูล</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2><?= ui_icon('calendar') ?>ปีการศึกษาที่ใช้งาน</h2>
    <a class="btn btn-line btn-sm" href="academic_year.php"><?= ui_icon('edit') ?>กำหนดปีการศึกษา</a>
  </div>
  <p class="muted" style="margin:0">
    ปีการศึกษาปัจจุบันของระบบคือ <b style="color:var(--ink)"><?= $yearLabel ?></b>
    ครูจะสร้างรายงานและเห็นคิวรออนุมัติของปีนี้
  </p>
</div>

<?php else: ?>

<div class="stat-grid">
  <?php if ($canSetYear): ?>
  <a class="stat stat-link" href="academic_year.php">
    <span class="stat-icon"><?= ui_icon('calendar') ?></span>
    <div class="stat-body">
      <span class="stat-label">ปีการศึกษา</span>
      <strong class="stat-value"><?= $yearLabel ?></strong>
      <span class="stat-foot">คลิกเพื่อกำหนดปี</span>
    </div>
    <?= ui_icon('arrow', 'ico stat-arrow') ?>
  </a>
  <?php else: ?>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('calendar') ?></span>
    <div class="stat-body">
      <span class="stat-label">ปีการศึกษา</span>
      <strong class="stat-value"><?= $yearLabel ?></strong>
      <span class="stat-foot">ปีการศึกษาปัจจุบันของระบบ</span>
    </div>
  </div>
  <?php endif; ?>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('report') ?></span>
    <div class="stat-body">
      <span class="stat-label">สถานะรายงานของฉัน</span>
      <div class="stat-value">
        <?= $current ? badge($current['status']) : '<span class="muted">ยังไม่มีรายงาน</span>' ?>
      </div>
      <span class="stat-foot">
        <?= $current
            ? ($current['submitted_at'] ? 'ส่งรายงานเมื่อ ' . h(date_th($current['submitted_at'])) : 'ยังไม่ได้ส่งรายงาน')
            : 'สร้างรายงานเพื่อเริ่มต้น' ?>
      </span>
    </div>
  </div>
  <?php if (is_manager($user)): ?>
  <a class="stat stat-link" href="review_list.php">
    <span class="stat-icon"><?= ui_icon('clock') ?></span>
    <div class="stat-body">
      <span class="stat-label">รออนุมัติ</span>
      <strong class="stat-value"><?= count($queue) ?></strong>
      <span class="stat-foot"><?= count($queue) ? 'รายการที่ต้องตรวจสอบ' : 'ไม่มีรายการค้าง' ?></span>
    </div>
    <?= ui_icon('arrow', 'ico stat-arrow') ?>
  </a>
  <?php endif; ?>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('archive') ?></span>
    <div class="stat-body">
      <span class="stat-label">รายงานย้อนหลัง</span>
      <strong class="stat-value"><?= count($mine) ?></strong>
      <span class="stat-foot">ฉบับในระบบ</span>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>รายงานของฉัน</h2>
    <?= $current ? badge($current['status']) : '' ?>
  </div>
  <?php if ($current): ?>
    <div class="report-meta">
      <div class="meta-item">
        <span class="meta-label">ปีการศึกษา</span>
        <b><?= (int)$current['academic_year'] ?></b>
      </div>
      <div class="meta-item">
        <span class="meta-label">ส่งรายงานเมื่อ</span>
        <b><?= $current['submitted_at'] ? h(date_th($current['submitted_at'])) : 'ยังไม่ส่ง' ?></b>
      </div>
      <div class="meta-item">
        <span class="meta-label">อนุมัติเมื่อ</span>
        <b><?= $current['approved_at'] ? h(date_th($current['approved_at'])) : '-' ?></b>
      </div>
    </div>
    <?php if ($current['status'] === 'REVISION' && $current['revision_note']): ?>
      <div class="flash flash-err" style="margin:1rem 0 0">ส่งคืน: <?= h($current['revision_note']) ?></div>
    <?php endif; ?>
  <?php else: ?>
    <div class="empty-state">
      <span class="empty-icon"><?= ui_icon('report') ?></span>
      <b>ยังไม่มีรายงานสำหรับปีนี้</b>
      <p>เริ่มสร้างรายงานเพื่อบันทึกข้อมูลการสอน การนิเทศ และผลการใช้หลักสูตร</p>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php if (is_manager($user)): ?>
<div class="card" id="queue">
  <div class="card-head">
    <h2>รออนุมัติ <span class="count-pill"><?= count($queue) ?></span></h2>
    <a class="link-arrow" href="review_list.php">ดูรายงานทั้งหมด <?= ui_icon('arrow') ?></a>
  </div>
  <?php if (!$queue): ?>
    <div class="empty-state compact">
      <b>ไม่มีรายงานที่รออนุมัติ</b>
      <p>เมื่อครูส่งรายงาน รายการจะปรากฏที่นี่</p>
    </div>
  <?php else: ?>
    <table>
      <thead><tr><th>ครู</th><th>กลุ่มสาระ</th><th>ส่งเมื่อ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($queue as $row): ?>
      <tr>
        <td><?= h(teacher_name($row)) ?></td>
        <td><?= h($row['dept_name']) ?></td>
        <td class="muted"><?= h(date_th($row['submitted_at'])) ?></td>
        <td><div class="row-actions"><a class="btn btn-sm" href="review.php?id=<?= h(rawurlencode((string)$row['report_id'])) ?>"><?= ui_icon('eye') ?>ตรวจ</a></div></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$isAdmin): ?>
<div class="card">
  <div class="card-head">
    <h2>รายงานย้อนหลัง</h2>
    <span class="muted"><?= count($mine) ?> ฉบับ</span>
  </div>
  <?php if (!$mine): ?>
    <div class="empty-state compact">
      <b>ไม่มีรายงานย้อนหลัง</b>
      <p>รายงานที่สร้างแล้วจะแสดงที่นี่</p>
    </div>
  <?php else: ?>
    <table>
      <thead><tr><th>ปีการศึกษา</th><th>สถานะ</th><th>ส่งเมื่อ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($mine as $m): ?>
      <tr>
        <td><b><?= (int)$m['academic_year'] ?></b></td>
        <td><?= badge($m['status']) ?></td>
        <td class="muted"><?= h(date_th($m['submitted_at'] ?? null)) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-line" href="report.php?id=<?= h(rawurlencode((string)$m['report_id'])) ?>">เปิด</a>
          <a class="btn btn-sm btn-line" href="print.php?id=<?= h(rawurlencode((string)$m['report_id'])) ?>" target="_blank">พิมพ์</a>
        </div></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php page_foot();
