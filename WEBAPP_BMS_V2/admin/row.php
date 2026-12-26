<?php
/**
 * ADMIN - ฟอร์มเพิ่ม / แก้ไขข้อมูลในตาราง (สร้างฟอร์มจากโครงสร้างจริง)
 * - คีย์หลักแก้ไม่ได้ (แสดงอ่านอย่างเดียว)
 * - คอลัมน์ AUTO_INCREMENT / GENERATED / รหัสคีย์หลักที่ระบบสร้าง (เช่น teacher001) / created_at / updated_at แก้ไม่ได้
 * - TBUsers: ตั้งรหัสผ่านผ่าน password_new เท่านั้น (ไม่แสดง/ไม่รับค่าแฮชตรง ๆ)
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$name   = (string)($_GET['table'] ?? '');
$action = (string)($_GET['action'] ?? 'create');
$meta   = $name !== '' ? admin_table_meta($name) : null;

/** หน้าแจ้งข้อผิดพลาดแบบมีหัว/ท้ายเว็บ */
function admin_row_abort(int $code, string $title, string $message, array $user): void
{
    http_response_code($code);
    page_head($title, $user);
    echo '<div class="page-head"><div class="page-head-copy"><span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>'
        . '<h1>' . h($title) . '</h1></div></div>';
    echo admin_notice('warn', 'alert', $message . ' - <a href="tables.php">ไปที่รายการตารางทั้งหมด</a>');
    page_foot();
    exit;
}

if (!$meta) {
    admin_row_abort(404, 'ไม่พบตารางที่ระบุ', 'ชื่อตารางไม่ถูกต้องหรือไม่มีอยู่ในฐานข้อมูล', $user);
}
if (!in_array($action, ['create', 'edit'], true)) {
    admin_row_abort(400, 'คำสั่งไม่ถูกต้อง', 'ไม่รู้จักการกระทำที่ร้องขอ', $user);
}
if (!$meta['writable']) {
    admin_row_abort(403, 'ตารางนี้อ่านได้อย่างเดียว', 'ตาราง <code class="mono">' . h($name) . '</code> ไม่รองรับการเพิ่มหรือแก้ไขข้อมูลผ่านหน้าเว็บ', $user);
}

$pk = null;
$row = null;
if ($action === 'edit') {
    $pk = admin_pk_from($meta, $_GET['pk'] ?? null);
    if ($pk === null) {
        admin_row_abort(400, 'ข้อมูลคีย์หลักไม่ครบ', 'ลิงก์แก้ไขไม่สมบูรณ์ กรุณาเลือกแถวจากหน้าข้อมูลตารางอีกครั้ง', $user);
    }
    $row = admin_find_row($meta, $pk);
    if (!$row) {
        admin_row_abort(404, 'ไม่พบข้อมูลที่ต้องการแก้ไข', 'ข้อมูลแถวนี้ (' . h(admin_pk_key($meta, $pk)) . ') อาจถูกลบไปแล้ว', $user);
    }
}

$query = ['table' => $name, 'action' => $action];
if ($action === 'edit') {
    $query['pk'] = $pk;
}
$formAction = 'row.php?' . http_build_query($query);
$backUrl    = admin_url_table($name);

/* ---------- POST: บันทึก ---------- */
$errors = [];
$formValues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $data = admin_collect_input($meta, $action, $_POST, $errors);

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            if ($action === 'create') {
                [$newPk, $after] = admin_insert_row($meta, $data);
                admin_audit('INSERT', $name, admin_pk_key($meta, $newPk), null, admin_audit_redact($name, $after));
                $pdo->commit();

                $firstVal = $newPk ? (string)reset($newPk) : '';
                flash('เพิ่มข้อมูลใน' . $meta['label'] . ' เรียบร้อย (' . admin_pk_key($meta, $newPk) . ')');
                redirect(admin_url_table($name, $firstVal !== '' ? ['q' => $firstVal] : []));
            } else {
                $before = $row;
                $after  = admin_update_row($meta, $pk, $data);
                admin_audit('UPDATE', $name, admin_pk_key($meta, $pk), admin_audit_redact($name, $before), admin_audit_redact($name, $after));
                $pdo->commit();

                flash('บันทึกการแก้ไข' . $meta['label'] . ' เรียบร้อย (' . admin_pk_key($meta, $pk) . ')');
                redirect($backUrl);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = admin_db_error($e);
        }
    }

    // กรอกฟอร์มใหม่ด้วยค่าที่ผู้ใช้ส่งมา (ไม่เก็บรหัสผ่านที่พิมพ์)
    foreach ($meta['column_order'] as $cn) {
        $col = $meta['columns'][$cn];
        if (!admin_col_is_form($col) || ($action === 'edit' && in_array($cn, $meta['pk'], true))) {
            continue;
        }
        $raw = $_POST[$cn] ?? '';
        $formValues[$cn] = is_scalar($raw) ? (string)$raw : '';
    }
}

