<?php
/**
 * หน้าตรวจสอบข้อมูลอ้างอิง (diagnostic)
 * เปิด http://localhost/benjama/check_ref.php เพื่อตรวจว่าตารางหลักมีข้อมูลครบ
 * หน้าเว็บนี้อ่านข้อมูลเท่านั้น ไม่แก้ไขอะไร
 */
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (($user['role'] ?? '') !== 'ADMIN') {
    error_page(403, 'หน้านี้สำหรับผู้ดูแลระบบ (ADMIN)', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้านี้', $user);
}

$tables = [
    'TBSubjectType' => ['subject_type_id', 'subject_type_name'],
    'TBDepartment'  => ['dept_id', 'dept_name'],
    'TBSubject'     => ['subject_id', 'subject_name'],
];

function lab(array $row, array $keys): string
{
    foreach ($keys as $k) {
        if (isset($row[$k]) && trim((string)$row[$k]) !== '') {
            return (string)$row[$k];
        }
    }
    return '';
}
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<title>ตรวจสอบข้อมูลอ้างอิง</title>
<style>
body{font-family:Tahoma,sans-serif;font-size:18px;line-height:1.6;margin:24px;color:#111}
h1{font-size:24px;margin:0 0 12px}
h2{font-size:20px;margin:26px 0 6px;color:#0a4d39}
table{border-collapse:collapse;width:100%;margin:6px 0 14px}
th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;vertical-align:top}
th{background:#eef4f1}
.ok{color:#0a6b3f;font-weight:bold}
.bad{color:#b3261e;font-weight:bold}
code{font-size:15px;background:#f3f3f3;padding:1px 4px}
.box{border:2px solid #0a4d39;border-radius:8px;padding:10px 14px;margin:10px 0;background:#f6fbf8}
</style>
</head>
<body>
<h1>ตรวจสอบข้อมูลอ้างอิงของระบบ</h1>

<div class="box">
  <div>PHP <code><?= htmlspecialchars(PHP_VERSION) ?></code></div>
  <div>ฐานข้อมูล <code><?= htmlspecialchars(DB_NAME) ?></code></div>
  <div>mbstring <?= function_exists('mb_check_encoding') ? '<span class="ok">มี</span>' : '<span class="bad">ไม่มี</span>' ?></div>
</div>

<?php foreach ($tables as $table => $keys):
    $pk = $keys[0];
    try {
        $rows = all("SELECT * FROM $table ORDER BY $pk");
        $err = '';
    } catch (Throwable $e) {
        $rows = [];
        $err = $e->getMessage();
    }
?>
<h2>ตาราง <?= htmlspecialchars($table) ?> - <?= count($rows) ?> แถว</h2>
<?php if ($err): ?>
  <p class="bad">อ่านตารางไม่ได้ <?= htmlspecialchars($err) ?></p>
<?php elseif (!$rows): ?>
  <p class="bad">ตารางว่าง ไม่มีข้อมูล</p>
<?php else: ?>
  <table>
    <tr><th>รหัส</th><th>ชื่อ</th><th>UTF-8 ถูกต้อง</th></tr>
    <?php foreach ($rows as $row):
        $label = lab($row, $keys);
        $isUtf8 = $label !== '' && mb_check_encoding($label, 'UTF-8');
    ?>
    <tr>
      <td><?= htmlspecialchars((string)$row[$pk]) ?></td>
      <td><?= $label === '' ? '<span class="bad">(ว่าง)</span>' : htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
      <td><?= $isUtf8 ? '<span class="ok">ใช่</span>' : '<span class="bad">ไม่</span>' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
<?php endforeach; ?>
</body>
</html>
