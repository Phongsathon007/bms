<?php
/**
 * UI helper สำหรับหน้า admin/* (ฟอร์ม / เซลล์ตาราง / แบ่งหน้า)
 * ใช้คู่กับ inc/admin_db.php - ทุกค่าที่แสดงผ่าน h() หรือ helper ที่ escape แล้ว
 */
require_once __DIR__ . '/admin_db.php';
require_once __DIR__ . '/layout.php';

/** URL ไปหน้าดูข้อมูลตาราง */
function admin_url_table(string $table, array $params = []): string
{
    return 'table.php?' . http_build_query(['name' => $table] + $params);
}

/** URL ไปหน้าฟอร์มเพิ่ม/แก้ไข */
function admin_url_row(string $table, string $action, ?array $pk = null, array $extra = []): string
{
    $params = ['table' => $table, 'action' => $action];
    if ($pk !== null && $action === 'edit') {
        $params['pk'] = $pk;
    }
    return 'row.php?' . http_build_query($params + $extra);
}

/** กล่องข้อความ error หลายรายการ */
function admin_errors_html(array $errors): string
{
    if (!$errors) {
        return '';
    }
    $items = '';
    foreach ($errors as $e) {
        $items .= '<div>' . h($e) . '</div>';
    }
    return '<div class="flash flash-err admin-errors" role="alert"><div>' . $items . '</div></div>';
}

/** ป้ายการกระทำใน audit log */
function admin_action_tag(string $action): string
{
    $map = [
        'INSERT'  => ['เพิ่มข้อมูล', 'tag-green'],
        'UPDATE'  => ['แก้ไขข้อมูล', 'tag-amber'],
        'DELETE'  => ['ลบข้อมูล', 'tag-red'],
        'BACKUP'  => ['สำรองข้อมูล', 'tag-neutral'],
        'RESTORE' => ['กู้คืนข้อมูล', 'tag-red'],
    ];
    [$label, $cls] = $map[$action] ?? [$action, 'tag-neutral'];
    return '<span class="tag ' . $cls . '">' . h($label) . '</span> <span class="mono tag-code">' . h($action) . '</span>';
}

/** ป้ายชนิดตาราง (ตาราง / VIEW / อ่านอย่างเดียว) */
function admin_type_tags(array $meta): string
{
    $html = '';
    if ($meta['is_view']) {
        $html .= '<span class="tag tag-neutral">VIEW</span>';
    } else {
        $html .= '<span class="tag tag-green">ตาราง</span>';
    }
    if (!$meta['writable']) {
        $html .= ' <span class="tag tag-amber">อ่านอย่างเดียว</span>';
    }
    return $html;
}

function admin_rule_label(string $rule): string
{
    return [
        'CASCADE'     => 'ลบตาม (CASCADE)',
        'RESTRICT'    => 'ห้ามลบถ้ามีข้อมูลอ้างอิง (RESTRICT)',
        'NO ACTION'   => 'ห้ามลบถ้ามีข้อมูลอ้างอิง (NO ACTION)',
        'SET NULL'    => 'ตั้งเป็น NULL (SET NULL)',
        'SET DEFAULT' => 'ตั้งเป็นค่าเริ่มต้น (SET DEFAULT)',
    ][strtoupper($rule)] ?? $rule;
}

/**
 * สร้างช่องกรอกหนึ่งคอลัมน์
 * @param mixed $value ค่าปัจจุบัน (string|null)
 */
