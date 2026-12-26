<?php
/**
 * ADMIN - รายการตาราง/VIEW ทั้งหมด จัดกลุ่มตามหมวด
 */
require_once __DIR__ . '/../inc/admin_ui.php';
$user = require_admin();

$groups = admin_groups();
$byGroup = [];
foreach (admin_schema_list() as $t) {
    $name = (string)$t['TABLE_NAME'];
    $meta = admin_table_meta($name);
    if (!$meta) {
        continue;
    }
    $byGroup[$meta['group']][] = $meta;
}

$groupIcons = [
    'master' => 'db',
    'people' => 'user',
    'report' => 'report',
    'views'  => 'eye',
    'system' => 'shield',
    'other'  => 'list',
];

page_head('ตารางทั้งหมด', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ดูแลระบบ · ADMIN</span>
    <h1>ตารางทั้งหมด</h1>
    <p class="page-sub">เรียกดูข้อมูลทุกตารางและ VIEW - ตารางธุรกิจที่มีคีย์หลักเพิ่ม/แก้ไข/ลบได้ ส่วนประวัติการอนุมัติ ตารางภายใน และ VIEW เป็นแบบอ่านอย่างเดียว</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="index.php"><?= ui_icon('db') ?>ภาพรวมฐานข้อมูล</a>
    <a class="btn btn-line" href="backup.php"><?= ui_icon('download') ?>สำรองข้อมูล</a>
  </div>
</div>

<?php foreach ($groups as $g => $gdef):
    if (empty($byGroup[$g])) {
        continue;
    }
    $list = $byGroup[$g];
    usort($list, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
?>
<section class="card" id="g-<?= h($g) ?>">
  <div class="card-head">
    <div>
      <h2><?= ui_icon($groupIcons[$g] ?? 'db') ?><?= h($gdef['label']) ?> <span class="count-pill"><?= count($list) ?></span></h2>
      <p class="muted" style="margin:.25rem 0 0;font-size:.84rem"><?= h($gdef['hint']) ?></p>
    </div>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>ตาราง / VIEW</th>
          <th>ประเภท</th>
          <th>คีย์หลัก</th>
          <th class="num">จำนวนแถว</th>
          <th class="num">ขนาด</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($list as $meta):
          $name  = $meta['name'];
          $count = admin_table_count($name);
          $size  = $meta['is_view'] ? null : ($meta['data_length'] + $meta['index_length']);
      ?>
        <tr>
          <td>
            <b><?= h($meta['label']) ?></b>
            <span class="cell-sub mono"><?= h($name) ?></span>
          </td>
          <td><?= admin_type_tags($meta) ?></td>
          <td>
            <?php if ($meta['pk']): ?>
              <span class="mono" style="font-size:.8rem"><?= h(implode(', ', $meta['pk'])) ?></span>
            <?php else: ?>
              <span class="muted">-</span>
            <?php endif; ?>
          </td>
          <td class="num"><?= number_format($count) ?></td>
          <td class="num"><?= $size === null ? '<span class="muted">-</span>' : h(admin_format_bytes($size)) ?></td>
          <td>
            <div class="row-actions">
              <a class="btn btn-sm btn-line" href="<?= h(admin_url_table($name)) ?>"><?= ui_icon('eye') ?>ดูข้อมูล</a>
              <?php if ($meta['writable']): ?>
                <a class="btn btn-sm" href="<?= h(admin_url_row($name, 'create')) ?>"><?= ui_icon('plus') ?>เพิ่ม</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endforeach; ?>

<?php page_foot(); ?>
