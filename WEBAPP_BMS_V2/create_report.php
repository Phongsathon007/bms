<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
check_csrf();

if (empty($user['teacher_id'])) {
    flash('บัญชีนี้ไม่ผูกกับข้อมูลครู จึงสร้างรายงานไม่ได้', 'err');
    redirect('dashboard.php');
}

$yearBe = (int)($_POST['year_be'] ?? active_year());
if ($yearBe < 2500 || $yearBe > 2700) {
    flash('ปีการศึกษาไม่ถูกต้อง', 'err');
    redirect('dashboard.php');
}

$exists = scalar(
    'SELECT report_id FROM TBReport WHERE teacher_id = ? AND academic_year = ?',
    [$user['teacher_id'], $yearBe]
);
if ($exists) {
    redirect('report.php?id=' . rawurlencode((string)$exists));
}

$roundSt = year_round_status($yearBe);
if (!$roundSt['open']) {
    flash('ไม่สามารถสร้างรายงานปี ' . $yearBe . ' ได้ ' . $roundSt['reason'], 'err');
    redirect('dashboard.php');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $newId = next_report_id($yearBe);
    q(
        'INSERT INTO TBReport (report_id, teacher_id, academic_year, status)
         VALUES (?, ?, ?, ?)',
        [$newId, $user['teacher_id'], $yearBe, 'DRAFT']
    );
    // เตรียมแถวเริ่มต้นของตารางลูกแบบ 1:1 (รายงาน 1 ฉบับ : 1 แถว)
    q('INSERT INTO TBReflection (report_id) VALUES (?)', [$newId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

flash('สร้างรายงานปี ' . $yearBe . ' แล้ว กรอกข้อมูลได้เลย');
redirect('report.php?id=' . rawurlencode($newId));