function admin_render_field(array $meta, array $col, $value, string $mode, ?array $fkMap = null, bool $wide = false): string
{
    $name = $col['name'];
    $id   = 'f_' . $name;
    $kind = admin_column_input_kind($meta, $col);
    $val  = $value === null ? '' : (string)$value;
    $required = $mode === 'create'
        ? (!$col['nullable'] && !$col['has_default'] && !$col['auto'] && empty($col['system_id']))
        : !$col['nullable'];
    // คอลัมน์ที่ nullable ไม่ต้องบังคับกรอก (เว้นว่าง = NULL)
    if ($col['nullable']) {
        $required = false;
    }
    $reqAttr = $required ? ' required' : '';
    $attrs   = 'name="' . h($name) . '" id="' . h($id) . '"' . $reqAttr;

    $hint = '';
    $input = '';

    switch ($kind) {
        case 'fk':
            $fk   = $meta['fks_by_col'][$name];
            $opts = $fkMap ?? admin_fk_map($meta, $name);
            $input = '<select ' . $attrs . '>';
            $input .= '<option value="">' . ($col['nullable'] ? '- ไม่ระบุ -' : '- เลือก -') . '</option>';
            $found = false;
            foreach ($opts as $k => $label) {
                $sel = ((string)$k === $val) ? ' selected' : '';
                if ($sel !== '') {
                    $found = true;
                }
                $input .= '<option value="' . h((string)$k) . '"' . $sel . '>' . h($label) . '</option>';
            }
            if ($val !== '' && !$found) {
                $input .= '<option value="' . h($val) . '" selected>' . h($val) . ' (ไม่พบในตารางอ้างอิง)</option>';
            }
            $input .= '</select>';
            $hint = 'อ้างอิง ' . $fk['ref_table'] . '.' . $fk['ref_columns'][0]
                  . ' · ' . admin_rule_label($fk['delete_rule']);
            break;

        case 'select':
            $opts = $meta['check_options'][$name] ?? [];
            $input = '<select ' . $attrs . '>';
            $input .= '<option value="">- เลือก -</option>';
            foreach ($opts as $opt) {
                $sel = ((string)$opt === $val) ? ' selected' : '';
                $input .= '<option value="' . h((string)$opt) . '"' . $sel . '>'
                        . h(admin_option_label($name, (string)$opt)) . '</option>';
            }
            $input .= '</select>';
            break;

        case 'bool':
            $input = '<select ' . $attrs . '>';
            $input .= '<option value="1"' . ($val === '1' ? ' selected' : '') . '>ใช่ (1)</option>';
            $input .= '<option value="0"' . ($val === '0' ? ' selected' : '') . '>ไม่ใช่ (0)</option>';
            $input .= '</select>';
            break;

        case 'int':
            $input = '<input type="number" step="1" ' . $attrs . ' value="' . h($val) . '" placeholder="'
                   . ($col['nullable'] ? 'เว้นว่าง = ไม่ระบุ' : '') . '">';
            if ($col['nullable']) {
                $hint = 'เว้นว่าง = NULL';
            }
            break;

        case 'decimal':
            $input = '<input type="number" step="any" ' . $attrs . ' value="' . h($val) . '" placeholder="'
                   . ($col['nullable'] ? 'เว้นว่าง = ไม่ระบุ' : '') . '">';
            if ($col['nullable']) {
                $hint = 'เว้นว่าง = NULL';
            }
            break;

        case 'date':
            $input = '<input type="date" ' . $attrs . ' value="' . h($val) . '">';
            break;

        case 'datetime':
            $dtVal = $val !== '' ? str_replace(' ', 'T', $val) : '';
            $input = '<input type="datetime-local" step="1" ' . $attrs . ' value="' . h($dtVal) . '">';
            $hint = 'วันเวลาแบบ ค.ศ. (YYYY-MM-DD HH:MM:SS)';
            break;

        case 'time':
            $input = '<input type="time" step="1" ' . $attrs . ' value="' . h($val) . '">';
            break;

        case 'textarea':
            $maxAttr = $col['max_len'] !== null ? ' maxlength="' . (int)$col['max_len'] . '"' : '';
            $input = '<textarea ' . $attrs . ' rows="4"' . $maxAttr . '>' . h($val) . '</textarea>';
            break;

        default: // text
            $maxAttr = $col['max_len'] !== null ? ' maxlength="' . (int)$col['max_len'] . '"' : '';
            $input = '<input type="text" ' . $attrs . $maxAttr . ' value="' . h($val) . '" autocomplete="off">';
            break;
    }

    $hintParts = [];
    if ($hint !== '') {
        $hintParts[] = $hint;
    }
    if ($col['comment'] !== '') {
        $hintParts[] = $col['comment'];
    }
    if ($col['max_len'] !== null && in_array($kind, ['text', 'textarea'], true)) {
        $hintParts[] = 'สูงสุด ' . $col['max_len'] . ' ตัวอักษร';
    }
    $hintHtml = $hintParts ? '<p class="hint field-hint">' . h(implode(' · ', $hintParts)) . '</p>' : '';

    return '<div class="field field-col-wrap' . ($wide ? ' field-wide' : '') . '">'
        . '<label class="f" for="' . h($id) . '">' . h(admin_col_label($name))
        . ($required ? ' <span class="req" title="จำเป็นต้องกรอก">*</span>' : '')
        . ' <code class="field-col">' . h($name) . '</code></label>'
        . $input . $hintHtml
        . '</div>';
}

