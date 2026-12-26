<?php
/**
 * ADMIN - ประวัติการใช้งาน (admin_audit_log) : ดู/กรอง/ค้นหา + ข้อมูลก่อน-หลัง
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$actions = [
    'INSERT'  => 'เพิ่มข้อมูล',
    'UPDATE'  => 'แก้ไขข้อมูล',
    'DELETE'  => 'ลบข้อมูล',
    'BACKUP'  => 'สำรองข้อมูล',
    'RESTORE' => 'กู้คืนข้อมูล',
];

$defs       = admin_defs();
$tableNames = array_keys($defs);

$action = strtoupper(trim((string)($_GET['action'] ?? '')));
if (!isset($actions[$action])) {
    $action = '';
}
$table = (string)($_GET['table'] ?? '');
if ($table !== '' && !in_array($table, $tableNames, true)) {
    $table = '';
}
$q    = trim((string)($_GET['q'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to   = trim((string)($_GET['to'] ?? ''));
$validDate = function (string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
};
if (!$validDate($from)) {
    $from = '';
}
if (!$validDate($to)) {
    $to = '';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;

$where  = ['1 = 1'];
$params = [];
if ($action !== '') {
    $where[]  = 'action = ?';
    $params[] = $action;
}
if ($table !== '') {
    $where[]  = 'table_name = ?';
    $params[] = $table;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '\\%_') . '%';
    $ors  = ['audit_id LIKE ?', 'user_id LIKE ?', 'username LIKE ?', 'table_name LIKE ?', 'row_key LIKE ?', 'ip_address LIKE ?'];
    $ps   = [$like, $like, $like, $like, $like, $like];
    $where[] = '(' . implode(' OR ', $ors) . ')';
    $params  = array_merge($params, $ps);
}
if ($from !== '') {
    $where[]  = 'created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[]  = 'created_at < ?';
    $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$total = (int)scalar('SELECT COUNT(*) FROM admin_audit_log' . $whereSql, $params);
$pages = max(1, (int)ceil($total / $perPage));
$page  = max(1, min($page, $pages));
$offset = ($page - 1) * $perPage;

$rows = all(
    'SELECT audit_id, user_id, username, action, table_name, row_key, before_json, after_json, ip_address, created_at
       FROM admin_audit_log' . $whereSql . '
      ORDER BY CHAR_LENGTH(audit_id) DESC, audit_id DESC
      LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset,
    $params
);

$filters = ['action' => $action, 'table' => $table, 'q' => $q, 'from' => $from, 'to' => $to];
$filterParams = array_filter($filters, fn($v) => $v !== '');
$pageUrl = function (int $p) use ($filterParams): string {
    return 'audit.php?' . http_build_query($filterParams + ['page' => $p]);
};
$hasFilter = (bool)$filterParams;

page_head('ประวัติการใช้งาน', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>
    <h1>ประวัติการใช้งาน</h1>
    <p class="page-sub">ทุกครั้งที่มีการเพิ่ม แก้ไข ลบ สำรอง หรือกู้คืนข้อมูล ระบบจะบันทึกผู้ทำรายการ เวลา และข้อมูลก่อน–หลังไว้ที่ตาราง <span class="mono">admin_audit_log</span></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
    <a class="btn btn-line" href="tables.php"><?= ui_icon('list') ?>ตารางทั้งหมด</a>
  </div>
</div>

<?= admin_notice('neutral', 'shield', '<b>อ่านได้อย่างเดียว:</b> ประวัติการใช้งานถูกลบ/แก้ไขจากหน้าเว็บไม่ได้ และไม่ถูกเขียนทับเมื่อกู้คืนฐานข้อมูล · รหัสผ่าน (<code class="mono">TBUsers.password</code>) ถูกปกปิดเป็น <code class="mono">[ปกปิด]</code> ก่อนบันทึก') ?>

<div class="card">
  <form method="get" action="audit.php" class="admin-filter-form">
    <div class="field">
      <label class="f" for="f_action">การกระทำ</label>
      <select id="f_action" name="action">
        <option value="">ทั้งหมด</option>
        <?php foreach ($actions as $k => $lbl): ?>
          <option value="<?= h($k) ?>" <?= $action === $k ? 'selected' : '' ?>><?= h($lbl) ?> (<?= h($k) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="f" for="f_table">ตาราง</label>
      <select id="f_table" name="table">
        <option value="">ทั้งหมด</option>
        <?php foreach ($tableNames as $tn): ?>
          <option value="<?= h($tn) ?>" <?= $table === $tn ? 'selected' : '' ?>><?= h(($defs[$tn][1] ?? $tn) . ' · ' . $tn) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field admin-filter-q">
      <label class="f" for="f_q">ค้นหา</label>
      <input type="search" id="f_q" name="q" value="<?= h($q) ?>" placeholder="ชื่อผู้ใช้ / ตาราง / คีย์แถว / IP / รหัสประวัติ (เช่น audit001)">
    </div>
    <div class="field">
      <label class="f" for="f_from">ตั้งแต่วันที่</label>
      <input type="date" id="f_from" name="from" value="<?= h($from) ?>">
    </div>
    <div class="field">
      <label class="f" for="f_to">ถึงวันที่</label>
      <input type="date" id="f_to" name="to" value="<?= h($to) ?>">
    </div>
    <div class="admin-filter-actions">
      <button class="btn btn-sm" type="submit"><?= ui_icon('filter') ?>กรองข้อมูล</button>
      <?php if ($hasFilter): ?>
        <a class="btn btn-sm btn-line" href="audit.php">ล้างตัวกรอง</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-head">
    <h2><?= ui_icon('history') ?>รายการประวัติ <span class="count-pill"><?= number_format($total) ?></span></h2>
    <?php if ($hasFilter): ?>
      <span class="muted" style="font-size:.82rem">กำลังแสดงผลตามตัวกรอง · จากทั้งหมด <?= number_format(admin_table_count(ADMIN_AUDIT_TABLE)) ?> รายการ</span>
    <?php else: ?>
      <span class="muted" style="font-size:.82rem">เรียงรายการใหม่สุดก่อน</span>
    <?php endif; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state">
      <span class="empty-icon"><?= ui_icon('history') ?></span>
      <b><?= $hasFilter ? 'ไม่พบประวัติที่ตรงกับตัวกรอง' : 'ยังไม่มีประวัติการใช้งาน' ?></b>
      <p><?= $hasFilter ? 'ลองล้างตัวกรองหรือเปลี่ยนช่วงวันที่' : 'เมื่อมีการเพิ่ม/แก้ไข/ลบ/สำรอง/กู้คืนข้อมูล รายการจะปรากฏที่นี่' ?></p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="audit-table">
        <thead>
          <tr>
            <th class="num">#</th>
            <th>เวลา (เวลาไทย)</th>
            <th>ผู้ใช้</th>
            <th>การกระทำ</th>
            <th>ตาราง / คีย์แถว</th>
            <th>IP</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r):
            $tn = $r['table_name'] !== null && $r['table_name'] !== '' ? (string)$r['table_name'] : '';
            $tl = $tn !== '' ? ($defs[$tn][1] ?? $tn) : '';
            $rk = (string)($r['row_key'] ?? '');
        ?>
          <tr class="audit-main-row">
            <td class="num mono"><?= h((string)$r['audit_id']) ?></td>
            <td class="nowrap"><?= h(admin_format_datetime((string)$r['created_at'])) ?></td>
            <td>
              <b><?= h((string)$r['username']) ?></b>
              <?php if ($r['user_id'] !== null): ?>
                <span class="cell-sub muted mono">user_id <?= h((string)$r['user_id']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= admin_action_tag((string)$r['action']) ?></td>
            <td>
              <?php if ($tn !== ''): ?>
                <?php if (admin_table_meta($tn)): ?>
                  <a href="<?= h(admin_url_table($tn)) ?>" class="mono" style="font-size:.8rem"><?= h($tn) ?></a>
                <?php else: ?>
                  <span class="mono" style="font-size:.8rem"><?= h($tn) ?></span>
                <?php endif; ?>
                <span class="cell-sub muted"><?= h($tl) ?></span>
              <?php else: ?>
                <span class="muted">ทั้งฐานข้อมูล</span>
              <?php endif; ?>
              <?php if ($rk !== ''): ?>
                <span class="cell-sub audit-rowkey mono" title="<?= h($rk) ?>"><?= h($rk) ?></span>
              <?php endif; ?>
            </td>
            <td class="mono muted nowrap" style="font-size:.78rem"><?= h((string)($r['ip_address'] ?? '-')) ?></td>
            <td class="nowrap"><a class="btn btn-sm btn-line" href="#audit-<?= h((string)$r['audit_id']) ?>">รายละเอียด</a></td>
          </tr>
          <tr class="audit-detail-row" id="audit-<?= h((string)$r['audit_id']) ?>">
            <td colspan="7">
              <details class="audit-details">
                <summary>ดูข้อมูลก่อน / หลังการเปลี่ยนแปลง (JSON)</summary>
                <div class="audit-json-grid">
                  <div>
                    <span class="audit-json-label">ก่อนเปลี่ยน (before)</span>
                    <pre class="audit-json"><?= admin_json_pretty($r['before_json'] !== null ? (string)$r['before_json'] : null) ?></pre>
                  </div>
                  <div>
                    <span class="audit-json-label">หลังเปลี่ยน (after)</span>
                    <pre class="audit-json"><?= admin_json_pretty($r['after_json'] !== null ? (string)$r['after_json'] : null) ?></pre>
                  </div>
                </div>
              </details>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= admin_pager($page, $pages, $total, $perPage, $pageUrl) ?>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