/* ---------- เตรียมค่าฟอร์มเริ่มต้น (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach ($meta['column_order'] as $cn) {
        $col = $meta['columns'][$cn];
        if (!admin_col_is_form($col) || ($action === 'edit' && in_array($cn, $meta['pk'], true))) {
            continue;
        }
        $formValues[$cn] = $action === 'edit'
            ? (string)($row[$cn] ?? '')
            : admin_default_prefill($col);
    }
}

// คอลัมน์ที่จะแสดงในฟอร์ม
$formFields = [];
foreach ($meta['column_order'] as $cn) {
    $col = $meta['columns'][$cn];
    if (($action === 'edit' && in_array($cn, $meta['pk'], true)) || !admin_col_is_form($col)) {
        continue;
    }
    $formFields[] = $col;
}

// คอลัมน์อ่านอย่างเดียวที่แสดงตอนแก้ไข (PK + คอลัมน์ระบบ)
$roCols = [];
if ($action === 'edit') {
    foreach ($meta['column_order'] as $cn) {
        $col = $meta['columns'][$cn];
        if (in_array($cn, $meta['pk'], true) || admin_col_is_system($col)) {
            $roCols[] = $col;
        }
    }
}

// คอลัมน์ที่ระบบสร้างอัตโนมัติตอนเพิ่มข้อมูล
$autoCols = [];
if ($action === 'create') {
    foreach ($meta['column_order'] as $cn) {
        $col = $meta['columns'][$cn];
        if ($col['auto'] || $col['generated'] || !empty($col['system_id']) || in_array($cn, ['created_at', 'updated_at'], true)) {
            $tag = $col['auto'] ? ' (AUTO_INCREMENT)'
                : ($col['generated'] ? ' (GENERATED)'
                : (!empty($col['system_id']) ? ' (สร้างรหัสอัตโนมัติ)' : ' (ค่าเริ่มต้นตอนสร้าง)'));
            $autoCols[] = $cn . $tag;
        }
    }
}

$isTransaction = admin_is_transaction_table($name);
$hasPassword   = $name === 'TBUsers';

page_head(($action === 'create' ? 'เพิ่มข้อมูล' : 'แก้ไขข้อมูล') . ' · ' . $meta['label'], $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · <?= h(admin_groups()[$meta['group']]['label'] ?? $meta['group']) ?></span>
    <h1><?= $action === 'create' ? 'เพิ่มข้อมูล' : 'แก้ไขข้อมูล' ?>: <?= h($meta['label']) ?> <span class="mono page-code"><?= h($name) ?></span></h1>
    <div class="page-meta">
      <?= admin_type_tags($meta) ?>
      <?php if ($action === 'edit'): ?>
        <span class="tag tag-neutral"><?= h(admin_pk_key($meta, $pk)) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="<?= h($backUrl) ?>"><?= ui_icon('arrow') ?>กลับหน้าข้อมูลตาราง</a>
  </div>
</div>

<?php if ($isTransaction): ?>
  <?= admin_notice('warn', 'alert', '<b>ตารางข้อมูลธุรกรรมของรายงาน:</b> การ' . ($action === 'create' ? 'เพิ่ม' : 'แก้ไข') . 'ข้อมูลที่นี่มีผลกับรายงานจริงของครู ระบบจะบันทึกข้อมูลก่อน/หลังไว้ในประวัติการใช้งาน - โปรดตรวจสอบความถูกต้องก่อนบันทึก') ?>
<?php endif; ?>

<?php if ($action === 'edit' && !$formFields && !$hasPassword): ?>
  <div class="card">
    <?= admin_notice('info', 'lock', '<b>ตารางนี้ไม่มีคอลัมน์ที่แก้ไขได้:</b> ทุกคอลัมน์เป็นคีย์หลัก (หรือคอลัมน์ที่ระบบสร้างอัตโนมัติ) หากต้องการเปลี่ยนข้อมูล ให้ลบแถวเดิมแล้วเพิ่มแถวใหม่จากหน้าข้อมูลตาราง') ?>
    <a class="btn btn-line" href="<?= h($backUrl) ?>"><?= ui_icon('arrow') ?>กลับหน้าข้อมูลตาราง</a>
  </div>
<?php else: ?>

  <?php if ($action === 'edit'): ?>
  <div class="card">
    <div class="card-head">
      <h2><?= ui_icon('lock') ?>ข้อมูลที่แก้ไขไม่ได้</h2>
      <span class="muted" style="font-size:.82rem">คีย์หลัก · คอลัมน์ที่ระบบสร้างอัตโนมัติ · รหัสผ่าน</span>
    </div>
    <dl class="admin-ro-list">
      <?php foreach ($roCols as $col):
          $cn = $col['name'];
          $val = $row[$cn] ?? null;
          if ($cn === 'password' || $cn === 'password_hash') {
              $shown = '<span class="mono muted" title="ไม่แสดงค่าแฮชรหัสผ่าน">••••••••</span> <span class="muted" style="font-size:.78rem">(ไม่แสดง/ไม่แก้ไขโดยตรง)</span>';
          } elseif ($val === null || $val === '') {
              $shown = '<span class="muted">-</span>';
          } elseif ($col['bool']) {
              $shown = ((string)$val === '1') ? 'ใช่ (1)' : 'ไม่ใช่ (0)';
          } else {
              $fk = $meta['fks_by_col'][$cn] ?? null;
              if ($fk) {
                  $map = admin_fk_map($meta, $cn);
                  $shown = h($map[(string)$val] ?? (string)$val) . ' <span class="muted mono">' . h((string)$val) . '</span>';
              } else {
                  $shown = h((string)$val);
              }
          }
      ?>
        <div class="admin-ro-item">
          <dt><?= h(admin_col_label($cn)) ?> <code class="mono"><?= h($cn) ?></code></dt>
          <dd><?= $shown ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-head">
      <h2><?= ui_icon($action === 'create' ? 'plus' : 'edit') ?><?= $action === 'create' ? 'กรอกข้อมูลที่ต้องการเพิ่ม' : 'แก้ไขข้อมูลที่ต้องการเปลี่ยน' ?></h2>
      <span class="muted" style="font-size:.82rem">ช่องที่มี <span class="req">*</span> จำเป็นต้องกรอก</span>
    </div>

    <?= admin_errors_html($errors) ?>

    <?php if ($action === 'create' && $autoCols): ?>
      <p class="hint" style="margin:0 0 .9rem">
        <?= ui_icon('shield') ?> คอลัมน์ที่ระบบสร้างให้อัตโนมัติ: <span class="mono"><?= h(implode(', ', $autoCols)) ?></span>
      </p>
    <?php endif; ?>

    <form method="post" action="<?= h($formAction) ?>" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <div class="admin-form-grid">
        <?php if ($hasPassword): ?>
          <?= admin_render_password_field($action) ?>
        <?php endif; ?>
        <?php foreach ($formFields as $col):
            $cn   = $col['name'];
            $fkMap = isset($meta['fks_by_col'][$cn]) ? admin_fk_map($meta, $cn) : null;
        ?>
          <?= admin_render_field($meta, $col, $formValues[$cn] ?? null, $action, $fkMap, admin_field_wide($meta, $col)) ?>
        <?php endforeach; ?>
      </div>

      <?php if ($hasPassword && $action === 'edit'): ?>
        <p class="hint" style="margin-top:.9rem">
          <?= ui_icon('lock') ?> รหัสผ่านเดิมถูกเก็บเป็นแฮชและไม่สามารถดูได้ - เว้นช่องรหัสผ่านใหม่ว่างไว้หากไม่ต้องการเปลี่ยน
        </p>
      <?php endif; ?>

      <div class="form-actions">
        <a class="btn btn-line" href="<?= h($backUrl) ?>">ยกเลิก</a>
        <button class="btn" type="submit">
          <?= ui_icon($action === 'create' ? 'plus' : 'check') ?><?= $action === 'create' ? 'เพิ่มข้อมูล' : 'บันทึกการแก้ไข' ?>
        </button>
      </div>
    </form>
  </div>

<?php endif; ?>
<?php page_foot(); ?>
