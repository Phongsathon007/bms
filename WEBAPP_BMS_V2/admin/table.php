<?php
/**
 * ADMIN - เรียกดูข้อมูลในตาราง (ค้นหา / เรียงลำดับ / แบ่งหน้า) + ลบแถว
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$name = (string)($_GET['name'] ?? '');
$meta = $name !== '' ? admin_table_meta($name) : null;
if (!$meta) {
    http_response_code(404);
    page_head('ไม่พบตาราง', $user);
    echo '<div class="page-head"><div class="page-head-copy"><span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>'
        . '<h1>ไม่พบตารางที่ระบุ</h1><p class="page-sub">ไม่พบตารางหรือ VIEW นี้ในฐานข้อมูล</p></div></div>';
    echo admin_notice('warn', 'alert', 'ชื่อตารางไม่ถูกต้องหรือไม่มีอยู่ในฐานข้อมูล - <a href="tables.php">กลับไปหน้ารายการตารางทั้งหมด</a>');
    page_foot();
    exit;
}

$selfUrl = admin_url_table($name);

/* ---------- POST: ลบแถว ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $back = [
        'q'    => (string)($_POST['q'] ?? ''),
        'sort' => (string)($_POST['sort'] ?? ''),
        'dir'  => (string)($_POST['dir'] ?? ''),
        'page' => (int)($_POST['page'] ?? 1),
    ];
    $back = array_filter($back, fn($v) => $v !== '' && $v !== 0);
    $backUrl = admin_url_table($name, $back);

    if ($action !== 'delete' || !$meta['writable']) {
        error_page(403, 'ไม่อนุญาตให้แก้ไขข้อมูลในตารางนี้', 'ตารางนี้ไม่รองรับการแก้ไขหรือลบข้อมูลผ่านหน้าเว็บ', $user);
    }
    $pk = admin_pk_from($meta, $_POST['pk'] ?? null);
    if ($pk === null) {
        flash('ข้อมูลคีย์หลักไม่ครบถ้วน - ไม่สามารถลบได้', 'err');
        redirect($backUrl);
    }
    $row = admin_find_row($meta, $pk);
    if (!$row) {
        flash('ไม่พบข้อมูลที่ต้องการลบ (อาจถูกลบไปแล้ว)', 'err');
        redirect($backUrl);
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        admin_delete_row($meta, $pk);
        admin_audit('DELETE', $name, admin_pk_key($meta, $pk), admin_audit_redact($name, $row), null);
        $pdo->commit();

        $msg = 'ลบข้อมูลใน' . $meta['label'] . ' เรียบร้อย (' . admin_pk_key($meta, $pk) . ')';
        $children = admin_cascade_children($name);
        if ($children) {
            $msg .= ' - ข้อมูลลูกในตาราง ' . implode(', ', $children) . ' ถูกลบตาม';
        }
        flash($msg);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('ลบข้อมูลไม่สำเร็จ: ' . admin_db_error($e), 'err');
    }
    redirect($backUrl);
}

/* ---------- GET: เรียกดูข้อมูล ---------- */
$q     = trim((string)($_GET['q'] ?? ''));
$sort  = (string)($_GET['sort'] ?? '');
$dir   = (string)($_GET['dir'] ?? 'asc');
$page  = max(1, (int)($_GET['page'] ?? 1));
$browse = admin_browse($meta, $q, $sort, $dir, $page, 50);

$baseParams = [];
if ($q !== '') {
    $baseParams['q'] = $q;
}
$urlFor = function (array $extra) use ($name, $baseParams): string {
    return admin_url_table($name, $baseParams + $extra);
};
$pageUrl = fn(int $p): string => $urlFor(['sort' => $browse['sort'], 'dir' => $browse['dir'], 'page' => $p]);

// map ป้ายชื่อสำหรับคอลัมน์ FK
$fkMaps = [];
foreach ($meta['fks_by_col'] as $col => $fk) {
    $fkMaps[$col] = admin_fk_map($meta, (string)$col);
}
$cascadeChildren = $meta['writable'] ? admin_cascade_children($name) : [];
$colCount = count($meta['column_order']);

