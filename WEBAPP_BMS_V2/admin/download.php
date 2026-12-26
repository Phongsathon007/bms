<?php
/**
 * ADMIN - ดาวน์โหลดไฟล์สำรอง (ตรวจสิทธิ์ ADMIN + ชื่อไฟล์ตามรูปแบบเท่านั้น)
 */
require_once __DIR__ . '/../inc/admin_db.php';
$user = require_admin();

$name = (string)($_GET['file'] ?? '');
try {
    $path = admin_backup_path($name);
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('ไม่พบไฟล์สำรองที่ระบุ');
}

// ตรวจชื่อซ้ำอีกชั้นก่อนส่ง header (กัน header injection)
if (!preg_match(ADMIN_BACKUP_RE, $name)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('ชื่อไฟล์ไม่ถูกต้อง');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . (string)filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
readfile($path);
exit;