/** ช่องตั้งรหัสผ่าน (TBUsers) - รับรหัสใหม่แล้วแฮชฝั่งเซิร์ฟเวอร์เท่านั้น */
function admin_render_password_field(string $mode): string
{
    $isCreate = $mode === 'create';
    $label = $isCreate ? 'รหัสผ่านเริ่มต้น' : 'ตั้งรหัสผ่านใหม่ (ถ้าต้องการเปลี่ยน)';
    $hint  = $isCreate
        ? 'อย่างน้อย 8 ตัวอักษร - ระบบเก็บเป็นแฮช ไม่เก็บรหัสผ่านจริง'
        : 'เว้นว่างไว้ถ้าไม่เปลี่ยนรหัสผ่าน · อย่างน้อย 8 ตัวอักษร - ระบบไม่แสดงรหัสผ่านเดิม';
    return '<div class="field field-col-wrap field-wide">'
        . '<label class="f" for="f_password_new">' . h($label)
        . ($isCreate ? ' <span class="req" title="จำเป็นต้องกรอก">*</span>' : '')
        . ' <code class="field-col">password_new</code></label>'
        . '<div class="input-wrap has-toggle">'
        . '<input type="password" name="password_new" id="f_password_new" autocomplete="new-password" minlength="8"'
        . ($isCreate ? ' required' : '') . ' placeholder="' . ($isCreate ? '' : 'เว้นว่าง = ใช้รหัสผ่านเดิม') . '">'
        . '<button class="pw-toggle" type="button" data-pw-toggle="#f_password_new" aria-label="แสดงรหัสผ่าน" aria-pressed="false">'
        . '<span class="pw-ico-on">' . ui_icon('eye') . '</span><span class="pw-ico-off">' . ui_icon('eye-off') . '</span>'
        . '</button>'
        . '</div>'
        . '<p class="hint field-hint">' . h($hint) . '</p>'
        . '</div>';
}

/**
 * แสดงค่าเซลล์หนึ่งในตาราง browse
 * @param mixed $value
 * @param array|null $fkMap [รหัส => ป้ายชื่อ] สำหรับคอลัมน์ FK
 */
function admin_render_cell(array $meta, array $col, $value, ?array $fkMap = null): string
{
    $name = $col['name'];
    if ($value === null) {
        return '<span class="muted">-</span>';
    }
    $s = (string)$value;

    if ($name === 'password_hash' || $name === 'password') {
        return '<span class="muted mono" title="ไม่แสดงค่าแฮช">••••••••</span>';
    }
    if ($name === 'status' && in_array($s, ['DRAFT', 'PENDING', 'REVISION', 'APPROVED'], true)) {
        return badge($s);
    }
    if ($name === 'role') {
        return h(role_label($s)) . ' <span class="muted mono cell-sub">' . h($s) . '</span>';
    }
    if ($fkMap !== null) {
        $label = $fkMap[$s] ?? $s;
        return '<span title="' . h('รหัสอ้างอิง ' . $s) . '">' . h($label) . '</span>';
    }
    if ($col['bool']) {
        return $s === '1'
            ? '<span class="tag tag-green">ใช่</span>'
            : '<span class="tag tag-neutral">ไม่ใช่</span>';
    }
    if (in_array($col['data_type'], ['datetime', 'timestamp', 'date', 'time'], true)) {
        return '<span class="nowrap">' . h($s) . '</span>';
    }
    if (in_array($col['data_type'], ['text', 'tinytext', 'mediumtext', 'longtext'], true)
        || ($col['max_len'] !== null && $col['max_len'] > 120)) {
        $short = mb_strlen($s, 'UTF-8') > 70 ? mb_strimwidth($s, 0, 70, '…', 'UTF-8') : $s;
        return '<span title="' . h($s) . '">' . h($short) . '</span>';
    }
    return h($s);
}

/** แบ่งหน้าพร้อมลิงก์ */
function admin_pager(int $page, int $pages, int $total, int $perPage, callable $urlFor): string
{
    $from = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $to   = min($total, $page * $perPage);
    $info = $total > 0
        ? 'แสดง ' . number_format($from) . '–' . number_format($to) . ' จาก ' . number_format($total) . ' แถว · หน้า ' . $page . '/' . $pages
        : 'ไม่พบข้อมูล · หน้า ' . $page . '/' . $pages;
    $html = '<div class="pager"><span class="pager-info">' . h($info) . '</span>';
    if ($pages > 1) {
        $html .= '<div class="pager-links">';
        $html .= $page > 1
            ? '<a class="pg-btn" href="' . h($urlFor($page - 1)) . '" rel="prev">← ก่อนหน้า</a>'
            : '<span class="pg-btn is-disabled">← ก่อนหน้า</span>';

        $nums = [];
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
                $nums[] = $i;
            }
        }
        $prev = 0;
        foreach ($nums as $i) {
            if ($prev > 0 && $i - $prev > 1) {
                $html .= '<span class="pg-gap">…</span>';
            }
            if ($i === $page) {
                $html .= '<span class="pg-btn is-current" aria-current="page">' . $i . '</span>';
            } else {
                $html .= '<a class="pg-btn" href="' . h($urlFor($i)) . '">' . $i . '</a>';
            }
            $prev = $i;
        }
        $html .= $page < $pages
            ? '<a class="pg-btn" href="' . h($urlFor($page + 1)) . '" rel="next">ถัดไป →</a>'
            : '<span class="pg-btn is-disabled">ถัดไป →</span>';
        $html .= '</div>';
    }
    return $html . '</div>';
}

