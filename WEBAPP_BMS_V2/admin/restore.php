<?php
/**
 * ADMIN - กู้คืนฐานข้อมูล (2 ขั้นตอน: เลือก/อัปโหลดไฟล์ → ตรวจสอบและพิมพ์ RESTORE เพื่อยืนยัน)
 * ก่อนกู้คืนระบบจะสร้างไฟล์สำรองอัตโนมัติ (before-restore) เสมอ และถ้ากู้คืนล้มเหลวจะพยายามนำกลับคืนให้
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$errors    = [];
$confirm   = (string)($_GET['confirm'] ?? '');
$pending   = '';
$parsed    = null;
$srcLabel  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $step = (string)($_POST['step'] ?? '');

    /* ---------- ขั้นที่ 1 → ตรวจไฟล์และสร้างไฟล์รอการยืนยัน ---------- */
    if ($step === 'prepare') {
        $source     = (string)($_POST['source'] ?? '');
        $pendingPath = null;
        try {
            if ($source === 'existing') {
                $file      = (string)($_POST['file'] ?? '');
                $srcPath   = admin_backup_path($file);
                $srcLabel  = 'ไฟล์สำรอง: ' . $file;
                $rawSql    = (string)file_get_contents($srcPath);
                if ($rawSql === '') {
                    throw new RuntimeException('ไฟล์สำรองว่างเปล่า');
                }
                $pendingName = '.pending-' . bin2hex(random_bytes(8)) . '.sql';
                $pendingPath = admin_backup_dir() . '/' . $pendingName;
                if (@file_put_contents($pendingPath, $rawSql, LOCK_EX) === false) {
                    throw new RuntimeException('เตรียมไฟล์รอการยืนยันไม่สำเร็จ (เขียนโฟลเดอร์สำรองไม่ได้)');
                }
            } elseif ($source === 'upload') {
                $f = $_FILES['backup_file'] ?? null;
                if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    throw new RuntimeException('กรุณาเลือกไฟล์สำรอง (.sql) ที่ต้องการอัปโหลด');
                }
                $errCode = (int)$f['error'];
                if ($errCode !== UPLOAD_ERR_OK) {
                    $uploadMsgs = [
                        UPLOAD_ERR_INI_SIZE  => 'ไฟล์ใหญ่เกินค่าที่เซิร์ฟเวอร์อนุญาต (upload_max_filesize)',
                        UPLOAD_ERR_FORM_SIZE => 'ไฟล์ใหญ่เกินขนาดที่ฟอร์มกำหนด',
                        UPLOAD_ERR_PARTIAL   => 'อัปโหลดไฟล์ไม่ครบถ้วน กรุณาลองใหม่',
                        UPLOAD_ERR_NO_FILE   => 'กรุณาเลือกไฟล์ที่ต้องการอัปโหลด',
                        UPLOAD_ERR_NO_TMP_DIR => 'เซิร์ฟเวอร์ไม่มีโฟลเดอร์ชั่วคราวสำหรับอัปโหลด',
                        UPLOAD_ERR_CANT_WRITE => 'เซิร์ฟเวอร์เขียนไฟล์ชั่วคราวไม่สำเร็จ',
                        UPLOAD_ERR_EXTENSION  => 'ส่วนขยาย PHP หยุดการอัปโหลดไฟล์นี้',
                    ];
                    throw new RuntimeException('อัปโหลดไฟล์ไม่สำเร็จ: ' . ($uploadMsgs[$errCode] ?? ('รหัสข้อผิดพลาด ' . $errCode)));
                }
                $tmp  = (string)$f['tmp_name'];
                $size = (int)$f['size'];
                if (!is_uploaded_file($tmp)) {
                    throw new RuntimeException('ไม่พบไฟล์ที่อัปโหลด ( mungkinหมดเวลาอัปโหลด ) กรุณาลองใหม่');
                }
                if ($size <= 0) {
                    throw new RuntimeException('ไฟล์ที่อัปโหลดว่างเปล่า');
                }
                if ($size > BACKUP_MAX_UPLOAD) {
                    throw new RuntimeException('ไฟล์มีขนาดเกิน ' . admin_format_bytes((int)BACKUP_MAX_UPLOAD) . ' ไม่สามารถกู้คืนผ่านหน้าเว็บได้');
                }
                if ($size > ADMIN_MAX_SCAN_FILE) {
                    throw new RuntimeException('ไฟล์มีขนาดใหญ่เกินกว่าที่ระบบจะประมวลผลได้');
                }
                $orig = basename((string)($f['name'] ?? 'backup.sql'));
                $orig = preg_replace('/[^\w.\- ]/u', '_', $orig) ?: 'backup.sql';
                if (mb_strlen($orig) > 100) {
                    $orig = mb_substr($orig, 0, 100);
                }
                $srcLabel    = 'อัปโหลด: ' . $orig;
                $pendingName = '.pending-' . bin2hex(random_bytes(8)) . '.sql';
                $pendingPath = admin_backup_dir() . '/' . $pendingName;
                if (!@move_uploaded_file($tmp, $pendingPath)) {
                    throw new RuntimeException('เก็บไฟล์ที่อัปโหลดไม่สำเร็จ (เขียนโฟลเดอร์สำรองไม่ได้)');
                }
            } else {
                throw new RuntimeException('กรุณาเลือกแหล่งที่มาของไฟล์สำรอง');
            }

            @chmod($pendingPath, 0600);
            admin_parse_backup($pendingPath); // ตรวจหัวไฟล์/ท้ายไฟล์/คำสั่งที่อนุญาต - throw ถ้าไม่ผ่าน

            $_SESSION['admin_restore_src'][$pendingName] = $srcLabel;
            redirect('restore.php?confirm=' . rawurlencode($pendingName));
        } catch (Throwable $e) {
            if ($pendingPath !== null && is_file($pendingPath)) {
                @unlink($pendingPath);
            }
            $errors[] = $e->getMessage();
        }
    } elseif ($step === 'execute') {
        /* ---------- ขั้นที่ 2 → ยืนยันแล้วกู้คืนจริง ---------- */
        $pending     = (string)($_POST['pending'] ?? '');
        $confirmText = (string)($_POST['confirm_text'] ?? '');
        $confirm     = $pending;
        try {
            $pendingPath = admin_pending_path($pending);
            $parsed      = admin_parse_backup($pendingPath);
            $srcLabel    = (string)($_SESSION['admin_restore_src'][$pending] ?? 'ไฟล์กู้คืน');

            if (trim($confirmText) !== 'RESTORE') {
                throw new RuntimeException('กรุณาพิมพ์ RESTORE (ตัวพิมพ์ใหญ่) ให้ตรงทุกตัวอักษรเพื่อยืนยันการกู้คืน');
            }

            @set_time_limit(300);

            // 1) สำรองข้อมูลปัจจุบันอัตโนมัติ - ถ้าไม่สำเร็จให้ยกเลิกทันที
            try {
                $auto = admin_create_backup('before-restore');
            } catch (Throwable $e) {
                throw new RuntimeException('ไม่สามารถสำรองข้อมูลอัตโนมัติก่อนกู้คืนได้ - ยกเลิกการกู้คืนเพื่อความปลอดภัย (' . $e->getMessage() . ')');
            }

            // 2) กู้คืน
            try {
                admin_restore_parsed($parsed);
            } catch (Throwable $e) {
                // ล้มเหลวกลางทาง → พยายามนำไฟล์สำรองอัตโนมัติกลับคืน
                $rollbackOk  = false;
                $rollbackMsg = '';
                try {
                    $autoParsed = admin_parse_backup($auto['path']);
                    admin_restore_parsed($autoParsed);
                    $rollbackOk = true;
                } catch (Throwable $e2) {
                    $rollbackMsg = $e2->getMessage();
                }
                throw new RuntimeException(
                    'กู้คืนไม่สำเร็จ: ' . $e->getMessage()
                    . ($rollbackOk
                        ? ' - ระบบนำเข้าข้อมูลจากไฟล์สำรองอัตโนมัติก่อนกู้คืน (' . $auto['name'] . ') กลับคืนแล้ว ข้อมูลก่อนกู้คืนไม่สูญหาย'
                        : ' - นำเข้าข้อมูลสำรองอัตโนมัติกลับคืนไม่สำเร็จ (' . $rollbackMsg . ') กรุณากู้คืนจากไฟล์ ' . $auto['name'] . ' ในหน้า “สำรองข้อมูล” ทันที')
                );
            }

            // 3) สำเร็จ - บันทึกประวัติ + ลบไฟล์รอการยืนยัน
            try {
                admin_audit('RESTORE', null, $srcLabel, null, [
                    'source'            => $srcLabel,
                    'auto_backup'       => $auto['name'],
                    'tables'            => $parsed['meta']['tables'] ?? null,
                    'views'             => $parsed['meta']['views'] ?? null,
                    'triggers'          => $parsed['meta']['triggers'] ?? null,
                    'rows'              => $parsed['meta']['rows'] ?? null,
                    'backup_created_at' => $parsed['meta']['created_at'] ?? null,
                ]);
            } catch (Throwable $e) {
                flash('กู้คืนฐานข้อมูลสำเร็จ แต่บันทึกประวัติการใช้งานไม่สำเร็จ: ' . $e->getMessage(), 'err');
            }
            @unlink($pendingPath);
            unset($_SESSION['admin_restore_src'][$pending]);
            flash('กู้คืนฐานข้อมูลสำเร็จ (' . $srcLabel . ') - ระบบสำรองข้อมูลก่อนกู้คืนไว้อัตโนมัติที่ ' . $auto['name']);
            redirect('index.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

/* ---------- เลือกโหมดที่จะแสดง ---------- */
$mode = 'step1';
if ($confirm !== '') {
    if ($parsed === null) {
        try {
            $pendingPath = admin_pending_path($confirm);
            $parsed      = admin_parse_backup($pendingPath);
            $pending     = $confirm;
            $srcLabel    = (string)($_SESSION['admin_restore_src'][$confirm] ?? 'ไฟล์กู้คืน');
        } catch (Throwable $e) {
            flash('ไฟล์ที่รอการยืนยันไม่พร้อมใช้งาน: ' . $e->getMessage(), 'err');
            redirect('restore.php');
        }
    }
    $mode = 'confirm';
}

$backups    = admin_backup_list();
$preFile    = (string)($_GET['file'] ?? '');
$hasPre     = false;
foreach ($backups as $b) {
    if ($b['name'] === $preFile) {
        $hasPre = true;
        break;
    }
}

page_head($mode === 'confirm' ? 'ยืนยันการกู้คืนข้อมูล' : 'กู้คืนข้อมูล', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>
    <h1><?= $mode === 'confirm' ? 'ยืนยันการกู้คืนข้อมูล' : 'กู้คืนข้อมูล' ?></h1>
    <p class="page-sub">นำเข้าข้อมูลจากไฟล์สำรอง .sql ของระบบ เพื่อเขียนทับฐานข้อมูลปัจจุบันทั้งชุด</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="backup.php"><?= ui_icon('download') ?>ไปหน้าสำรองข้อมูล</a>
    <a class="btn btn-line" href="index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
  </div>
</div>

<div class="admin-steps" aria-label="ขั้นตอนการกู้คืน">
  <span class="admin-step<?= $mode === 'step1' ? ' is-active' : ' is-done' ?>"><b>1</b> เลือกไฟล์สำรอง</span>
  <span class="admin-step<?= $mode === 'confirm' ? ' is-active' : '' ?>"><b>2</b> ตรวจสอบและยืนยัน</span>
  <span class="admin-step"><b>3</b> กู้คืนและตรวจสอบผล</span>
</div>

<?= admin_errors_html($errors) ?>

<?php if ($mode === 'step1'): ?>

  <?= admin_notice('warn', 'alert', '<b>อ่านก่อนกู้คืน:</b> การกู้คืนจะ<b>ลบตารางและ VIEW ปัจจุบันทั้งหมด</b> (ยกเว้น <code class="mono">admin_audit_log</code>) แล้วนำเข้าข้อมูลจากไฟล์สำรองแทนทั้งหมด - ข้อมูลที่เพิ่ม/แก้ไขหลังไฟล์สำรองจะหายไป ระบบจะสำรองข้อมูลปัจจุบันไว้ก่อนทุกครั้งโดยอัตโนมัติ และต้องพิมพ์ <b>RESTORE</b> เพื่อยืนยันในขั้นตอนถัดไป') ?>

  <div class="grid2">
    <div class="card" style="margin-bottom:0">
      <div class="card-head">
        <div>
          <h2><?= ui_icon('archive') ?>เลือกจากไฟล์สำรองในระบบ <span class="count-pill"><?= count($backups) ?></span></h2>
          <p class="muted" style="margin:.25rem 0 0;font-size:.84rem">ไฟล์ที่สร้างจากหน้าสำรองข้อมูล (เก็บนอก webroot)</p>
        </div>
      </div>
      <?php if (!$backups): ?>
        <div class="empty-state compact">
          <span class="empty-icon"><?= ui_icon('archive') ?></span>
          <b>ยังไม่มีไฟล์สำรองในระบบ</b>
          <p>สร้างไฟล์สำรองได้ที่หน้า “สำรองข้อมูล” หรืออัปโหลดไฟล์ .sql ทางด้านขวา</p>
        </div>
      <?php else: ?>
        <form method="post" action="restore.php">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="step" value="prepare">
          <input type="hidden" name="source" value="existing">
          <div class="admin-pick-list">
            <?php foreach ($backups as $i => $b):
                $checked = $hasPre ? ($b['name'] === $preFile) : ($i === 0);
            ?>
              <label class="admin-pick">
                <input type="radio" name="file" value="<?= h($b['name']) ?>" required <?= $checked ? 'checked' : '' ?>>
                <span class="admin-pick-body">
                  <b class="mono" style="font-size:.8rem;word-break:break-all"><?= h($b['name']) ?></b>
                  <span class="admin-pick-meta">
                    <?php if ($b['kind'] === 'auto'): ?>
                      <span class="tag tag-amber">สำรองอัตโนมัติก่อนกู้คืน</span>
                    <?php else: ?>
                      <span class="tag tag-green">สำรองโดยผู้ดูแล</span>
                    <?php endif; ?>
                    <span class="muted"><?= h(admin_format_ts((int)$b['created'])) ?> น. · <?= h(admin_format_bytes((int)$b['size'])) ?></span>
                  </span>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="admin-form-actions">
            <button class="btn" type="submit"><?= ui_icon('arrow') ?>ตรวจสอบไฟล์และไปยืนยัน</button>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
      <div class="card-head">
        <div>
          <h2><?= ui_icon('upload') ?>อัปโหลดไฟล์สำรองจากเครื่อง</h2>
          <p class="muted" style="margin:.25rem 0 0;font-size:.84rem">รับเฉพาะไฟล์ .sql ที่ระบบนี้สร้าง (มีหัวไฟล์ BENJAMA-BACKUP v2 · ไฟล์ v1 แบบรหัสตัวเลขเดิมใช้ไม่ได้)</p>
        </div>
      </div>
      <form method="post" action="restore.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="step" value="prepare">
        <input type="hidden" name="source" value="upload">
        <div class="field">
          <label class="f" for="backup_file">ไฟล์สำรอง (.sql) <span class="req">*</span></label>
          <input type="file" id="backup_file" name="backup_file" accept=".sql,application/sql,text/plain" required>
          <p class="hint" style="margin-top:.4rem">
            ขนาดไม่เกิน <?= h(admin_format_bytes((int)BACKUP_MAX_UPLOAD)) ?> · ต้องมีเครื่องหมาย <code class="mono">-- BENJAMA-BACKUP v2</code> ต้นไฟล์
            และ <code class="mono">-- END BENJAMA-BACKUP</code> ท้ายไฟล์
          </p>
        </div>
        <div class="admin-form-actions" style="margin-top:.4rem">
          <button class="btn btn-line" type="submit"><?= ui_icon('upload') ?>อัปโหลดและตรวจสอบไฟล์</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card" style="margin-top:1.1rem">
    <div class="card-head">
      <h2><?= ui_icon('shield') ?>สิ่งที่เกิดขึ้นเมื่อกู้คืน</h2>
    </div>
    <ol class="admin-steps-list">
      <li>ระบบตรวจไฟล์ซ้ำอีกครั้ง: ต้องเป็นไฟล์ของระบบนี้ หัว/ท้ายไฟล์ครบ และทุกคำสั่ง SQL อยู่ในรายการที่อนุญาต (SET / DROP TABLE / CREATE TABLE / INSERT / DROP VIEW / CREATE VIEW / CREATE TRIGGER) โดยไม่แตะ <code class="mono">admin_audit_log</code></li>
      <li><b>สำรองข้อมูลปัจจุบันอัตโนมัติ</b>เป็นไฟล์ <code class="mono">benjama-before-restore-…sql</code> - ถ้าสำรองไม่สำเร็จจะยกเลิกการกู้คืนทันที</li>
      <li>ลบ VIEW และตารางข้อมูลเดิมทั้งหมด (ยกเว้น <code class="mono">admin_audit_log</code>) แล้วสร้างและนำเข้าข้อมูลจากไฟล์สำรอง</li>
      <li>ตรวจสอบจำนวนตาราง / VIEW / TRIGGER ให้ตรงกับข้อมูลในไฟล์อีกครั้ง - หากล้มเหลวกลางทาง ระบบจะนำเข้าข้อมูลจากไฟล์สำรองอัตโนมัติกลับคืนให้</li>
      <li>บันทึกการกู้คืนลง <code class="mono">admin_audit_log</code> (ประวัติเดิมทั้งหมดยังอยู่)</li>
    </ol>
    <p class="hint" style="margin-bottom:0">
      <?= ui_icon('lock') ?> ไฟล์ที่รอการยืนยันจะถูกเก็บในโฟลเดอร์สำรองชั่วคราวและลบทิ้งเมื่อกู้คืนสำเร็จ หรือไม่มีการใช้งานเกิน 1 ชั่วโมง
    </p>
  </div>

<?php else: /* ---------- โหมดยืนยัน ---------- */ ?>
  <?php $m = $parsed['meta']; ?>

  <?= admin_notice('danger', 'alert', '<b>คำเตือน:</b> การกู้คืนจะเขียนทับฐานข้อมูลปัจจุบันทั้งชุด - ข้อมูลทั้งหมดจะถูกแทนที่ด้วยข้อมูลจากไฟล์ด้านล่าง (ยกเว้นประวัติ <code class="mono">admin_audit_log</code>) และไม่สามารถย้อนกลับได้เองหลังจากเสร็จสิ้น (ระบบจะเก็บไฟล์สำรองอัตโนมัติก่อนกู้คืนไว้ให้)') ?>

  <div class="card">
    <div class="card-head">
      <h2><?= ui_icon('archive') ?>สรุปไฟล์ที่จะนำไปกู้คืน</h2>
      <span class="tag tag-amber">รอการยืนยัน</span>
    </div>
    <dl class="admin-ro-list">
      <div class="admin-ro-item">
        <dt>แหล่งที่มา</dt>
        <dd><?= h($srcLabel !== '' ? $srcLabel : 'ไฟล์รอการยืนยัน') ?></dd>
      </div>
      <div class="admin-ro-item">
        <dt>ไฟล์ที่สร้างจากข้อมูลเมื่อ</dt>
        <dd><?= h((string)($m['created_at'] ?? '-')) ?> <span class="muted">(เวลาไทย)</span></dd>
      </div>
      <div class="admin-ro-item">
        <dt>ตารางข้อมูล</dt>
        <dd><b><?= (int)($m['tables'] ?? 0) ?></b> ตาราง</dd>
      </div>
      <div class="admin-ro-item">
        <dt>มุมมอง VIEW</dt>
        <dd><b><?= (int)($m['views'] ?? 0) ?></b> VIEW</dd>
      </div>
      <div class="admin-ro-item">
        <dt>TRIGGER</dt>
        <dd><b><?= (int)($m['triggers'] ?? 0) ?></b> รายการ</dd>
      </div>
      <div class="admin-ro-item">
        <dt>แถวข้อมูลในไฟล์</dt>
        <dd><b><?= number_format((int)($m['rows'] ?? 0)) ?></b> แถว</dd>
      </div>
      <div class="admin-ro-item">
        <dt>คำสั่ง INSERT</dt>
        <dd><b><?= number_format((int)$parsed['insert_statements']) ?></b> คำสั่ง</dd>
      </div>
    </dl>
    <div style="margin-top:1rem">
      <span class="stat-label" style="margin-bottom:.35rem">ตารางที่จะถูกสร้างใหม่ (<?= count($parsed['tables']) ?>)</span>
      <div class="admin-chips">
        <?php foreach ($parsed['tables'] as $tn): ?>
          <span class="tag tag-neutral mono"><?= h($tn) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($parsed['views'] || $parsed['triggers']): ?>
      <div style="margin-top:.85rem">
        <span class="stat-label" style="margin-bottom:.35rem">VIEW / TRIGGER ที่จะถูกสร้างใหม่</span>
        <div class="admin-chips">
          <?php foreach ($parsed['views'] as $vn): ?>
            <span class="tag tag-neutral mono">VIEW · <?= h($vn) ?></span>
          <?php endforeach; ?>
          <?php foreach ($parsed['triggers'] as $gn): ?>
            <span class="tag tag-neutral mono">TRIGGER · <?= h($gn) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="card admin-danger-zone">
    <div class="card-head">
      <h2><?= ui_icon('shield') ?>ยืนยันการกู้คืน</h2>
      <span class="muted" style="font-size:.82rem">ขั้นตอนที่ 2 จาก 3</span>
    </div>
    <p style="margin-top:0;font-size:.9rem">
      พิมพ์คำว่า <b class="mono">RESTORE</b> (ตัวพิมพ์ใหญ่ทั้งหมด) ในช่องด้านล่าง แล้วกดปุ่มยืนยัน
      - ระบบจะสำรองข้อมูลปัจจุบันอัตโนมัติก่อน แล้วจึงเริ่มกู้คืน
    </p>
    <form method="post" action="restore.php" class="admin-confirm-form" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="step" value="execute">
      <input type="hidden" name="pending" value="<?= h($pending) ?>">
      <div class="field" style="max-width:340px">
        <label class="f" for="confirm_text">พิมพ์ RESTORE เพื่อยืนยัน <span class="req">*</span></label>
        <input type="text" id="confirm_text" name="confirm_text" value="" required
               pattern="RESTORE" placeholder="RESTORE" autocomplete="off" autocapitalize="characters"
               spellcheck="false" class="mono admin-confirm-word">
      </div>
      <div class="admin-form-actions" style="justify-content:flex-start">
        <button class="btn btn-red" type="submit"><?= ui_icon('upload') ?>ยืนยันกู้คืนฐานข้อมูล</button>
        <a class="btn btn-line" href="restore.php">ยกเลิกและกลับไปเลือกไฟล์ใหม่</a>
      </div>
    </form>
  </div>

<?php endif; ?>
<?php page_foot(); ?>