page_head($meta['label'] . ' · ' . $name, $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · <?= h(admin_groups()[$meta['group']]['label'] ?? $meta['group']) ?></span>
    <h1><?= h($meta['label']) ?> <span class="mono page-code"><?= h($name) ?></span></h1>
    <div class="page-meta">
      <?= admin_type_tags($meta) ?>
      <?php if ($meta['pk']): ?>
        <span class="tag tag-neutral">PK: <span class="mono"><?= h(implode(', ', $meta['pk'])) ?></span></span>
      <?php endif; ?>
      <span class="tag tag-neutral"><?= number_format($browse['total']) ?> แถว</span>
      <span class="tag tag-neutral"><?= $colCount ?> คอลัมน์</span>
    </div>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="tables.php#g-<?= h($meta['group']) ?>"><?= ui_icon('arrow') ?>กลับรายการตาราง</a>
    <?php if ($meta['writable']): ?>
      <a class="btn" href="<?= h(admin_url_row($name, 'create')) ?>"><?= ui_icon('plus') ?>เพิ่มข้อมูลใหม่</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($meta['is_view']): ?>
  <?= admin_notice('neutral', 'eye', '<b>VIEW อ่านได้อย่างเดียว:</b> ข้อมูลในมุมมองนี้คำนวณจากตารางจริงโดยอัตโนมัติ ไม่สามารถเพิ่ม แก้ไข หรือลบจากหน้านี้ได้ - หากต้องการแก้ไข ให้ไปที่ตารางต้นทาง') ?>
<?php elseif ($meta['is_internal']): ?>
  <?php if ($name === 'id_sequence'): ?>
    <?= admin_notice('neutral', 'shield', '<b>ตารางภายในของระบบ (อ่านได้อย่างเดียว):</b> <code class="mono">id_sequence</code> เก็บเลขลำดับล่าสุดของแต่ละคำนำหน้าเพื่อสร้างรหัสข้อความ (เช่น <code class="mono">teacher001</code>) โดยไม่ใช้เลขซ้ำแม้ลบแถวล่าสุด - ระบบปรับค่าตารางนี้อัตโนมัติเมื่อเพิ่มข้อมูลและหลังกู้คืน') ?>
  <?php else: ?>
    <?= admin_notice('neutral', 'shield', '<b>ตารางภายในของระบบ (อ่านได้อย่างเดียว):</b> <code class="mono">admin_audit_log</code> ถูกบันทึกโดยระบบอัตโนมัติทุกครั้งที่มีการเพิ่ม/แก้ไข/ลบ/สำรอง/กู้คืนข้อมูล และจะคงอยู่แม้กู้คืนฐานข้อมูล') ?>
  <?php endif; ?>
<?php elseif (!$meta['writable']): ?>
  <?= admin_notice('warn', 'alert', '<b>ตารางนี้ไม่มีคีย์หลัก:</b> ระบบจึงแสดงข้อมูลให้ดูอย่างเดียว ไม่รองรับการเพิ่ม/แก้ไข/ลบผ่านหน้าเว็บ') ?>
<?php elseif (admin_is_transaction_table($name)): ?>
  <?= admin_notice('warn', 'alert', '<b>ตารางข้อมูลธุรกรรมของรายงาน:</b> การเพิ่ม/แก้ไข/ลบข้อมูลในตารางนี้มีผลกับรายงานจริงของครู (รวมถึงยอดสรุปใน VIEW) - ระบบบันทึกข้อมูลก่อน/หลังทุกครั้งไว้ในประวัติการใช้งาน และแนะนำให้สำรองข้อมูลก่อนแก้ไข') ?>
<?php endif; ?>

<div class="card">
  <div class="table-toolbar">
    <form method="get" class="search-form" role="search">
      <input type="hidden" name="name" value="<?= h($name) ?>">
      <?php if ($browse['sort'] !== ''): ?>
        <input type="hidden" name="sort" value="<?= h($browse['sort']) ?>">
        <input type="hidden" name="dir" value="<?= h($browse['dir']) ?>">
      <?php endif; ?>
      <label class="sr-only" for="admin-q">ค้นหาในตาราง <?= h($meta['label']) ?></label>
      <input type="search" id="admin-q" name="q" value="<?= h($q) ?>"
             placeholder="ค้นหาข้อความ หรือรหัสคีย์หลัก (เช่น teacher001)…" autocomplete="off">
      <button class="btn btn-sm" type="submit"><?= ui_icon('search') ?>ค้นหา</button>
      <?php if ($q !== ''): ?>
        <a class="btn btn-sm btn-line" href="<?= h($urlFor(['sort' => $browse['sort'], 'dir' => $browse['dir']])) ?>">ล้างคำค้นหา</a>
      <?php endif; ?>
    </form>
    <div class="table-meta-actions">
      <?php if ($meta['pk']): ?>
        <span class="muted" style="font-size:.8rem"><?= ui_icon('filter') ?> เรียงตาม <?= h($browse['sort'] !== '' ? admin_col_label($browse['sort']) : 'ค่าเริ่มต้น') ?></span>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$browse['rows']): ?>
    <div class="empty-state">
      <span class="empty-icon"><?= ui_icon($q !== '' ? 'search' : 'archive') ?></span>
      <b><?= $q !== '' ? 'ไม่พบข้อมูลที่ตรงกับ “' . h($q) . '”' : 'ยังไม่มีข้อมูลในตารางนี้' ?></b>
      <p><?= $q !== '' ? 'ลองใช้คำค้นหาที่สั้นลง หรือค้นหาด้วยรหัสคีย์หลัก' : ($meta['writable'] ? 'เริ่มต้นเพิ่มข้อมูลแรกได้จากปุ่ม “เพิ่มข้อมูลใหม่” ด้านบน' : 'ตารางนี้ยังไม่มีข้อมูล') ?></p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <?php foreach ($meta['column_order'] as $cn):
                $col     = $meta['columns'][$cn];
                $isPk    = in_array($cn, $meta['pk'], true);
                $isFk    = isset($meta['fks_by_col'][$cn]);
                $isSort  = $browse['sort'] === $cn;
                $nextDir = ($isSort && $browse['dir'] === 'asc') ? 'desc' : 'asc';
                $sortUrl = $urlFor(['sort' => $cn, 'dir' => $nextDir, 'page' => 1]);
                $flags   = [];
                if ($isPk) {
                    $flags[] = '<span class="col-flag col-flag-pk">PK</span>';
                }
                if ($isFk) {
                    $flags[] = '<span class="col-flag">FK</span>';
                }
                if ($col['generated']) {
                    $flags[] = '<span class="col-flag">GEN</span>';
                }
            ?>
              <th scope="col">
                <a class="sort-link<?= $isSort ? ' is-sorted' : '' ?>" href="<?= h($sortUrl) ?>"
                   title="เรียงตาม <?= h(admin_col_label($cn)) ?>">
                  <?= h(admin_col_label($cn)) ?>
                  <span class="sort-ind" aria-hidden="true"><?= $isSort ? ($browse['dir'] === 'asc' ? '▲' : '▼') : '↕' ?></span>
                </a>
                <span class="col-meta"><code><?= h($cn) ?></code><?= $flags ? ' ' . implode(' ', $flags) : '' ?></span>
              </th>
            <?php endforeach; ?>
            <?php if ($meta['writable']): ?>
              <th scope="col" class="cell-actions-col">จัดการ</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($browse['rows'] as $row):
            $pk = admin_row_pk($meta, $row);
            $rowLabel = admin_row_label($name, $row, false);
            if ($meta['writable']) {
                $confirm = 'ลบข้อมูลใน' . $meta['label'] . ' (' . admin_pk_key($meta, $pk) . ')'
                    . ($rowLabel !== '' ? ' “' . $rowLabel . '”' : '') . ' ออกจากฐานข้อมูล? การลบนี้ไม่สามารถกู้คืนได้';
                if ($cascadeChildren) {
                    $confirm .= ' - ข้อมูลลูกในตาราง ' . implode(', ', $cascadeChildren) . ' จะถูกลบตาม';
                }
            }
        ?>
          <tr>
            <?php foreach ($meta['column_order'] as $cn):
                $col = $meta['columns'][$cn];
                $val = $row[$cn] ?? null;
                $cell = admin_render_cell($meta, $col, $val, isset($fkMaps[$cn]) ? $fkMaps[$cn] : null);
                // FK: แสดงป้ายชื่อ + รหัสดิบกำกับ
                if (isset($fkMaps[$cn]) && $val !== null && $val !== '') {
                    $cell .= ' <span class="muted mono cell-sub">' . h((string)$val) . '</span>';
                }
            ?>
              <td><?= $cell ?></td>
            <?php endforeach; ?>
            <?php if ($meta['writable']): ?>
              <td class="cell-actions-col">
                <div class="row-actions">
                  <a class="btn btn-sm btn-line" href="<?= h(admin_edit_url($name, $meta, $row)) ?>"><?= ui_icon('edit') ?>แก้ไข</a>
                  <form method="post" class="js-confirm" action="<?= h($selfUrl) ?>" data-confirm="<?= h($confirm) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <?= admin_pk_hidden_inputs($meta, $pk) ?>
                    <input type="hidden" name="q" value="<?= h($q) ?>">
                    <input type="hidden" name="sort" value="<?= h($browse['sort']) ?>">
                    <input type="hidden" name="dir" value="<?= h($browse['dir']) ?>">
                    <input type="hidden" name="page" value="<?= (int)$browse['page'] ?>">
                    <button class="btn btn-sm btn-red" type="submit"><?= ui_icon('trash') ?>ลบ</button>
                  </form>
                </div>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= admin_pager($browse['page'], $browse['pages'], $browse['total'], $browse['per_page'], $pageUrl) ?>
    <p class="hint" style="margin:.7rem 0 0">
      ค้นหาจากคอลัมน์ข้อความทุกคอลัมน์ (ยกเว้นรหัสผ่าน) และรหัสคีย์หลัก · คลิกหัวคอลัมน์เพื่อเรียงลำดับ · แสดงหน้าละ <?= (int)$browse['per_page'] ?> แถว
    </p>
  <?php endif; ?>
</div>

<?php if ($meta['writable']): ?>
  <?php admin_confirm_modal('ยืนยันการลบข้อมูล', 'ลบเลย'); ?>
<?php endif; ?>
<?php page_foot(); ?>