/** ข้อความประกาศแจ้งเตือน (notice) */
function admin_notice(string $type, string $icon, string $html): string
{
    if ($type === 'warn') {
        $icon = 'alert';
    }
    return '<div class="notice notice-' . h($type) . '">' . ui_icon($icon) . '<div>' . $html . '</div></div>';
}

/** ช่องกรอกนี้ควรกินเต็มความกว้างของฟอร์มหรือไม่ */
function admin_field_wide(array $meta, array $col): bool
{
    return admin_column_input_kind($meta, $col) === 'textarea';
}

/** ค่า PK ของแถวในรูปแบบ array สำหรับ query string */
function admin_pk_params(array $meta, array $row): array
{
    $out = [];
    foreach ($meta['pk'] as $pkCol) {
        $out[$pkCol] = (string)($row[$pkCol] ?? '');
    }
    return $out;
}

/** hidden inputs pk[col]=value สำหรับฟอร์มลบ */
function admin_pk_hidden_inputs(array $meta, array $pk): string
{
    $html = '';
    foreach ($meta['pk'] as $pkCol) {
        $html .= '<input type="hidden" name="pk[' . h($pkCol) . ']" value="' . h((string)($pk[$pkCol] ?? '')) . '">';
    }
    return $html;
}

/** ลิงก์หน้าแก้ไขแถว */
function admin_edit_url(string $table, array $meta, array $row): string
{
    return 'row.php?' . http_build_query([
        'table'  => $table,
        'action' => 'edit',
        'pk'     => admin_pk_params($meta, $row),
    ]);
}

/** JSON สำหรับแสดงผลแบบอ่านง่าย (escape แล้ว) */
function admin_json_pretty(?string $json): string
{
    if ($json === null || trim($json) === '') {
        return '<span class="muted">- ไม่มีข้อมูล -</span>';
    }
    $decoded = json_decode($json, true);
    if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
        return h($json);
    }
    $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return h($pretty === false ? $json : $pretty);
}

/** modal ยืนยันก่อนส่งฟอร์ม (ใช้กับฟอร์ม class="js-confirm" data-confirm="...") */
function admin_confirm_modal(string $title = 'ยืนยันการลบข้อมูล', string $okLabel = 'ลบเลย', bool $danger = true): void
{
    ?>
<div id="confirmModal" class="confirm-modal" hidden>
  <div class="confirm-modal__card" role="alertdialog" aria-modal="true"
       aria-labelledby="confirmModalTitle" aria-describedby="confirmModalText">
    <span class="confirm-modal__icon<?= $danger ? '' : ' is-ok' ?>" aria-hidden="true"><?= $danger ? '!' : '&#10003;' ?></span>
    <h3 id="confirmModalTitle"><?= h($title) ?></h3>
    <p id="confirmModalText"></p>
    <div class="confirm-modal__actions">
      <button type="button" class="btn btn-line" data-confirm-cancel>ยกเลิก</button>
      <button type="button" class="btn<?= $danger ? ' btn-red' : '' ?>" data-confirm-ok><?= h($okLabel) ?></button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('confirmModal');
  if (!modal) return;
  var text = document.getElementById('confirmModalText');
  var okBtn = modal.querySelector('[data-confirm-ok]');
  var cancelBtn = modal.querySelector('[data-confirm-cancel]');
  var pending = null;
  var lastFocus = null;

  function open(form, message) {
    pending = form;
    lastFocus = document.activeElement;
    text.textContent = message || 'ยืนยันการทำรายการนี้?';
    modal.hidden = false;
    okBtn.focus();
  }

  function close() {
    modal.hidden = true;
    pending = null;
    if (lastFocus && lastFocus.focus) lastFocus.focus();
    lastFocus = null;
  }

  document.addEventListener('submit', function (e) {
    if (!e.target.classList || !e.target.classList.contains('js-confirm')) return;
    e.preventDefault();
    open(e.target, e.target.getAttribute('data-confirm'));
  });

  okBtn.addEventListener('click', function () {
    if (!pending) return;
    var form = pending;
    close();
    form.submit();
  });

  cancelBtn.addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) close();
  });
})();
</script>
<?php
}
