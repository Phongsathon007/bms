<?php
require_once __DIR__ . '/inc/helpers.php';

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
    http_response_code(404);
    exit('ไม่พบรายงาน');
}
if (!can_access_report($user, $r)) {
    http_response_code(403);
    exit('คุณไม่มีสิทธิ์เปิดรายงานฉบับนี้');
}

$teachings = all(
    'SELECT tt.*, s.subject_name, s.unit_times, s.plan_times, s.total_hours, s.credits,
            st.subject_type_name
       FROM TBTeaching tt
       JOIN TBSubject s            ON s.subject_id = tt.subject_id
       LEFT JOIN TBSubjectType st  ON st.subject_type_id = s.subject_type_id
      WHERE tt.report_id = ?
      ORDER BY tt.semester, s.subject_id, tt.class_level',
    [$id]
);
$activities = all('SELECT * FROM TBActivity WHERE report_id = ? ORDER BY semester', [$id]);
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

function ftxt($v, $fallback = '-') {
    $t = trim((string)$v);
    return $t === '' ? $fallback : $t;
}
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>รายงานการใช้หลักสูตรสถานศึกษา (แบบกรอก) - <?= thai_wrap(teacher_name($r)) ?></title>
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
    width: 21cm;
    min-height: 29.7cm;
    margin: 24px auto;
    padding: 2.54cm;
    background: #fff;
    box-shadow: 0 30px 70px -34px rgba(10,50,36,.4);
  }
  .print-header {
    position: sticky;
    top: 0;
    z-index: 20;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 14px 28px;
    background: rgba(255,255,255,.95);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border-bottom: 1px solid #d7e6df;
    box-shadow: 0 4px 18px -14px rgba(10,50,36,.35);
    font-family: "Anuphan","Sarabun",sans-serif;
  }
  .print-header .ph-left { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
  .print-header .ph-kicker {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: #0d674b;
  }
  .print-header .ph-title {
    font-size: 15px;
    font-weight: 600;
    color: #163a2d;
    line-height: 1.3;
  }
  .print-header .ph-hint { font-size: 12px; color: #6b7a74; line-height: 1.4; }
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
    font-weight: 600;
    color: #fff;
    background: linear-gradient(180deg,#15825f,#0d674b);
    box-shadow: 0 8px 18px -10px rgba(13,103,75,.65);
    white-space: nowrap;
    flex-shrink: 0;
  }
  .btn-print:hover { filter: brightness(1.04); }
  .btn-print:active { transform: translateY(1px); }
  .btn-print svg { width: 16px; height: 16px; fill: currentColor; flex-shrink: 0; }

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
  .page-break { break-before: page; page-break-before: always; margin-top: 0; }
  @media print { .page-break { margin-top: 0; } }
  .sub { margin-left: 1.2cm; }
  .sub2 { margin-left: 1.2cm; }
  .blk { margin: 2px 0; }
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
  .p-indent1 { margin-left: -1.2cm; text-indent: 1.2cm; }
  .p-indent2 { margin-left: -2.4cm; text-indent: 2.4cm; }
/* รายการ • ภายใน sub2: ทุกบรรทัดย่อเท่ากัน */
.sub2 > p,
.sub2 .blk > p {
  margin-left: 0;
  text-indent: 0;
}

  /* worksheet answer styles */
  .ans {
    display: inline-block;
    border-bottom: 1px dotted #555;
    padding: 0 1px;
    min-width: 1cm;
    line-height: 1.15;
    vertical-align: baseline;
    text-indent: 0;
    text-align: center;
  }
  .ans-line {
    display: inline-block;
    border-bottom: 1px dotted #555;
    min-width: 4cm;
    height: 1.1em;
    vertical-align: baseline;
  }
  .ans-box {
    display: inline-block;
    min-width: 2.2cm;
    border: 1px solid #666;
    padding: 0 8px;
    line-height: 1.3;
    vertical-align: baseline;
    text-align: center;
    background: #fcfefd;
  }
  .answer-area {
    margin: 6px 0 8px 0;
    border: 1px solid #777;
    border-radius: 4px;
    min-height: 72px;
    padding: 10px 14px;
    background: #fff;
    white-space: pre-wrap;
    text-indent: 1.2cm; /* ย่อหน้าบรรทัดแรกในกรอบ */
    margin-left: -2.4cm;
    line-height: 1.7;
    text-align: justify;
    text-justify: inter-character;
    text-align-last: left;
  }
  .answer-area.short { min-height: 44px; }
  .answer-lines {
    margin: 4px 0 6px 0;
    margin-left: -2.4cm;
  }
  .answer-lines .line {
    border-bottom: 1px dotted #666;
    min-height: 1.6em;
    margin-top: 4px;
  }
  .sign { margin-top: 40px; text-align: center; line-height: 1.8; text-justify: auto; text-align-last: center; text-indent: 0; }
  .sign .gap { margin-top: 18px; }
  .sign .sig-line {
    display: inline-block;
    min-width: 7cm;
    border-bottom: 1px dotted #555;
    padding: 0 2px;
    line-height: 1.15;
    vertical-align: baseline;
  }

  @media print {
    body { background: #fff; line-height: 1.28; }
    .sheet { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
    .no-print { display: none !important; }
  }
</style>
</head>
<body>
  <div class="no-print print-header">
    <div class="ph-left">
      <div class="ph-kicker">รายงานการใช้หลักสูตรสถานศึกษา (แบบกรอก)</div>
      <div class="ph-title"><?= thai_wrap(teacher_name($r)) ?> · ปีการศึกษา <?= (int)$r['academic_year'] ?></div>
      <div class="ph-hint">เลือก “บันทึกเป็น PDF” ในหน้าต่างพิมพ์เพื่อจัดเก็บไฟล์</div>
    </div>
    <button class="btn-print" type="button" onclick="window.print()">
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 8H5a3 3 0 0 0-3 3v4h4v4h12v-4h4v-4a3 3 0 0 0-3-3Zm-3 11H8v-5h8v5Zm3-7a1 1 0 1 1 0-2 1 1 0 0 1 0 2ZM18 3H6v4h12V3Z"/></svg>
      พิมพ์ / บันทึกเป็น PDF
    </button>
  </div>

<div class="sheet thai-distribute">

  <p class="top-dept"><strong><em>กลุ่มสาระการเรียนรู้<span class="ans"><?= thai_wrap($r['dept_name']) ?></span></em></strong></p>

  <div class="title-wrap">
    <div class="title-outer">
      <div class="title">
        <div class="l1">รายงานการใช้หลักสูตรสถานศึกษา โรงเรียนเบญจมานุสรณ์</div>
        <div class="l2">ตามหลักหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช 2551 <span class="normal-weight">(ฉบับปรับปรุง พุทธศักราช 2560)</span></div>
        <div class="l3">ประจำปีการศึกษา <span class="ans" style="min-width:2cm;"><?= (int)$r['academic_year'] ?></span></div>
      </div>
    </div>
  </div>

  <p class="sec"><strong>1. ข้อมูลพื้นฐานของครู</strong></p>
  <div class="sub">
    <p>1.1 รายวิชาและระดับชั้นที่สอน</p>
    <?php
    $actBySem = [];
    foreach ($activities as $act) {
        $actBySem[(int)$act['semester']] = $act;
    }
    ?>
    <?php foreach ([1, 2] as $sem):
      $rows = array_values(array_filter($teachings, fn($a) => (int)$a['semester'] === $sem));
      $activity = $actBySem[$sem] ?? null;
      if (!$rows && !$activity) continue;
    ?>
      <p style="margin-top:4px;"><?= thai_wrap(semester_name($sem)) ?>/<?= (int)$r['academic_year'] ?></p>
      <?php if ($rows): ?>
      <div class="sub2">
        <?php foreach ($rows as $a): ?>
          <div class="blk">
            <p>• รายวิชา<?= !empty($a['subject_type_name']) ? h($a['subject_type_name']) . ' ' : '' ?><span class="ans"><?= thai_wrap(ftxt($a['subject_name'])) ?></span> ชั้น<span class="ans"><?= h(class_level_label((string)$a['class_level'])) ?></span> กลุ่มสาระการเรียนรู้<span class="ans"><?= thai_wrap($r['dept_name']) ?></span> จำนวน <span class="ans"><?= (int)$a['room_times'] ?></span> ห้องเรียน คิดเป็น <span class="ans"><?= (int)$a['period_times'] ?></span> คาบ/สัปดาห์</p>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($activity): ?>
      <div class="sub2">
        <p style="white-space:nowrap;">• กิจกรรมพัฒนาผู้เรียน (แนะแนว / ลูกเสือ / ชุมนุม) คิดเป็น <span class="ans"><?= (int)$activity['activity_1'] ?></span> คาบ/สัปดาห์ รวมทั้งสิ้น <span class="ans"><?= (int)$activity['activity_1'] ?></span> คาบ/สัปดาห์</p>
        <p style="white-space:nowrap;">• กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้ คิดเป็น <span class="ans"><?= (int)$activity['activity_2'] ?></span> คาบ/สัปดาห์ รวมทั้งสิ้น <span class="ans"><?= (int)$activity['activity_2'] ?></span> คาบ/สัปดาห์</p>
        <p style="white-space:nowrap;">• กิจกรรมลูกเสืออาสา คิดเป็น <span class="ans"><?= (int)$activity['activity_3'] ?></span> คาบ/สัปดาห์ รวมทั้งสิ้น <span class="ans"><?= (int)$activity['activity_3'] ?></span> คาบ/สัปดาห์</p>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>

    <p style="margin-top:8px;">1.2 การรับนิเทศการสอน</p>
    <div class="sub2">
      <p>• จากนักวิชาการหรือศึกษานิเทศก์ หน่วยงาน <span class="ans" style="min-width:5cm;"><?= (($sup['agency'] ?? '') !== '') ? thai_wrap($sup['agency']) : "\xC2\xA0" ?></span> จำนวน <span class="ans"><?= (int)($sup['agency_times'] ?? 0) ?></span> ครั้ง/ปีการศึกษา</p>
      <p>• จากเพื่อนครูในกลุ่มสาระการเรียนรู้<span class="ans"><?= thai_wrap($sup['buddy_dept_name'] ?? $r['dept_name']) ?></span> หรือหัวหน้ากลุ่มสาระการเรียนรู้<span class="ans"><?= thai_wrap($sup['coach_dept_name'] ?? $r['dept_name']) ?></span> จากผู้บริหารโรงเรียนเบญจมานุสรณ์ จำนวน <span class="ans"><?= (int)($sup['coach_buddy_times'] ?? 0) + (int)($sup['chair_times'] ?? 0) ?></span> ครั้ง/ปีการศึกษา</p>
    </div>

    <p class="p-indent1" style="margin-top:8px;"><?= thai_wrap('1.3 ข้าพเจ้าได้ปฏิบัติการสอนในรายวิชาที่') ?><?= h($majorMatchText) ?><?= thai_wrap(' กับวิชาเอกและความถนัดของข้าพเจ้า กลุ่มสาระการเรียนรู้') ?><?= thai_wrap($r['dept_name']) ?><?= thai_wrap(' และเข้ารับการพัฒนาตนเองอย่างต่อเนื่องในการจัดการเรียนรู้ในรูปแบบของการอบรมสัมมนา ศึกษาดูงาน การศึกษาต่อในระดับที่สูงขึ้นและจากการค้นคว้าเอกสาร ตำรา อินเตอร์เน็ต และแหล่งความรู้อื่น ๆ อย่างต่อเนื่อง จำนวน ') ?><span class="ans"><?= (int)($seminar['training_times'] ?? 0) ?></span><?= thai_wrap(' ครั้ง/ปีการศึกษา รวมชั่วโมงอบรม ') ?><span class="ans"><?= h(num($seminar['training_hours'] ?? 0)) ?></span><?= thai_wrap(' ชั่วโมง/ปีการศึกษา และขณะที่ข้าพเจ้ามีประสบการณ์ในการสอนเป็นเวลา ') ?><span class="ans"><?= h(num(effective_experience($r))) ?></span><?= thai_wrap(' ปี') ?></p>
  </div>

  <p class="sec page-break"><strong>2. การจัดทำและการใช้หลักสูตรสถานศึกษา</strong></p>
  <div class="sub">
    <p class="p-indent1"><?= thai_wrap('2.1 ข้าพเจ้าได้จัดทำหน่วยการเรียนรู้ โครงสร้างรายวิชา ออกแบบกิจกรรมการเรียนรู้ สื่อ - นวัตกรรมการเรียนรู้ วิธีการวัดและประเมินผลการเรียนรู้ จัดทำแผนการจัดการเรียนรู้ในแต่ละรายวิชา และนำไปจัดการเรียนรู้แก่นักเรียนปีการศึกษา ') ?><span class="ans"><?= (int)$r['academic_year'] ?></span><?= thai_wrap(' ดังนี้') ?></p>
    <div class="sub2">
      <?php foreach ($teachings as $u): ?>
        <div class="blk" style="margin:4px 0 6px;">
          <p>• รายวิชา <span class="ans"><?= thai_wrap(ftxt($u['subject_name'])) ?></span> รหัสวิชา <span class="ans"><?= thai_wrap(ftxt($u['subject_id'])) ?></span> ชั้น<span class="ans"><?= h(class_level_label((string)$u['class_level'])) ?></span> จัดทำหน่วยการเรียนรู้ จำนวน <span class="ans"><?= (int)$u['unit_times'] ?></span> หน่วยการเรียนรู้ แบ่งเป็นแผนการจัดการเรียนรู้ทั้งสิ้น <span class="ans"><?= (int)$u['plan_times'] ?></span> แผน ใช้เวลารวม <span class="ans"><?= (int)$u['total_hours'] ?></span> ชั่วโมง จำนวน <span class="ans"><?= h(num($u['credits'])) ?></span> หน่วยกิต</p>
        </div>
      <?php endforeach; ?>
      <?php if (!$teachings): ?>
        <div class="answer-lines">
          <div class="line"></div>
          <div class="line"></div>
        </div>
      <?php endif; ?>
    </div>

    <p class="p-indent1" style="margin-top:8px;"><?= thai_wrap('2.2 ความสำเร็จและ/หรือปัญหาของการนำไปใช้ ความสำเร็จ ได้ร่วมกับคณะครู อาจารย์ ในและนอกองค์กรพัฒนาหลักสูตรสถานศึกษาตามหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช 2551 (ฉบับปรับปรุง พุทธศักราช 2560) นโยบายรัฐบาล กระทรวงศึกษาธิการ และบริบทชุมชน จัดทำหน่วยการเรียนรู้ในการพัฒนาการเรียนรู้ที่มีประสิทธิภาพ รวมทั้งร่วมพัฒนาทักษะ และผลสัมฤทธิ์ทางการเรียนของนักเรียน เพื่อยกระดับให้สูงขึ้น จนปรากฏผลสัมฤทธิ์ ผลงาน/ได้รับรางวัลทั้งส่วนโรงเรียนและนักเรียนในปีการศึกษา ') ?><span class="ans"><?= (int)$r['academic_year'] ?></span><?= thai_wrap(' ดังนี้ (ระบุอันดับที่ได้ / ชื่อรายการแข่งขันและหน่วยงานที่จัด หรือคะแนนผลสัมฤทธิ์ทางการเรียน หรือผลคะแนน O-NET ในภาพรวมเชิงเปรียบเทียบ)') ?></p>
    <div class="sub2">
      <?php $t = trim($refl['success'] ?? ''); ?>
      <div class="answer-area"><?= thai_wrap($t) ?></div>
    </div>

    <p style="margin-top:6px;">ปัญหา</p>
    <div class="sub2">
      <?php $t = trim($refl['problem'] ?? ''); ?>
      <div class="answer-area short"><?= thai_wrap($t) ?></div>
    </div>

    <p style="margin-top:6px;">2.3 วิธีการแก้ปัญหา</p>
    <div class="sub2">
      <?php $t = trim($refl['solution'] ?? ''); ?>
      <div class="answer-area short"><?= thai_wrap($t) ?></div>
    </div>
  </div>

  <p class="sec page-break"><strong>3. ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป</strong></p>
  <div class="sub">
    <div class="sub2">
      <?php $t = trim($refl['suggestion'] ?? ''); ?>
      <div class="answer-area"><?= thai_wrap($t) ?></div>
    </div>
  </div>

  <div class="sign">
    <div><span class="sig-line">&nbsp;</span> ผู้รายงาน</div>
    <div>( <span class="ans" style="min-width:5cm;"><?= thai_wrap(teacher_name($r)) ?></span> )</div>
    <div class="gap"><span class="sig-line">&nbsp;</span> ผู้รับรอง</div>
    <div>( <span class="ans" style="min-width:6cm;">&nbsp;</span> )</div>
    <div>ประธานกลุ่มสาระการเรียนรู้<span class="ans"><?= thai_wrap($r['dept_name']) ?></span></div>
  </div>
</div>
</body>
</html>
