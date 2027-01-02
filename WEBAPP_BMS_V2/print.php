<?php
require_once __DIR__ . '/inc/layout.php';


/**
 * ใส่โอกาสตัดบรรทัดแบบฉลาดสำหรับภาษาไทย
 * - เฉพาะ "รอยต่อที่เคยตัดผิด" ที่ถูกเย็บด้วย WORD JOINER (U+2060)
 * - ไม่เย็บทุกตัวอักษร -> text-justify: inter-character ยังขยายได้ -> ขอบขวาเรียบ
 * - ผลลัพธ์เป็น HTML-escaped
 */
function thai_wrap(?string $s): string
{
    $s = (string)$s;
    if ($s === '') {
        return '';
    }

    $joiner = "\u{2060}";

    // แต่ละรายการ = ส่วนที่อนุญาตให้ตัดได้ ระหว่างส่วนจะถูกเย็บ (ห้ามตัด)
    $segmentsList = [
        ['ปี', 'การ', 'ศึกษา'],
        ['หน่วย', 'การ', 'เรียนรู้'],
        ['แผน', 'การ', 'จัดการ', 'เรียนรู้'],
        ['โรงเรียน', 'เบญจมานุสรณ์'],
        ['กลุ่ม', 'สาระ', 'การ', 'เรียนรู้'],
        ['สถาน', 'ศึกษา'],
        ['หลัก', 'สูตร'],
        ['ผล', 'สัมฤทธิ์'],
        ['ประสบ', 'การณ์'],
        ['การ', 'ศึกษา'],
        ['การ', 'เรียนรู้'],
        ['การ', 'สอน'],
        ['การ', 'เรียน'],
        ['การ', 'พัฒนา'],
        ['การ', 'จัดการ'],
        ['การ', 'ประเมิน'],
        ['การ', 'วัด'],
        ['การ', 'อบรม'],
        ['ศึกษา', 'นิเทศก์'],
        ['เขต', 'พื้นที่', 'การ', 'ศึกษา'],
        ['การ', 'ออกแบบ', 'การ', 'สอน'],
        ['การ', 'อบรม', 'เชิง', 'ปฏิบัติการ'],
        ['คะแนน', 'เฉลี่ย'],
        ['สถานการณ์', 'จริง'],
        ['มัธยม', 'ศึกษา'],
        ['โรงเรียน'],
        ['กิจ', 'กรรม'],
        ['ผู้', 'บริหาร'],
        ['เท', 'คนิค'],
        ['วิธี', 'การ'],
        ['ห้อง', 'เรียน'],
        ['รหัส', 'วิชา'],
        ['หน่วยกิต'],
        ['คาบ/สัปดาห์'],
        ['ครั้ง/', 'ปี', 'การ', 'ศึกษา'],
        ['ครั้ง/', 'ภาค', 'เรียน'],
        ['สพม.', 'เขต'],
        ['อินเตอร์เน็ต'],
        ['แหล่ง', 'ความรู้'],
        ['ผู้', 'เรียน'],
        ['นัก', 'เรียน'],
        ['คณิต', 'ศาสตร์'],
        ['วิชา', 'คณิต', 'ศาสตร์'],
        ['ระดับ', 'ชั้น'],
        ['ชั้น', 'มัธยม', 'ศึกษา', 'ปีที่'],
        ['ปัญหา'],
        ['อุปสรรค'],
        ['ข้อ', 'เสนอ', 'แนะ'],
        ['ผู้', 'รายงาน'],
        ['ผู้', 'รับรอง'],
        ['ประธาน', 'กลุ่ม', 'สาระ'],
        ['กลุ่ม', 'งาน', 'แนะ', 'แนว'],
        ['ประธาน', 'กลุ่ม', 'งาน', 'แนะ', 'แนว'],
    ];

    $gluedMap = [];
    foreach ($segmentsList as $segments) {
        $word = implode('', $segments);
        $gluedMap[$word] = implode($joiner, $segments);
    }

    // กันคำซ้อน: แทนคำยาวก่อนเสมอ (เช่น ปีการศึกษา ก่อน การศึกษา)
    $words = array_keys($gluedMap);
    usort($words, static fn($a, $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
    $pattern = '/(' . implode('|', array_map(
        static fn($w) => preg_quote($w, '/'),
        $words
    )) . ')/u';
    $s = preg_replace_callback(
        $pattern,
        static fn(array $m): string => $gluedMap[$m[1]] ?? $m[1],
        $s
    );

    $escaped = h($s);
    // โอกาสตัดหลังช่องว่าง / เครื่องหมายวรรคตอน (ยังอยู่ในย่อหน้าเดิม)
    $escaped = preg_replace('/(\s+)/u', "$1\u{200B}", $escaped);
    $escaped = preg_replace('/([,.;:!?ฯๆ)\]\/])/u', "$1\u{200B}", $escaped);
    $escaped = preg_replace('/\x{200B}{2,}/u', "\u{200B}", $escaped);
    return $escaped;
}

function thai_nl2br(?string $s): string
{
    $s = (string)$s;
    if ($s === '') return '';
    // split by newlines, wrap each line, then join with <br>
    $lines = preg_split("/\r\n|\n|\r/", $s);
    $out = [];
    foreach ($lines as $line) {
        $out[] = thai_wrap($line);
    }
    return implode("<br>\n", $out);
}
$user = require_login();
$id = trim((string)($_GET['id'] ?? ''));
$r = one(
    'SELECT r.*, t.prefix, t.teacher_name, t.hire_date, t.eduTF, t.dept_id, d.dept_name
       FROM TBReport r
       JOIN TBTeacher t      ON t.teacher_id = r.teacher_id
       JOIN TBDepartment d   ON d.dept_id = t.dept_id
      WHERE r.report_id = ?',
    [$id]
);
if (!$r) {
    error_report_not_found($id, $user);
}
if (!can_access_report($user, $r)) {
    error_report_denied($user);
}

$teachings = all(
    'SELECT tt.*, s.subject_name, s.unit_times, s.plan_times, s.total_hours, s.credits,
            st.subject_type_name
       FROM TBTeaching tt
       JOIN TBSubject s            ON s.subject_id = tt.subject_id
       LEFT JOIN TBSubjectType st  ON st.subject_type_id = s.subject_type_id
      WHERE tt.report_id = ?
      ORDER BY s.subject_id, tt.class_level, tt.teaching_id',
    [$id]
);
$activity = one('SELECT * FROM TBActivity WHERE report_id = ?', [$id]) ?? [];
$reportSem = (int)($r['semester'] ?? 1);
$sup = one(
    'SELECT s.*, b.dept_name AS buddy_dept_name, c.dept_name AS coach_dept_name
       FROM TBSupervision s
       LEFT JOIN TBDepartment b ON b.dept_id = s.buddy_dept_id
       LEFT JOIN TBDepartment c ON c.dept_id = s.coach_dept_id
      WHERE s.report_id = ?
      ORDER BY s.supervision_id LIMIT 1',
    [$id]
);
$seminar = one('SELECT * FROM TBSeminar WHERE report_id = ?', [$id]);
$refl = one('SELECT * FROM TBReflection WHERE report_id = ?', [$id]) ?? [];
$majorMatchText = ((int)($r['eduTF'] ?? 1) === 1) ? 'ตรง' : 'ไม่ตรง';
$isGuidance = is_guidance_dept($r['dept_id'] ?? '', $r['dept_name'] ?? '');
$deptFull = dept_full_label($r['dept_name'] ?? '', $r['dept_id'] ?? '');
$chairLabel = dept_chair_label($r['dept_name'] ?? '', $r['dept_id'] ?? '');
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>รายงานการใช้หลักสูตรสถานศึกษา - <?= thai_wrap(teacher_name($r)) ?></title>
<link rel="icon" type="image/png" href="assets/LOGO_BMS.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  @page { size: A4; margin: 2.54cm; }
  * { box-sizing: border-box; }
  @font-face{
    font-family: 'THSarabunWeb';
    src: url('assets/fonts/THSarabunNew.ttf') format('truetype');
    font-weight: 400; font-style: normal;
    font-display: block;
  }
  @font-face{
    font-family: 'THSarabunWeb';
    src: url('assets/fonts/THSarabunNew-Bold.ttf') format('truetype');
    font-weight: 700; font-style: normal;
    font-display: block;
  }
  @font-face{
    font-family: 'THSarabunWeb';
    src: url('assets/fonts/THSarabunNew-Italic.ttf') format('truetype');
    font-weight: 400; font-style: italic;
    font-display: block;
  }
  @font-face{
    font-family: 'THSarabunWeb';
    src: url('assets/fonts/THSarabunNew-BoldItalic.ttf') format('truetype');
    font-weight: 700; font-style: italic;
    font-display: block;
  }
  body {
    margin: 0;
    background: #eef3f0;
    color: #000;
    font-family: "THSarabunWeb", "TH Sarabun New", "TH SarabunPSK", "Sarabun", Tahoma, sans-serif;
    font-size: 14pt;
    line-height: 1.35;
  }
  .sheet {
    width: auto;
    margin: 0;
    padding: 0;
    background: transparent;
  }
  /* แสดงแบ่งหน้าบนจอให้เห็นเหมือนตอนพิมพ์ */
  .page-paper {
    width: 21cm;
    min-height: 29.7cm;
    margin: 24px auto;
    padding: 2.54cm;
    background: #fff;
    box-shadow: 0 30px 70px -34px rgba(10,50,36,.4);
    overflow: visible;
    box-sizing: border-box;
    position: relative;
  }
  .page-paper + .page-paper {
    break-before: page;
    page-break-before: always;
  }
  .print-header {
    position: sticky;
    top: 0;
    z-index: 20;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    padding: 13px 28px;
    background: linear-gradient(105deg, #0b4a36 0%, #0f6b4c 62%, #8c1d52 100%);
    color: #fff;
    border-bottom: 1px solid rgba(255,255,255,.14);
    box-shadow: 0 10px 28px -14px rgba(10,45,32,.55);
    font-family: "Anuphan","Sarabun",sans-serif;
  }
  .print-header .ph-brand {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
  }
  .print-header .ph-logo {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: #fff;
    padding: 4px;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 6px 16px -6px rgba(0,0,0,.4);
  }
  .print-header .ph-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
  }
  .print-header .ph-left {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
  }
  .print-header .ph-kicker-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
  }
  .print-header .ph-kicker {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .04em;
    color: rgba(232,248,240,.85);
  }
  .print-header .ph-pill {
    display: inline-flex;
    align-items: center;
    padding: 1px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.24);
    color: #fff;
  }
  .print-header .ph-title {
    font-size: 16px;
    font-weight: 700;
    color: #fff;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .print-header .ph-dept {
    font-weight: 400;
    font-size: 13px;
    color: rgba(255,255,255,.8);
    margin-left: 6px;
  }
  .print-header .ph-hint {
    font-size: 12px;
    color: rgba(232,248,240,.72);
    line-height: 1.35;
  }
  .print-header .ph-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
  }
  .btn-back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 14px;
    border-radius: 10px;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    color: #fff;
    text-decoration: none;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.24);
    transition: background .15s, border-color .15s;
    white-space: nowrap;
  }
  .btn-back:hover {
    background: rgba(255,255,255,.2);
    border-color: rgba(255,255,255,.38);
  }
  .btn-back svg { width: 15px; height: 15px; flex-shrink: 0; }
  .btn-print {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 0;
    cursor: pointer;
    border-radius: 10px;
    padding: 10px 18px;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    color: #0b4e38;
    background: #fff;
    box-shadow: 0 8px 20px -10px rgba(0,0,0,.45);
    transition: transform .12s, box-shadow .15s, background .15s;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .btn-print:hover { background: #f2fbf6; box-shadow: 0 10px 22px -10px rgba(0,0,0,.55); }
  .btn-print:active { transform: translateY(1px); }
  .btn-print svg { width: 16px; height: 16px; fill: currentColor; flex-shrink: 0; }
  @media (max-width: 720px) {
    .print-header { flex-wrap: wrap; padding: 12px 16px; }
    .print-header .ph-hint { display: none; }
    .print-header .ph-actions { width: 100%; justify-content: flex-end; }
  }

  .top-dept { text-align: right; margin: 0 0 8px; text-justify: auto; text-align-last: right; text-indent: 0; }
  .title-wrap { margin: 0 0 12px; }
  .title-outer {
    display: block;
    width: 100%;
    box-sizing: border-box;
    border: 2.25pt solid #000;
    border-radius: 14px;
    padding: 3px;
    background: transparent;
  }
  .title {
    display: block;
    text-align: center;
    line-height: 1.55;
    border: 0.75pt solid #000;
    border-radius: 10px;
    background: transparent;
    padding: 8px 6px 6px;
    font-family: "THSarabunWeb", "TH Sarabun New", "TH SarabunPSK", "Sarabun", Tahoma, sans-serif;
    text-justify: auto;
    text-align-last: center;
    text-indent: 0;
  }
  .title .l1, .title .l2, .title .l3 {
    font-size: 16pt;
    font-weight: 700;
    white-space: nowrap;
    letter-spacing: 0;
    line-height: 1.55;
    margin: 0;
    padding: 0;
  }
  .title .l2 .normal-weight { font-weight: 400; }
  p { margin: 0; }
  .sec { margin-top: 6px; }
  .page-break { margin-top: 0; }
  .page-start { break-before: page; page-break-before: always; }
  @media print { .page-break { margin-top: 0; } }
  .sub { margin-left: 1.2cm; }
  .sub2 { margin-left: 1.2cm; }
/* รายการ • ภายใน sub2: บรรทัด 1 = ย่อ 2 (2.4cm), บรรทัด 2-สุดท้าย = ย่อ 2 (เท่ากับบรรทัด 1) */
.sub2 > p,
.sub2 .blk > p {
  margin-left: 0;
  text-indent: 0;
}
  .blk { margin: 2px 0; }
  .indent { text-indent: 2.5em; }
  .narr { margin-left: 1.2cm; white-space: pre-wrap; }
  .narr-block { margin-left: -2.4cm; margin-top: 2px; white-space: pre-wrap; text-indent: 1.2cm; }
  .thai-distribute {
    text-align: justify;
    text-justify: inter-character;
    text-align-last: left;
    word-break: normal;
    overflow-wrap: break-word;
    line-break: strict;
  }
  .indent-first { text-indent: 1.2cm; }
  /* บรรทัด 1 = ย่อ 1 (1.2cm), บรรทัด 2-สุดท้าย = ย่อ 0 (0cm) */
  .p-indent1 {
    margin-left: -1.2cm;
    text-indent: 1.2cm;
  }
  /* บรรทัด 1 = ย่อ 2 (2.4cm), บรรทัด 2-สุดท้าย = ย่อ 0 (0cm) */
  .p-indent2 {
    margin-left: -2.4cm;
    text-indent: 2.4cm;
  }
  .sign { margin-top: 40px; text-align: center; line-height: 1.8; text-justify: auto; text-align-last: center; text-indent: 0; }
  .sign .gap { margin-top: 18px; }

  @media print {
    @page { size: A4; margin: 2.54cm; }
    .sheet { zoom: 1 !important; }
    body { background: #fff; line-height: 1.28; margin: 0; }
    .page-paper {
      width: auto;
      min-height: auto;
      margin: 0;
      padding: 0;
      box-shadow: none;
      overflow: visible;
    }
    .page-paper + .page-paper {
      break-before: page;
      page-break-before: always;
    }
    .sheet { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
    .no-print { display: none !important; }
  }
</style>
<link rel="stylesheet" href="assets/print-responsive.css?v=<?= @filemtime(__DIR__ . '/assets/print-responsive.css') ?: '1' ?>">
</head>
<body>
  <div class="no-print print-header">
    <div class="ph-brand">
      <div class="ph-logo"><img src="assets/LOGO_BMS.png" alt="<?= h(SCHOOL_NAME) ?>"></div>
      <div class="ph-left">
        <div class="ph-kicker-row">
          <span class="ph-kicker">รายงานการใช้หลักสูตรสถานศึกษา · ภาคเรียนที่ <?= $reportSem ?>/ปีการศึกษา <?= (int)$r['academic_year'] ?></span>
          <span class="ph-pill"><?= h(status_label($r['status'])) ?></span>
        </div>
        <div class="ph-title">
          <?= h(teacher_name($r)) ?>
          <span class="ph-dept"><?= h($deptFull) ?></span>
        </div>
        <div class="ph-hint">เลือก “บันทึกเป็น PDF” ในหน้าต่างพิมพ์เพื่อจัดเก็บเอกสาร</div>
      </div>
    </div>
    <div class="ph-actions">
      <a class="btn-back" href="report.php?id=<?= h(rawurlencode($id)) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
        กลับหน้ารายงาน
      </a>
      <button class="btn-print" type="button" onclick="window.print()">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 8H5a3 3 0 0 0-3 3v4h4v4h12v-4h4v-4a3 3 0 0 0-3-3Zm-3 11H8v-5h8v5Zm3-7a1 1 0 1 1 0-2 1 1 0 0 1 0 2ZM18 3H6v4h12V3Z"/></svg>
        พิมพ์ / บันทึกเป็น PDF
      </button>
    </div>
  </div>

  <div class="no-print ph-zoom" role="group" aria-label="ย่อขยายหน้ากระดาษ">
    <button type="button" class="pz-btn" data-zoom="out" aria-label="ย่อหน้ากระดาษ">−</button>
    <span class="pz-val" id="printZoomVal" aria-live="polite">100%</span>
    <button type="button" class="pz-btn" data-zoom="in" aria-label="ขยายหน้ากระดาษ">+</button>
    <button type="button" class="pz-fit" data-zoom="fit" aria-label="พอดีความกว้างจอ">พอดี</button>
  </div>

<div class="print-stage">
<div class="sheet thai-distribute">

<div class="page-paper">
  <p class="top-dept"><strong><em><?= thai_wrap($deptFull) ?></em></strong></p>

  <div class="title-wrap">
    <div class="title-outer">
      <div class="title">
        <div class="l1">รายงานการใช้หลักสูตรสถานศึกษา โรงเรียนเบญจมานุสรณ์</div>
        <div class="l2">ตามหลักหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช 2551 <span class="normal-weight">(ฉบับปรับปรุง พุทธศักราช 2560)</span></div>
        <div class="l3">ปีการศึกษา <?= (int)$r['academic_year'] ?> ภาคเรียนที่ <?= $reportSem ?></div>
      </div>
    </div>
  </div>

  <p class="sec"><strong>1. ข้อมูลพื้นฐานของครู</strong></p>
  <div class="sub">
    <p>1.1 รายวิชาและระดับชั้นที่สอน</p>
    <?php
      $rows = $isGuidance ? [] : $teachings;
    ?>
    <?php if ($rows || $activity): ?>
      <p style="margin-top:4px;"><?= thai_wrap(semester_name($reportSem)) ?>/<?= (int)$r['academic_year'] ?></p>
      <?php if ($rows): ?>
      <div class="sub2">
        <?php foreach ($rows as $a): ?>
          <div class="blk">
            <p>• รายวิชา<?= !empty($a['subject_type_name']) ? h($a['subject_type_name']) . ' ' : '' ?><?= thai_wrap($a['subject_name']) ?> รหัสวิชา <?= thai_wrap($a['subject_id']) ?> ชั้น<?= h(class_level_label((string)$a['class_level'])) ?> <?= thai_wrap($deptFull) ?> จำนวน <?= (int)$a['room_times'] ?> ห้องเรียน คิดเป็น <?= (int)$a['room_times'] * (int)$a['period_times'] ?> คาบ/สัปดาห์</p>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($activity): ?>
      <div class="sub2">
        <p style="white-space:nowrap;">• กิจกรรมพัฒนาผู้เรียน (แนะแนว / ลูกเสือ / ชุมนุม) คิดเป็น <?= (int)$activity['activity_1'] ?> คาบ/สัปดาห์ รวมทั้งสิ้น <?= (int)$activity['activity_1'] ?> คาบ/สัปดาห์</p>
        <p style="white-space:nowrap;">• กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้ คิดเป็น <?= (int)$activity['activity_2'] ?> คาบ/สัปดาห์ รวมทั้งสิ้น <?= (int)$activity['activity_2'] ?> คาบ/สัปดาห์</p>
        <p style="white-space:nowrap;">• กิจกรรมลูกเสืออาสา คิดเป็น <?= (int)$activity['activity_3'] ?> คาบ/สัปดาห์ รวมทั้งสิ้น <?= (int)$activity['activity_3'] ?> คาบ/สัปดาห์</p>
      </div>
      <?php endif; ?>
    <?php endif; ?>

    <p style="margin-top:8px;">1.2 การรับนิเทศการสอน</p>
    <div class="sub2">
      <p>• จากนักวิชาการหรือศึกษานิเทศก์ หน่วยงาน <?= thai_wrap($sup['agency'] ?? '') ?> จำนวน <?= (int)($sup['agency_times'] ?? 0) ?> ครั้ง/ภาคเรียน</p>
      <p>• จากเพื่อนครูใน<?= thai_wrap(dept_full_label($sup['buddy_dept_name'] ?? $r['dept_name'])) ?> หรือหัวหน้า<?= thai_wrap(dept_full_label($sup['coach_dept_name'] ?? $r['dept_name'])) ?> จากผู้บริหารโรงเรียนเบญจมานุสรณ์ จำนวน <?= (int)($sup['coach_buddy_times'] ?? 0) + (int)($sup['chair_times'] ?? 0) ?> ครั้ง/ภาคเรียน</p>
    </div>

    <p class="p-indent1" style="margin-top:8px;"><?= thai_wrap('1.3 ข้าพเจ้าได้ปฏิบัติการสอนในรายวิชาที่') ?><?= h($majorMatchText) ?><?= thai_wrap(' กับวิชาเอกและความถนัดของข้าพเจ้า ') ?><?= thai_wrap($deptFull) ?><?= thai_wrap(' และเข้ารับการพัฒนาตนเองอย่างต่อเนื่องในการจัดการเรียนรู้ในรูปแบบของการอบรมสัมมนา ศึกษาดูงาน การศึกษาต่อในระดับที่สูงขึ้นและจากการค้นคว้าเอกสาร ตำรา อินเตอร์เน็ต และแหล่งความรู้อื่น ๆ อย่างต่อเนื่อง จำนวน ') ?><?= (int)($seminar['training_times'] ?? 0) ?><?= thai_wrap(' ครั้ง/ภาคเรียน รวมชั่วโมงอบรม ') ?><?= h(num($seminar['training_hours'] ?? 0)) ?><?= thai_wrap(' ชั่วโมง/ภาคเรียน และขณะที่ข้าพเจ้ามีประสบการณ์ในการสอนเป็นเวลา ') ?><?= h(num(effective_experience($r))) ?><?= thai_wrap(' ปี') ?></p>
  </div>
</div>

<div class="page-paper">
  <p class="sec page-break"><strong>2. การจัดทำและการใช้หลักสูตรสถานศึกษา</strong></p>
  <div class="sub">
    <?php if (!$isGuidance): ?>
    <p class="p-indent1"><?= thai_wrap('2.1 ข้าพเจ้าได้จัดทำหน่วยการเรียนรู้ โครงสร้างรายวิชา ออกแบบกิจกรรมการเรียนรู้ สื่อ - นวัตกรรมการเรียนรู้ วิธีการวัดและประเมินผลการเรียนรู้ จัดทำแผนการจัดการเรียนรู้ในแต่ละรายวิชา และนำไปจัดการเรียนรู้แก่นักเรียนปีการศึกษา ') ?><?= (int)$r['academic_year'] ?><?= thai_wrap(' ภาคเรียนที่ ') ?><?= $reportSem ?><?= thai_wrap(' ดังนี้') ?></p>
    <div class="sub2">
      <?php foreach ($teachings as $u): ?>
        <div class="blk" style="margin:4px 0 6px;">
          <p>• รายวิชา <?= thai_wrap($u['subject_name']) ?> รหัสวิชา <?= thai_wrap($u['subject_id']) ?> ชั้น<?= h(class_level_label((string)$u['class_level'])) ?> จัดทำหน่วยการเรียนรู้ จำนวน <?= (int)$u['unit_times'] ?> หน่วยการเรียนรู้ แบ่งเป็นแผนการจัดการเรียนรู้ทั้งสิ้น <?= (int)$u['plan_times'] ?> แผน ใช้เวลารวม <?= (int)$u['total_hours'] ?> ชั่วโมง จำนวน <?= h(num($u['credits'])) ?> หน่วยกิต</p>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <p class="p-indent1" style="margin-top:<?= $isGuidance ? '2px' : '8px' ?>;"><?= thai_wrap(($isGuidance ? '2.1' : '2.2') . ' ความสำเร็จและ/หรือปัญหาของการนำไปใช้ ความสำเร็จ ได้ร่วมกับคณะครู อาจารย์ ในและนอกองค์กรพัฒนาหลักสูตรสถานศึกษาตามหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช 2551 (ฉบับปรับปรุง พุทธศักราช 2560) นโยบายรัฐบาล กระทรวงศึกษาธิการ และบริบทชุมชน จัดทำหน่วยการเรียนรู้ในการพัฒนาการเรียนรู้ที่มีประสิทธิภาพ รวมทั้งร่วมพัฒนาทักษะ และผลสัมฤทธิ์ทางการเรียนของนักเรียน เพื่อยกระดับให้สูงขึ้น จนปรากฏผลสัมฤทธิ์ ผลงาน/ได้รับรางวัลทั้งส่วนโรงเรียนและนักเรียนในปีการศึกษา ') ?><?= (int)$r['academic_year'] ?><?= thai_wrap(' ดังนี้ (ระบุอันดับที่ได้ / ชื่อรายการแข่งขันและหน่วยงานที่จัด หรือคะแนนผลสัมฤทธิ์ทางการเรียน หรือผลคะแนน O-NET ในภาพรวมเชิงเปรียบเทียบ)') ?></p>
    <div class="sub2">
      <?php $t = trim($refl['success'] ?? ''); if ($t !== ''): ?><div class="narr-block"><?= thai_nl2br($t) ?></div><?php endif; ?>
    </div>

    <p style="margin-top:6px;">ปัญหา</p>
    <div class="sub2">
      <?php $t = trim($refl['problem'] ?? ''); if ($t !== ''): ?><div class="narr-block"><?= thai_nl2br($t) ?></div><?php endif; ?>
    </div>

    <p style="margin-top:6px;"><?= $isGuidance ? '2.2' : '2.3' ?> วิธีการแก้ปัญหา</p>
    <div class="sub2">
      <?php $t = trim($refl['solution'] ?? ''); if ($t !== ''): ?><div class="narr-block"><?= thai_nl2br($t) ?></div><?php endif; ?>
    </div>
  </div>
</div>

<div class="page-paper">
  <p class="sec page-break"><strong>3. ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป</strong></p>
  <div class="sub">
    <div class="sub2">
      <?php $t = trim($refl['suggestion'] ?? ''); if ($t !== ''): ?><div class="narr-block"><?= thai_nl2br($t) ?></div><?php endif; ?>
    </div>
  </div>

  <div class="sign">
    <?php
      $isReportHead = teacher_is_dept_head((string)$r['teacher_id'])
          || teacher_is_curriculum_officer((string)$r['teacher_id']);
      $signRole = $isReportHead ? 'เจ้าหน้าที่งานหลักสูตร' : $chairLabel;
      $approver = null;
      if (!empty($r['approved_by'])) {
          $approver = one(
              'SELECT prefix, teacher_name FROM TBTeacher WHERE teacher_id = ?',
              [$r['approved_by']]
          );
      }
      if (!$approver) {
          if ($isReportHead) {
              $approver = one(
                  "SELECT t.prefix, t.teacher_name
                     FROM TBUsers u
                     JOIN TBTeacher t ON t.teacher_id = u.teacher_id
                    WHERE u.role = 'CURRICULUM_OFFICER'
                    ORDER BY u.user_id
                    LIMIT 1"
              );
          } else {
              $approver = one(
                  'SELECT t.prefix, t.teacher_name
                     FROM TBDepartment d
                     LEFT JOIN TBTeacher t ON t.teacher_id = d.dept_head_id
                    WHERE d.dept_id = ?',
                  [$r['dept_id']]
              );
          }
      }
    ?>
    <div>................................................ ผู้รายงาน</div>
    <div>( <?= thai_wrap(teacher_name($r)) ?> )</div>
    <div class="gap">................................................ ผู้รับรอง</div>
    <div><?= ($approver && trim(teacher_name($approver)) !== '') ? '( ' . h(teacher_name($approver)) . ' )' : '(........................................................)' ?></div>
    <div><?= thai_wrap($signRole) ?></div>
  </div>
</div>

</div>
</div>
<script src="assets/print-responsive.js?v=<?= @filemtime(__DIR__ . '/assets/print-responsive.js') ?: '1' ?>"></script>
</body>
</html>
