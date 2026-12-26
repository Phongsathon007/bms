<?php
/**
 * ADMIN - ภาพรวมฐานข้อมูล
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$stats  = admin_schema_stats();
$groups = admin_groups();

$groupStats = [];
foreach (admin_schema_list() as $t) {
    $name = (string)$t['TABLE_NAME'];
    $meta = admin_table_meta($name);
    if (!$meta) {
        continue;
    }
    $g = $meta['group'];
    if (!isset($groupStats[$g])) {
        $groupStats[$g] = ['items' => 0, 'tables' => 0, 'views' => 0, 'rows' => 0];
    }
    $groupStats[$g]['items']++;
    if ($meta['is_view']) {
        $groupStats[$g]['views']++;
    } else {
        $groupStats[$g]['tables']++;
        $groupStats[$g]['rows'] += admin_table_count($name);
    }
}

$backups      = admin_backup_list();
$latest       = $backups[0] ?? null;
$backupDir    = BACKUP_DIR;
$backupReady  = true;
try {
    admin_backup_dir();
} catch (Throwable $e) {
    $backupReady = false;
}
$auditCount = admin_table_count(ADMIN_AUDIT_TABLE);

page_head('ภาพรวมฐานข้อมูล', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>
    <h1>ภาพรวมฐานข้อมูล</h1>
    <p class="page-sub">จัดการข้อมูลทุกตารางผ่านเว็บ สำรองและกู้คืนฐานข้อมูล และตรวจสอบประวัติการใช้งาน</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="tables.php"><?= ui_icon('list') ?>ตารางทั้งหมด</a>
    <a class="btn" href="backup.php"><?= ui_icon('download') ?>สำรองข้อมูล</a>
  </div>
</div>

<?php if (!$backupReady): ?>
  <?= admin_notice('danger', 'alert', '<b>ยังสำรองข้อมูลไม่ได้:</b> โฟลเดอร์เก็บไฟล์สำรองเขียนไม่ได้ - ตรวจสิทธิ์เขียนของโฟลเดอร์ <code class="mono">' . h($backupDir) . '</code> หรือตั้งค่า <code class="mono">BACKUP_DIR</code> ใน <code class="mono">inc/config.php</code>') ?>
<?php endif; ?>

<div class="stat-grid">
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('db') ?></span>
    <div class="stat-body">
      <span class="stat-label">ตารางข้อมูล</span>
      <strong class="stat-value"><?= number_format($stats['tables']) ?></strong>
      <span class="stat-foot">ตารางธุรกิจ (ไม่รวม admin_audit_log และ id_sequence)</span>
    </div>
  </div>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('eye') ?></span>
    <div class="stat-body">
      <span class="stat-label">มุมมองสรุป (VIEW)</span>
      <strong class="stat-value"><?= number_format($stats['views']) ?></strong>
      <span class="stat-foot">อ่านได้อย่างเดียว</span>
    </div>
  </div>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('shield') ?></span>
    <div class="stat-body">
      <span class="stat-label">TRIGGER</span>
      <strong class="stat-value"><?= number_format($stats['triggers']) ?></strong>
      <span class="stat-foot">กฎป้องกันการแก้/ลบประวัติการอนุมัติ</span>
    </div>
  </div>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('list') ?></span>
    <div class="stat-body">
      <span class="stat-label">ข้อมูลรวม</span>
      <strong class="stat-value"><?= number_format($stats['rows']) ?></strong>
      <span class="stat-foot">แถวทั้งหมด · ขนาด <?= h(admin_format_bytes($stats['bytes'])) ?></span>
    </div>
  </div>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('download') ?></span>
    <div class="stat-body">
      <span class="stat-label">ไฟล์สำรอง</span>
      <strong class="stat-value"><?= number_format(count($backups)) ?> <small class="muted" style="font-size:.7rem;font-weight:500">/ <?= (int)BACKUP_KEEP ?></small></strong>
      <span class="stat-foot"><?= $latest ? 'ล่าสุด ' . h(admin_format_ts((int)$latest['created'])) : 'ยังไม่มีไฟล์สำรอง' ?></span>
    </div>
  </div>
  <div class="stat">
    <span class="stat-icon"><?= ui_icon('history') ?></span>
    <div class="stat-body">
      <span class="stat-label">ประวัติการใช้งาน</span>
      <strong class="stat-value"><?= number_format($auditCount) ?></strong>
      <span class="stat-foot">รายการใน admin_audit_log</span>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2><?= ui_icon('db') ?>กลุ่มตารางข้อมูล</h2>
    <a class="link-arrow" href="tables.php">เปิดรายการตารางทั้งหมด <?= ui_icon('arrow') ?></a>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr><th>กลุ่ม</th><th>คำอธิบาย</th><th class="num">ตาราง / VIEW</th><th class="num">แถวข้อมูล</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($groups as $g => $gdef):
          if (empty($groupStats[$g])) {
              continue;
          }
          $gs = $groupStats[$g];
      ?>
        <tr>
          <td><b><?= h($gdef['label']) ?></b></td>
          <td class="muted"><?= h($gdef['hint']) ?></td>
          <td class="num"><?= (int)$gs['tables'] ?> ตาราง<?= $gs['views'] ? ' · ' . (int)$gs['views'] . ' VIEW' : '' ?></td>
          <td class="num"><?= $gs['tables'] ? number_format($gs['rows']) : '<span class="muted">-</span>' ?></td>
          <td><a class="btn btn-sm btn-line" href="tables.php#g-<?= h($g) ?>">ดูตาราง</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid2">
  <div class="card" style="margin-bottom:0">
    <div class="card-head">
      <h2><?= ui_icon('download') ?>การสำรองข้อมูล</h2>
      <a class="link-arrow" href="backup.php">ไปหน้าสำรองข้อมูล <?= ui_icon('arrow') ?></a>
    </div>
    <?php if ($latest): ?>
      <p style="margin:.1rem 0 .5rem"><b>ไฟล์ล่าสุด:</b> <span class="mono"><?= h($latest['name']) ?></span></p>
      <p class="muted" style="margin:0 0 .5rem;font-size:.86rem">
        สร้างเมื่อ <?= h(admin_format_ts((int)$latest['created'])) ?> น. · ขนาด <?= h(admin_format_bytes((int)$latest['size'])) ?>
        · <?= $latest['kind'] === 'auto' ? 'สำรองอัตโนมัติก่อนกู้คืน' : 'สำรองโดยผู้ดูแลระบบ' ?>
      </p>
    <?php else: ?>
      <p class="muted" style="margin:.1rem 0 .5rem">ยังไม่มีไฟล์สำรอง - แนะนำให้สำรองข้อมูลก่อนแก้ไขหรือลบข้อมูลสำคัญ</p>
    <?php endif; ?>
    <p class="hint" style="margin-bottom:0">
      ไฟล์สำรองเก็บนอกโฟลเดอร์เว็บ ระบบเก็บย้อนหลังไม่เกิน <?= (int)BACKUP_KEEP ?> ไฟล์ล่าสุด
      · ดาวน์โหลดได้เฉพาะผู้ดูแลระบบผ่านหน้าสำรองข้อมูล
    </p>
  </div>

  <div class="card" style="margin-bottom:0">
    <div class="card-head">
      <h2><?= ui_icon('shield') ?>ขอบเขตการแก้ไขผ่านเว็บ</h2>
      <a class="link-arrow" href="audit.php">ประวัติการใช้งาน <?= ui_icon('arrow') ?></a>
    </div>
    <ul class="admin-rules">
      <li><b>เพิ่ม / แก้ไข / ลบได้:</b> ตารางข้อมูลธุรกิจทุกตาราง (มีคีย์หลัก) รวมถึงตารางธุรกรรมของรายงาน โดยมีการบันทึกประวัติทุกครั้ง</li>
      <li><b>อ่านได้อย่างเดียว:</b> <code class="mono">admin_audit_log</code> และ <code class="mono">id_sequence</code> (ตารางภายในของเว็บแอดมิน)</li>
      <li><b>ไม่แสดงรหัสผ่าน:</b> <code class="mono">TBUsers.password</code> ถูกปกปิดเสมอ - ตั้งรหัสใหม่ได้ผ่านช่อง “รหัสผ่านใหม่” เท่านั้น</li>
      <li><b>ไม่แก้โครงสร้างตาราง:</b> ระบบไม่มี SQL console และไม่รองรับ ALTER/DROP ตารางจากหน้าเว็บ</li>
    </ul>
  </div>
</div>
<?php page_foot(); ?>
