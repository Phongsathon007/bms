<?php
/**
 * ADMIN - สำรองข้อมูล (สร้างไฟล์ .sql นอก webroot) + รายการไฟล์ + ดาวน์โหลด
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

/* ---------- POST: สร้างไฟล์สำรอง ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create_backup') {
        try {
            $b = admin_create_backup('backup');
            admin_audit('BACKUP', null, $b['name'], null, [
                'file'     => $b['name'],
                'size'     => $b['size'],
                'tables'   => $b['meta']['tables'],
                'views'    => $b['meta']['views'],
                'triggers' => $b['meta']['triggers'],
                'rows'     => $b['meta']['rows'],
            ]);
            flash('สำรองข้อมูลเรียบร้อย: ' . $b['name'] . ' (' . admin_format_bytes($b['size']) . ' · '
                . $b['meta']['tables'] . ' ตาราง · ' . number_format($b['meta']['rows']) . ' แถว)');
        } catch (Throwable $e) {
            flash('สำรองข้อมูลไม่สำเร็จ: ' . $e->getMessage(), 'err');
        }
    }
    redirect('backup.php');
}

$dirError = '';
try {
    $dir = admin_backup_dir();
} catch (Throwable $e) {
    $dir     = BACKUP_DIR;
    $dirError = $e->getMessage();
}
$backups = admin_backup_list();
$ready   = $dirError === '';
$stats   = admin_schema_stats();

page_head('สำรองข้อมูล', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>
    <h1>สำรองข้อมูล</h1>
    <p class="page-sub">สร้างไฟล์สำรองฐานข้อมูลทั้งหมดเป็นไฟล์ .sql เก็บไว้นอกโฟลเดอร์เว็บ เพื่อกู้คืนกรณีข้อมูลผิดพลาด</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
    <a class="btn btn-line" href="restore.php"><?= ui_icon('upload') ?>กู้คืนข้อมูล</a>
  </div>
</div>

<?php if (!$ready): ?>
  <?= admin_notice('danger', 'alert', '<b>ยังสำรองข้อมูลไม่ได้:</b> ' . h($dirError)) ?>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div>
      <h2><?= ui_icon('download') ?>สร้างไฟล์สำรองใหม่</h2>
      <p class="muted" style="margin:.25rem 0 0;font-size:.86rem">
        ไฟล์จะรวมโครงสร้างตาราง ข้อมูลทุกแถว มุมมอง VIEW และ TRIGGER ทั้งหมด
        (<?= (int)$stats['tables'] ?> ตาราง · <?= (int)$stats['views'] ?> VIEW · <?= (int)$stats['triggers'] ?> TRIGGER · <?= number_format($stats['rows']) ?> แถว)
      </p>
    </div>
    <form method="post" style="margin:0">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="create_backup">
      <button class="btn" type="submit" <?= $ready ? '' : 'disabled' ?>><?= ui_icon('download') ?>สร้างไฟล์สำรองตอนนี้</button>
    </form>
  </div>
  <div class="admin-facts">
    <div class="admin-fact">
      <span class="stat-label">โฟลเดอร์เก็บไฟล์ (นอก webroot)</span>
      <code class="mono admin-path"><?= h($dir) ?></code>
    </div>
    <div class="admin-fact">
      <span class="stat-label">ชื่อไฟล์</span>
      <code class="mono admin-path">benjama-backup-YYYYMMDD-HHMMSS-xxxxxxxx.sql</code>
    </div>
    <div class="admin-fact">
      <span class="stat-label">การเก็บย้อนหลัง</span>
      <span>เก็บไฟล์ใหม่สุดไม่เกิน <b><?= (int)BACKUP_KEEP ?> ไฟล์</b> - ไฟล์เก่าจะถูกลบอัตโนมัติ</span>
    </div>
    <div class="admin-fact">
      <span class="stat-label">ไม่รวม</span>
      <span><code class="mono">admin_audit_log</code> - ประวัติการใช้งานจะคงอยู่หลังกู้คืน · <span class="muted">(รวม <code class="mono">id_sequence</code> ตัวนับรหัสไว้ในไฟล์)</span></span>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2><?= ui_icon('archive') ?>ไฟล์สำรองที่มีอยู่ <span class="count-pill"><?= count($backups) ?></span></h2>
    <span class="muted" style="font-size:.82rem">เรียงไฟล์ใหม่สุดก่อน</span>
  </div>

  <?php if (!$backups): ?>
    <div class="empty-state">
      <span class="empty-icon"><?= ui_icon('archive') ?></span>
      <b>ยังไม่มีไฟล์สำรอง</b>
      <p>กดปุ่ม “สร้างไฟล์สำรองตอนนี้” ด้านบน เพื่อบันทึกข้อมูลปัจจุบันทั้งหมด</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>ไฟล์สำรอง</th>
            <th>ชนิด</th>
            <th>สร้างเมื่อ (เวลาไทย)</th>
            <th class="num">ขนาด</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($backups as $b): ?>
          <tr>
            <td><span class="mono" style="font-size:.82rem"><?= h($b['name']) ?></span></td>
            <td>
              <?php if ($b['kind'] === 'auto'): ?>
                <span class="tag tag-amber">สำรองอัตโนมัติก่อนกู้คืน</span>
              <?php else: ?>
                <span class="tag tag-green">สำรองโดยผู้ดูแล</span>
              <?php endif; ?>
            </td>
            <td class="nowrap"><?= h(admin_format_ts((int)$b['created'])) ?> น.</td>
            <td class="num nowrap"><?= h(admin_format_bytes((int)$b['size'])) ?></td>
            <td>
              <div class="row-actions">
                <a class="btn btn-sm btn-line" href="download.php?file=<?= h(urlencode($b['name'])) ?>"><?= ui_icon('download') ?>ดาวน์โหลด</a>
                <a class="btn btn-sm btn-line" href="restore.php?file=<?= h(urlencode($b['name'])) ?>"><?= ui_icon('upload') ?>นำไปกู้คืน</a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <p class="hint" style="margin:1rem 0 0">
    <?= ui_icon('shield') ?> ไฟล์สำรองมีข้อมูลทั้งหมดรวมถึงรหัสผ่านที่แฮชแล้ว - เก็บเป็นความลับ ไม่ควรเปิดเผยหรืออัปโหลดขึ้นเว็บสาธารณะ
    · ดาวน์โหลดได้เฉพาะผู้ที่ล็อกอินเป็น ADMIN เท่านั้น
  </p>
</div>
<?php page_foot(); ?>
