<?php
require_once __DIR__ . '/inc/layout.php';

// รุ่นของไฟล์นี้ - แสดงบนหน้าจอเพื่อตรวจว่าเบราว์เซอร์ใช้ไฟล์ใหม่แล้ว
define('REPORT_BUILD', '2026-12-31.4');

$user = require_login();
$id = trim((string) ($_GET['id'] ?? ''));

$r = one(
  'SELECT r.*, t.prefix, t.gender, t.teacher_name, t.hire_date, t.eduTF, t.dept_id, d.dept_name
       FROM TBReport r
       JOIN TBTeacher t      ON t.teacher_id = r.teacher_id
       LEFT JOIN TBDepartment d ON d.dept_id = t.dept_id
      WHERE r.report_id = ?',
  [$id]
);
if (!$r) {
  error_report_not_found($id, $user);
}

$own = is_own_report($user, $r);
$isGuidance = is_guidance_dept($r['dept_id'] ?? '', $r['dept_name'] ?? '');
$roundSt = year_round_status((int) $r['academic_year']);
$roundLocked = ($r['status'] === 'DRAFT' && !$roundSt['open']);
$editable = $own && ($r['status'] === 'REVISION' || ($r['status'] === 'DRAFT' && $roundSt['open']));
$isMgr = is_manager($user);
if (!can_access_report($user, $r)) {
  error_report_denied($user);
}

$tab = $_GET['tab'] ?? '1';
if (!in_array($tab, ['1', '2', '3', '4', '5', '6'], true)) {
  $tab = '1';
}

// =====================================================================
// บันทึก / ส่งรายงาน
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $action = $_POST['action'] ?? 'save';

  if (!$editable) {
    flash($roundLocked
      ? 'ไม่สามารถแก้ไขหรือส่งรายงานได้ ' . $roundSt['reason']
      : 'รายงานนี้แก้ไขไม่ได้ (สถานะ ' . status_label($r['status']) . ')', 'err');
    redirect('report.php?id=' . rawurlencode($id) . '&tab=' . $tab);
  }

  // ---- เพิ่มวิชาใหม่เข้าฐานข้อมูล (ครูกรอกเองได้) ----
  if ($action === 'add_subject') {
    $ns = (array) ($_POST['new_subject'] ?? []);
    $code = trim((string) ($ns['code'] ?? ''));
    $name = trim((string) ($ns['name'] ?? ''));
    $deptId = trim((string) ($ns['dept_id'] ?? ''));
    $typeId = ref_id('TBSubjectType', 'subject_type_id', $ns['type_id'] ?? '');
    $credits = (float) ($ns['credits'] ?? 0);
    $unitTimes = (int) ($ns['unit_times'] ?? 0);
    $planTimes = (int) ($ns['plan_times'] ?? 0);
    $hours = (int) ($ns['hours'] ?? 0);

    if ($code === '' || $name === '' || ref_id('TBDepartment', 'dept_id', $deptId) === null || $credits <= 0) {
      flash('กรอกรหัสวิชา ชื่อวิชา กลุ่มสาระ และหน่วยกิตให้ครบก่อนบันทึกวิชาใหม่', 'err');
      redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
    }
    if ($credits > 10) {
      flash('หน่วยกิตต้องไม่เกิน 10', 'err');
      redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
    }
    if ($unitTimes < 0 || $planTimes < 0 || $hours < 0) {
      flash('จำนวนหน่วย แผน และชั่วโมงต้องไม่เป็นค่าลบ', 'err');
      redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
    }
    if ($typeId === null) {
      $typeId = scalar('SELECT subject_type_id FROM TBSubjectType ORDER BY subject_type_id LIMIT 1');
    }
    if ($typeId === null) {
      flash('ยังไม่มีประเภทวิชาในฐานข้อมูล', 'err');
      redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
    }
    $dup = one('SELECT subject_id FROM TBSubject WHERE subject_id = ?', [$code]);
    if ($dup) {
      flash("มีวิชารหัส $code อยู่ในฐานข้อมูลแล้ว เลือกจากรายการได้เลย", 'err');
      redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
    }
    q(
      'INSERT INTO TBSubject (subject_id, subject_name, subject_type_id, dept_id, unit_times, plan_times, total_hours, credits)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
      [$code, $name, $typeId, $deptId, $unitTimes, $planTimes, $hours, $credits]
    );
    flash("เพิ่มวิชา $code $name แล้ว - เลือกได้จากช่องรายวิชา");
    redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
  }

  // ---- บันทึกข้อมูล ----
  $skipped = 0;
  db()->beginTransaction();
  try {
    // 2.2 / 2.3 / 3 ข้อความสะท้อนผล (อัปเดตเฉพาะช่องที่ส่งมาในฟอร์ม)
    if (isset($_POST['refl']) && is_array($_POST['refl'])) {
      q('INSERT IGNORE INTO TBReflection (report_id) VALUES (?)', [$id]);
      foreach (['success', 'problem', 'solution', 'suggestion'] as $col) {
        if (!array_key_exists($col, $_POST['refl'])) {
          continue;
        }
        $val = trim((string) $_POST['refl'][$col]);
        q(
          "UPDATE TBReflection SET $col = ? WHERE report_id = ?",
          [$val === '' ? null : $val, $id]
        );
      }
    }

    // 1.2 การรับนิเทศ (1 รายงาน : 1 แถว)
    if (isset($_POST['sup']) && is_array($_POST['sup'])) {
      $s = $_POST['sup'];
      $agency = trim((string) ($s['agency'] ?? '')) ?: null;
      $agencyTimes = max(0, (int) ($s['agency_times'] ?? 0));
      $buddyDeptId = ref_id('TBDepartment', 'dept_id', $s['buddy_dept_id'] ?? '');
      $coachDeptId = ref_id('TBDepartment', 'dept_id', $s['coach_dept_id'] ?? '');
      // แยกจำนวนครั้ง: เพื่อนครู/หัวหน้ากลุ่มสาระ -> coach_buddy_times, ผู้บริหาร -> chair_times
      $coachBuddy = max(0, (int) ($s['coach_buddy_times'] ?? 0));
      $chairTimes = max(0, (int) ($s['chair_times'] ?? 0));

      $existing = one(
        'SELECT supervision_id FROM TBSupervision WHERE report_id = ? ORDER BY supervision_id LIMIT 1',
        [$id]
      );
      if ($existing) {
        q(
          'UPDATE TBSupervision
                      SET agency = ?, agency_times = ?, buddy_dept_id = ?, coach_dept_id = ?,
                          coach_buddy_times = ?, chair_times = ?
                    WHERE supervision_id = ?',
          [
            $agency,
            $agencyTimes,
            $buddyDeptId,
            $coachDeptId,
            $coachBuddy,
            $chairTimes,
            $existing['supervision_id']
          ]
        );
      } else {
        q(
          'INSERT INTO TBSupervision
                      (supervision_id, report_id, agency, agency_times, buddy_dept_id, coach_dept_id,
                       coach_buddy_times, chair_times)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
          [
            id_next('SV'),
            $id,
            $agency,
            $agencyTimes,
            $buddyDeptId,
            $coachDeptId,
            $coachBuddy,
            $chairTimes
          ]
        );
      }
    }

    // 1. การปฏิบัติการสอนเทียบกับวิชาเอก (ข้อมูลระดับครูใน TBTeacher)
    if ($editable && isset($_POST['eduTF']) && in_array($_POST['eduTF'], ['ตรง', 'ไม่ตรง'], true)) {
      q(
        'UPDATE TBTeacher SET eduTF = ? WHERE teacher_id = ?',
        [$_POST['eduTF'] === 'ตรง' ? 1 : 0, $r['teacher_id']]
      );
    }

    // 1.3 การพัฒนาตนเอง (1 รายงาน : 1 แถว)
    if (isset($_POST['sem']) && is_array($_POST['sem'])) {
      $tTimes = max(0, (int) ($_POST['sem']['training_times'] ?? 0));
      $tHours = max(0.0, (float) ($_POST['sem']['training_hours'] ?? 0));
      q(
        'INSERT INTO TBSeminar (report_id, training_times, training_hours) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE training_times = VALUES(training_times), training_hours = VALUES(training_hours)',
        [$id, $tTimes, $tHours]
      );
    }

    // กิจกรรมตามหลักสูตร (1 รายงาน : 1 แถวต่อภาคเรียน)
    if (isset($_POST['act']) && is_array($_POST['act'])) {
      foreach ($_POST['act'] as $semKey => $a) {
        $semester = (int) $semKey;
        if (!in_array($semester, [1, 2], true) || !is_array($a)) {
          continue;
        }
        $a1 = max(0, (int) ($a['activity_1'] ?? 0));
        $a2 = max(0, (int) ($a['activity_2'] ?? 0));
        $a3 = max(0, (int) ($a['activity_3'] ?? 0));
        q(
          'INSERT INTO TBActivity (report_id, semester, activity_1, activity_2, activity_3)
                   VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE activity_1 = VALUES(activity_1),
                                           activity_2 = VALUES(activity_2), activity_3 = VALUES(activity_3)',
          [$id, $semester, $a1, $a2, $a3]
        );
      }
    }

    // 1.1 รายการสอนแบบตารางใหม่ (teach2: สร้าง/อัปเดต TBSubject + TBTeaching ในครั้งเดียว)
    $levels = class_levels();
    $defaultTypeId = scalar('SELECT subject_type_id FROM TBSubjectType ORDER BY subject_type_id LIMIT 1');
    $teacherDeptId = $r['dept_id'] ?? scalar('SELECT dept_id FROM TBDepartment ORDER BY dept_id LIMIT 1');
    foreach (($_POST['teach2'] ?? []) as $row) {
      if (!is_array($row)) {
        continue;
      }
      $tid = trim((string) ($row['tid'] ?? ''));
      $isExisting = ctype_digit($tid);

      if (!empty($row['del'])) {
        if ($isExisting) {
          q('DELETE FROM TBTeaching WHERE teaching_id = ? AND report_id = ?', [(int) $tid, $id]);
        }
        continue;
      }

      $code = trim((string) ($row['code'] ?? ''));
      $name = trim((string) ($row['name'] ?? ''));
      $typeId = ref_id('TBSubjectType', 'subject_type_id', $row['type_id'] ?? '') ?? $defaultTypeId;
      $classLevel = trim((string) ($row['class_level'] ?? ''));
      $credits = (float) ($row['credits'] ?? 0);
      $unitTimes = max(0, (int) ($row['unit_times'] ?? 0));
      $planTimes = max(0, (int) ($row['plan_times'] ?? 0));
      $totalHours = max(0, (int) ($row['total_hours'] ?? 0));
      $rooms = max(0, (int) ($row['room_times'] ?? 0));
      $semester = (int) ($row['semester'] ?? 1);
      if (!in_array($semester, [1, 2], true)) {
        $semester = 1;
      }

      if (
        $code === '' || $name === '' || $credits <= 0 || $rooms <= 0
        || !array_key_exists($classLevel, $levels)
      ) {
        $skipped++;
        continue;
      }

      q(
        'INSERT INTO TBSubject (subject_id, subject_name, subject_type_id, dept_id, unit_times, plan_times, total_hours, credits)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE
                 subject_name = VALUES(subject_name),
                 subject_type_id = VALUES(subject_type_id),
                 unit_times = VALUES(unit_times),
                 plan_times = VALUES(plan_times),
                 total_hours = VALUES(total_hours),
                 credits = VALUES(credits)',
        [$code, $name, $typeId, $teacherDeptId, $unitTimes, $planTimes, $totalHours, $credits]
      );

      $periodsPerRoom = max(1, (int) round($credits * 2));

      if ($isExisting) {
        q(
          'UPDATE TBTeaching
                      SET subject_id = ?, semester = ?, class_level = ?, room_times = ?, period_times = ?
                    WHERE teaching_id = ? AND report_id = ?',
          [$code, $semester, $classLevel, $rooms, $periodsPerRoom, (int) $tid, $id]
        );
      } else {
        q(
          'INSERT INTO TBTeaching
                      (report_id, subject_id, semester, class_level, room_times, period_times)
                   VALUES (?, ?, ?, ?, ?, ?)',
          [$id, $code, $semester, $classLevel, $rooms, $periodsPerRoom]
        );
      }
    }

    // 1.1 รายการสอน (TBTeaching - รูปแบบเดิม)
    foreach (($_POST['teach'] ?? []) as $row) {
      if (!is_array($row)) {
        continue;
      }
      $tid = trim((string) ($row['tid'] ?? ''));
      $isExisting = ctype_digit($tid);

      if (!empty($row['del'])) {
        if ($isExisting) {
          q('DELETE FROM TBTeaching WHERE teaching_id = ? AND report_id = ?', [(int) $tid, $id]);
        }
        continue;
      }

      $subjectId = ref_id('TBSubject', 'subject_id', $row['subject_id'] ?? '');
      $semester = (int) ($row['semester'] ?? 0);
      $classLevel = trim((string) ($row['class_level'] ?? ''));
      $rooms = (int) ($row['room_times'] ?? 0);
      $periods = (int) ($row['period_times'] ?? 0);

      if (
        $subjectId === null || !in_array($semester, [1, 2], true)
        || !array_key_exists($classLevel, $levels) || $rooms <= 0 || $periods <= 0
      ) {
        $skipped++;
        continue;
      }

      if ($isExisting) {
        q(
          'UPDATE TBTeaching
                      SET subject_id = ?, semester = ?, class_level = ?, room_times = ?, period_times = ?
                    WHERE teaching_id = ? AND report_id = ?',
          [$subjectId, $semester, $classLevel, $rooms, $periods, (int) $tid, $id]
        );
      } else {
        q(
          'INSERT INTO TBTeaching
                      (report_id, subject_id, semester, class_level, room_times, period_times)
                   VALUES (?, ?, ?, ?, ?, ?)',
          [$id, $subjectId, $semester, $classLevel, $rooms, $periods]
        );
      }
    }

    db()->commit();
    $_SESSION['report_saved_at'][$id] = time();

    if ($action === 'submit') {
      if ($isGuidance) {
        $actTotal = (int) scalar(
          'SELECT COALESCE(SUM(activity_1 + activity_2 + activity_3), 0) FROM TBActivity WHERE report_id = ?',
          [$id]
        );
        if ($actTotal <= 0) {
          flash('บันทึกฉบับร่างแล้ว - กรุณากรอกคาบกิจกรรมพัฒนาผู้เรียนในส่วนที่ 2 ตอนที่ 3 อย่างน้อย 1 คาบก่อนส่งรายงาน', 'err');
          redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
        }
      } else {
        $subjects = (int) scalar('SELECT COUNT(*) FROM TBTeaching WHERE report_id = ?', [$id]);
        if ($subjects === 0) {
          flash('บันทึกฉบับร่างแล้ว - กรุณากรอกรายวิชาที่สอนในส่วนที่ 2 อย่างน้อย 1 รายวิชาก่อนส่งรายงาน', 'err');
          redirect('report.php?id=' . rawurlencode($id) . '&tab=2');
        }
      }
      q("UPDATE TBReport SET status = 'PENDING', submitted_at = NOW() WHERE report_id = ?", [$id]);
      flash('ส่งรายงานให้ประธานตรวจแล้ว');
      redirect('dashboard.php');
    }

    flash($skipped > 0
      ? "บันทึกแล้ว แต่มี $skipped แถวที่ข้อมูลไม่ครบ (ขาดวิชา/ภาคเรียน/ระดับชั้น/จำนวนห้อง/คาบ) จึงยังไม่ถูกบันทึก"
      : 'บันทึกแล้ว');
  } catch (Throwable $e) {
    db()->rollBack();
    flash('บันทึกไม่สำเร็จ ' . $e->getMessage(), 'err');
  }
  redirect('report.php?id=' . rawurlencode($id) . '&tab=' . $tab);
}

// =====================================================================
// ข้อมูลสำหรับแสดงผล
// =====================================================================
function ref_option(string $label, $id): string
{
  $label = trim($label);
  if ($label !== '' && !mb_check_encoding($label, 'UTF-8')) {
    $label = mb_convert_encoding($label, 'UTF-8', 'CP874');
  }
  $out = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  if (trim($out) === '') {
    $out = htmlspecialchars('ตัวเลือก ' . (string) $id, ENT_QUOTES, 'UTF-8');
  }
  return $out;
}

$subjectTypes = all('SELECT subject_type_id, subject_type_name FROM TBSubjectType ORDER BY subject_type_id');
$departments = all('SELECT dept_id, dept_name FROM TBDepartment ORDER BY dept_name');
$subjects = all(
  'SELECT s.subject_id, s.subject_name, s.credits, s.unit_times, s.plan_times, s.total_hours,
            s.dept_id, d.dept_name
       FROM TBSubject s
       JOIN TBDepartment d ON d.dept_id = s.dept_id
      ORDER BY s.subject_id'
);
$levels = class_levels();

$teachings = all(
  'SELECT tt.*, s.subject_name, s.subject_type_id, s.credits, s.unit_times, s.plan_times, s.total_hours,
            st.subject_type_name
       FROM TBTeaching tt
       JOIN TBSubject s            ON s.subject_id = tt.subject_id
       LEFT JOIN TBSubjectType st  ON st.subject_type_id = s.subject_type_id
      WHERE tt.report_id = ?
      ORDER BY tt.semester, tt.teaching_id, s.subject_id',
  [$id]
);
$activities = [];
foreach (all('SELECT * FROM TBActivity WHERE report_id = ?', [$id]) as $ar) {
  $activities[(int) $ar['semester']] = $ar;
}
$sup = one('SELECT * FROM TBSupervision WHERE report_id = ? ORDER BY supervision_id LIMIT 1', [$id]);
$seminar = one('SELECT * FROM TBSeminar WHERE report_id = ?', [$id]);
$refl = one('SELECT * FROM TBReflection WHERE report_id = ?', [$id]) ?? [];

$teachTotal = 0.0;
foreach ($teachings as $t) {
  $teachTotal += (float) $t['room_times'] * (float) $t['period_times'];
}

page_head('รายงานของ ' . teacher_name($r), $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">รายงานการใช้หลักสูตร · ปีการศึกษา <?= (int) $r['academic_year'] ?></span>
    <h1>รายงานของ <?= h(teacher_name($r)) ?></h1>
    <div class="page-meta">
      <?= badge($r['status']) ?>
      <?php
        $thaiMonths = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
                       'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
        $savedTs = $_SESSION['report_saved_at'][$id] ?? (!empty($r['submitted_at']) ? strtotime((string) $r['submitted_at']) : null);
        if ($savedTs):
          $savedDt = (new DateTimeImmutable('@' . $savedTs))->setTimezone(new DateTimeZone('Asia/Bangkok'));
          $savedLabel = (int) $savedDt->format('j') . ' ' . $thaiMonths[(int) $savedDt->format('n')] . ' '
                      . ((int) $savedDt->format('Y') + 543) . ' (' . $savedDt->format('H:i') . ' น.)';
      ?>
        <span class="muted" style="opacity:.65">บันทึกล่าสุด <?= h($savedLabel) ?></span>
      <?php else: ?>
        <span class="muted" style="opacity:.55">ยังไม่มีการบันทึกในรอบนี้</span>
      <?php endif; ?>
      <?php if ($r['revision_note']): ?>
        <span class="page-note">เหตุผลที่ส่งคืน <?= h($r['revision_note']) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="page-actions no-print">
    <a class="btn btn-line btn-sm" href="dashboard.php"><?= ui_icon('home') ?>หน้าหลัก</a>
    <a class="btn btn-sm" href="print.php?id=<?= h(rawurlencode($id)) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์
      / PDF</a>
  </div>
</div>

<?php if (!$editable): ?>
  <div class="flash flash-err no-print">
    <?php if ($own && $roundLocked): ?>
      ไม่สามารถแก้ไขหรือส่งรายงานปีการศึกษา <?= (int) $r['academic_year'] ?> ได้ (<?= h($roundSt['reason']) ?>) - คุณยังเปิดดูและพิมพ์ PDF ได้ตามปกติ
    <?php else: ?>
      <?= $own ? 'รายงานนี้แก้ไขไม่ได้ เพราะ' : 'คุณเปิดดูในฐานะผู้ตรวจ รายงานนี้' ?>
      สถานะ "<?= h(status_label($r['status'])) ?>"<?= $own ? ' - ถ้าต้องแก้ไข ให้ประธานกลุ่มสาระส่งคืนก่อน' : '' ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
// แถบขั้นตอน 6 ส่วน (แบบ B · Stepper)
$reportSections = [
  '1' => ['step' => 'ส่วนที่ 1', 'title' => 'ข้อมูลครูผู้สอน และการพัฒนาตนเอง'],
  '2' => ['step' => 'ส่วนที่ 2', 'title' => 'ข้อมูลรายงานการสอนตามหลักสูตรสถานศึกษา'],
  '3' => ['step' => 'ส่วนที่ 3', 'title' => 'การรับนิเทศการสอน'],
  '4' => ['step' => 'ส่วนที่ 4', 'title' => 'ข้อมูลความสำเร็จจากการใช้หลักสูตรสถานศึกษา'],
  '5' => ['step' => 'ส่วนที่ 5', 'title' => 'ปัญหาและวิธีการแก้ปัญหา'],
  '6' => ['step' => 'ส่วนที่ 6', 'title' => 'ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป'],
];
?>
<nav class="stepper no-print" aria-label="ส่วนของรายงาน">
  <ol class="stepper-rail">
    <?php foreach ($reportSections as $n => $s):
      $isOn = ($tab === (string) $n); ?>
      <li>
        <a class="step-item<?= $isOn ? ' on' : '' ?>" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=<?= $n ?>"
      <?= $isOn ? ' aria-current="page"' : '' ?>>
          <span class="bubble" aria-hidden="true"><?= $n ?></span>
          <span class="b-label">
            <span class="b-step"><?= h($s['step']) ?></span>
            <span class="b-title"><?= h($s['title']) ?></span>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ol>
</nav>
<script>
  /* จอแคบ: เลื่อนแถบขั้นตอนให้ส่วนที่เปิดอยู่ตรงกลางแถบทันที */
  (function () {
    var rail = document.querySelector('.stepper .stepper-rail');
    var on = rail && rail.querySelector('.step-item.on');
    if (!rail || !on || rail.scrollWidth <= rail.clientWidth + 1) return;
    var r = on.getBoundingClientRect();
    var rr = rail.getBoundingClientRect();
    rail.scrollLeft = Math.max(0, rail.scrollLeft + (r.left - rr.left) - (rr.width - r.width) / 2);
  })();
</script>

<form method="post" action="report.php?id=<?= h(rawurlencode($id)) ?>&amp;tab=<?= h($tab) ?>" id="rpt">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="action" id="actionField" value="save">

  <div class="tab-body">

    <?php // ============================ TAB 1/2/3 ============================ ?>
    <?php if (in_array($tab, ['1', '2', '3'], true)): ?>
      <?php if ($tab === '2'):
        $subjectTypeMap = [];
        foreach ($subjectTypes as $st) {
          $subjectTypeMap[(string) $st['subject_type_id']] = ref_option($st['subject_type_name'], $st['subject_type_id']);
        }
        $shortLevel = static function (string $lv) use ($levels): string {
          $lbl = (string) ($levels[$lv] ?? $lv);
          return (string) preg_replace('/^มัธยมศึกษาปีที่\s*/u', 'ม.', $lbl);
        };
        $teachBySem = [1 => [], 2 => []];
        foreach ($teachings as $t) {
          $sKey = ((int) ($t['semester'] ?? 1) === 2) ? 2 : 1;
          $teachBySem[$sKey][] = $t;
        }
        ?>

        <div class="p2-topbar">
          <h2 style="margin:0">ส่วนที่ 2 ข้อมูลรายงานการสอนตามหลักสูตรสถานศึกษา</h2>
          <div class="p2-sem-tabs no-print" role="tablist" aria-label="เลือกภาคเรียน">
        <?php foreach ([1, 2] as $sem): ?>
          <button type="button" class="p2-sem-tab<?= $sem === 1 ? ' is-active' : '' ?>" role="tab"
            aria-selected="<?= $sem === 1 ? 'true' : 'false' ?>" data-sem-tab="<?= $sem ?>">
            ภาคเรียนที่ <?= $sem ?>
          </button>
        <?php endforeach; ?>
          </div>
        </div>

        <div id="p2Root">
        <?php foreach ([1, 2] as $sem):
          $semRows = $teachBySem[$sem];
          $actS = $activities[$sem] ?? [];
          $actSum = (int) ($actS['activity_1'] ?? 0) + (int) ($actS['activity_2'] ?? 0) + (int) ($actS['activity_3'] ?? 0);
          $sumCredits = 0.0;
          $sumUnits = 0;
          $sumPlans = 0;
          $sumHours = 0;
          $sumRooms = 0;
          $sumPeriods = 0.0;
          foreach ($semRows as $t) {
            $sumCredits += (float) $t['credits'];
            $sumUnits += (int) $t['unit_times'];
            $sumPlans += (int) $t['plan_times'];
            $sumHours += (int) $t['total_hours'];
            $sumRooms += (int) $t['room_times'];
            $sumPeriods += (float) $t['credits'] * 2 * (int) $t['room_times'];
          }
          ?>
          <div class="part-stack p2-sem-panel" data-sem-panel="<?= $sem ?>" <?= $sem === 2 ? ' hidden' : '' ?>>
            <!-- ตอนที่ 1 -->
            <section class="part-card part-card--green" aria-labelledby="p2-part1-s<?= $sem ?>">
              <div class="part-head p2-head">
                <div class="p2-head__left">
                  <span class="part-tag"><?= $isGuidance ? 'ตอนที่ 1 - 2' : 'ตอนที่ 1' ?></span>
                  <h3 class="part-title" id="p2-part1-s<?= $sem ?>">
                    <?= $isGuidance ? 'รายวิชาที่เปิดสอนและจำนวนห้องเรียนในภาคเรียนที่ ' . $sem : 'รายวิชาที่เปิดสอนในภาคเรียนที่ ' . $sem ?>
                  </h3>
                </div>
          <?php if ($editable && !$isGuidance): ?>
            <button type="button" class="btn btn-sm p2-add-btn no-print" data-p2-add="<?= $sem ?>">+
              เพิ่มรายวิชาที่เปิดสอน</button>
          <?php endif; ?>
              </div>

              <?php if ($isGuidance): ?>
                <div class="p2-exempt-box">
                  <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                  <span>คุณสังกัด <strong><?= h($r['dept_name'] ?? 'กลุ่มงานแนะแนว') ?></strong> ระบบยกเว้นการกรอกรายวิชาในตอนที่ 1 และตอนที่ 2 สามารถกรอกข้อมูลใน <strong>ตอนที่ 3 กิจกรรมพัฒนาผู้เรียน</strong> ด้านล่างได้เลย</span>
                </div>
              <?php else: ?>
              <div class="p2-table-wrap">
                <table class="p2-table p2-table--1">
                  <thead>
                    <tr>
                      <th style="min-width:110px">รหัสวิชา <span class="req">*</span></th>
                      <th style="min-width:170px">ชื่อรายวิชา <span class="req">*</span></th>
                      <th style="min-width:105px">ประเภทวิชา <span class="req">*</span></th>
                      <th style="min-width:80px">ระดับชั้น <span class="req">*</span></th>
                      <th style="width:88px">หน่วยกิต <span class="req">*</span></th>
                      <th style="width:105px">จำนวนหน่วยการเรียนรู้ <span class="req">*</span></th>
                      <th style="width:95px">จำนวนแผนการสอน <span class="req">*</span></th>
                      <th style="width:95px">เวลารวม (ชม.) <span class="req">*</span></th>
                      <th style="width:52px">ลบ</th>
                    </tr>
                  </thead>
                  <tbody data-p2-body1>
          <?php if (!$semRows): ?>
            <tr class="p2-empty">
              <td colspan="9">ยังไม่มีรายวิชาในภาคเรียนที่ <?= $sem ?> - กดปุ่ม "+ เพิ่มรายวิชาที่เปิดสอน" ด้านบน
              </td>
            </tr>
          <?php endif; ?>
          <?php foreach ($semRows as $row):
            $k = (string) $row['teaching_id'];
            ?>
            <tr data-row-key="<?= h($k) ?>">
              <td>
                <input type="hidden" name="teach2[<?= h($k) ?>][tid]" value="<?= h($k) ?>">
                <input type="hidden" name="teach2[<?= h($k) ?>][semester]" value="<?= $sem ?>">
                <input type="hidden" name="teach2[<?= h($k) ?>][del]" value="0" data-p2="del">
                <input type="text" name="teach2[<?= h($k) ?>][code]" value="<?= h($row['subject_id']) ?>"
                  placeholder="เช่น ค21101" maxlength="20" data-p2="code" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <input type="text" name="teach2[<?= h($k) ?>][name]" value="<?= h($row['subject_name']) ?>"
                  placeholder="ชื่อรายวิชา" maxlength="150" data-p2="name" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <select name="teach2[<?= h($k) ?>][type_id]" data-p2="type_id" <?= $editable ? '' : 'disabled' ?>>
            <?php foreach ($subjectTypes as $st): ?>
              <option value="<?= h((string) $st['subject_type_id']) ?>"
              <?= (string) $st['subject_type_id'] === (string) ($row['subject_type_id'] ?? '') ? 'selected' : '' ?>><?= ref_option($st['subject_type_name'], $st['subject_type_id']) ?></option>
            <?php endforeach; ?>
                </select>
              </td>
              <td>
                <select name="teach2[<?= h($k) ?>][class_level]" data-p2="class_level"
            <?= $editable ? '' : 'disabled' ?>>
            <?php foreach ($levels as $lv => $lvLabel): ?>
              <option value="<?= h($lv) ?>"
              <?= (string) $row['class_level'] === (string) $lv ? 'selected' : '' ?>>
              <?= h($shortLevel((string) $lv)) ?></option>
            <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" class="p2-num p2-credits" min="0.5" max="10" step="0.5"
                  name="teach2[<?= h($k) ?>][credits]" value="<?= h(num($row['credits'])) ?>" data-p2="credits"
            <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[<?= h($k) ?>][unit_times]"
                  value="<?= (int) $row['unit_times'] ?>" data-p2="unit_times" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[<?= h($k) ?>][plan_times]"
                  value="<?= (int) $row['plan_times'] ?>" data-p2="plan_times" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[<?= h($k) ?>][total_hours]"
                  value="<?= (int) $row['total_hours'] ?>" data-p2="total_hours" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td class="p2-act">
            <?php if ($editable): ?>
              <button type="button" class="btn-del" data-p2-del title="ลบรายวิชานี้"
                aria-label="ลบรายวิชานี้"><?= ui_icon('trash') ?></button>
            <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
                  </tbody>
                  <tfoot>
                    <tr class="p2-tfoot">
                      <td colspan="4" class="p2-tfoot__label">รวมรายวิชาที่สอนในภาคเรียน <span class="p2-accent-g"
                        data-p2-out="count1"><?= count($semRows) ?></span> รายวิชา</td>
                      <td class="p2-tfoot__val" data-p2-out="sumCredits"><?= h(num($sumCredits)) ?></td>
                      <td class="p2-tfoot__val" data-p2-out="sumUnits"><?= (int) $sumUnits ?></td>
                      <td class="p2-tfoot__val" data-p2-out="sumPlans"><?= (int) $sumPlans ?></td>
                      <td class="p2-tfoot__val" data-p2-out="sumHours"><?= (int) $sumHours ?></td>
                      <td></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
              <?php endif; ?>
            </section>

            <!-- ตอนที่ 2 และ ตอนที่ 3 -->
            <div class="<?= $isGuidance ? 'p2-split p2-split--single' : 'p2-split' ?>">
              <?php if (!$isGuidance): ?>
              <!-- ตอนที่ 2 -->
              <section class="part-card part-card--pink" aria-labelledby="p2-part2-s<?= $sem ?>">
                <div class="part-head">
                  <span class="part-tag">ตอนที่ 2</span>
                  <h3 class="part-title" id="p2-part2-s<?= $sem ?>">จำนวนห้องเรียนและคาบรวมต่อสัปดาห์</h3>
                </div>

                <div class="p2-table-wrap">
                  <table class="p2-table p2-table--2">
                    <thead>
                      <tr>
                        <th>รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th>ประเภทวิชา</th>
                        <th>ระดับชั้น</th>
                        <th style="width:92px">จำนวนห้อง <span class="req">*</span></th>
                        <th style="width:118px">คาบรวม/สัปดาห์</th>
                      </tr>
                    </thead>
                    <tbody data-p2-body2>
          <?php if (!$semRows): ?>
            <tr class="p2-empty">
              <td colspan="6">ยังไม่มีรายวิชา</td>
            </tr>
          <?php endif; ?>
          <?php foreach ($semRows as $row):
            $k = (string) $row['teaching_id'];
            $rowPeriods = (float) $row['credits'] * 2 * (int) $row['room_times'];
            $typeLabel = $subjectTypeMap[(string) ($row['subject_type_id'] ?? '')] ?? ($row['subject_type_name'] ?? '-');
            $lvLabel = $shortLevel((string) $row['class_level']);
            ?>
            <tr data-row-key="<?= h($k) ?>">
              <td class="p2-sync-code">
            <?= h($row['subject_id']) ?: '<span class="muted">- ยังไม่ระบุรหัส -</span>' ?></td>
              <td class="p2-sync-name">
            <?= h($row['subject_name']) ?: '<span class="muted">- ยังไม่ระบุชื่อรายวิชา -</span>' ?></td>
              <td class="p2-sync-type"><?= $typeLabel ?></td>
              <td class="p2-sync-level"><?= h($lvLabel) ?></td>
              <td>
                <input type="number" class="p2-num" min="1" step="1" name="teach2[<?= h($k) ?>][room_times]"
                  value="<?= (int) $row['room_times'] ?>" data-p2="room_times" <?= $editable ? '' : 'disabled' ?>>
              </td>
              <td>
                <div class="p2-period-pill">
                  <span class="p2-period-val" data-p2="row_periods"><?= h(num($rowPeriods)) ?></span>
                  <span class="p2-period-unit">คาบ</span>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>

                <div class="p2-subbar p2-subbar--pink">
                  <span>สรุปรวม (<span data-p2-out="count2"><?= count($semRows) ?></span> รายวิชา)</span>
                  <span class="p2-subbar__right">
                    <span>จำนวนห้อง <strong class="p2-accent-p" data-p2-out="sumRooms"><?= (int) $sumRooms ?></strong>
                      ห้อง</span>
                    <span>คาบรวม <strong class="p2-accent-p" data-p2-out="sumPeriods"><?= h(num($sumPeriods)) ?></strong>
                      คาบ/สัปดาห์</span>
                  </span>
                </div>
              </section>
              <?php endif; ?>

              <!-- ตอนที่ 3 -->
              <section class="part-card part-card--green p2-act-card" aria-labelledby="p2-part3-s<?= $sem ?>">
                <div class="part-head">
                  <span class="part-tag">ตอนที่ 3</span>
                  <h3 class="part-title" id="p2-part3-s<?= $sem ?>">กิจกรรมพัฒนาผู้เรียน</h3>
                </div>

                <div class="p2-act-fields">
                  <div class="field">
                    <label class="f" for="act-<?= $sem ?>-1">กิจกรรมพัฒนาผู้เรียน (แนะแนว/ลูกเสือ-เนตรนารี/ชุมนุม) <span
                      class="req">*</span></label>
                    <div class="unit-field unit-field--green">
                      <input id="act-<?= $sem ?>-1" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_1]"
                        value="<?= (int) ($actS['activity_1'] ?? 0) ?>" data-p2-act <?= $editable ? '' : 'disabled' ?>>
                      <span class="unit-addon">คาบ/สัปดาห์</span>
                    </div>
                  </div>
                  <div class="field">
                    <label class="f" for="act-<?= $sem ?>-3">กิจกรรมลูกเสืออาสา <span class="req">*</span></label>
                    <div class="unit-field unit-field--green">
                      <input id="act-<?= $sem ?>-3" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_3]"
                        value="<?= (int) ($actS['activity_3'] ?? 0) ?>" data-p2-act <?= $editable ? '' : 'disabled' ?>>
                      <span class="unit-addon">คาบ/สัปดาห์</span>
                    </div>
                  </div>
                  <div class="field">
                    <label class="f" for="act-<?= $sem ?>-2">กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้ <span
                      class="req">*</span></label>
                    <div class="unit-field unit-field--green">
                      <input id="act-<?= $sem ?>-2" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_2]"
                        value="<?= (int) ($actS['activity_2'] ?? 0) ?>" data-p2-act <?= $editable ? '' : 'disabled' ?>>
                      <span class="unit-addon">คาบ/สัปดาห์</span>
                    </div>
                  </div>
                </div>

                <div class="p2-subbar p2-subbar--green">
                  <span>รวมกิจกรรมพัฒนาผู้เรียนที่สอนในภาคเรียน</span>
                  <strong class="p2-accent-g"><span data-p2-out="actTotal"><?= (int) $actSum ?></span> คาบ/สัปดาห์</strong>
                </div>
              </section>
            </div>

            <!-- สรุปผลการจัดทำและการใช้หลักสูตรสถานศึกษา -->
            <section class="p2-summary" aria-label="สรุปผลการจัดทำและการใช้หลักสูตรสถานศึกษา ภาคเรียนที่ <?= $sem ?>">
              <div class="p2-summary__side">
                <h3>สรุปผลการจัดทำและการใช้หลักสูตรสถานศึกษา</h3>
                <p>ภาคเรียนที่ <?= $sem ?>/ปีการศึกษา <?= (int) $r['academic_year'] ?></p>
              </div>
              <div class="p2-summary__body">
                <?php if (!$isGuidance): ?>
                <div class="p2-summary__row">
                  <span>จำนวนรายวิชาทั้งหมด</span>
                  <strong><span data-p2-out="sumAllSubjects"><?= count($semRows) ?></span> วิชา</strong>
                </div>
                <div class="p2-summary__row">
                  <span>จำนวนห้องเรียนที่สอนทั้งหมด</span>
                  <strong><span data-p2-out="sumAllRooms"><?= (int) $sumRooms ?></span> ห้อง</strong>
                </div>
                <div class="p2-summary__row">
                  <span>รวมจำนวนคาบสอนทั้งหมด</span>
                  <strong class="p2-accent-p"><span data-p2-out="sumAllPeriods"><?= h(num($sumPeriods)) ?></span>
                    คาบ/สัปดาห์</strong>
                </div>
                <?php endif; ?>
                <div class="p2-summary__row">
                  <span>รวมจำนวนคาบกิจกรรมพัฒนาผู้เรียนทั้งหมด</span>
                  <strong class="p2-accent-g"><span data-p2-out="sumAllAct"><?= (int) $actSum ?></span> คาบ/สัปดาห์</strong>
                </div>
                <div class="p2-summary__row p2-summary__row--net">
                  <span>รวมสุทธิ</span>
                  <strong class="p2-accent-p"><span data-p2-out="sumNet"><?= h(num(($isGuidance ? 0 : $sumPeriods) + $actSum)) ?></span>
                    คาบ/สัปดาห์</strong>
                </div>
              </div>
            </section>
          </div>
        <?php endforeach; ?>
        </div>

        <?php if ($editable): ?>
          <template id="tpl-p2-row1">
            <tr data-row-key="__K__">
              <td>
                <input type="hidden" name="teach2[__K__][semester]" value="__SEM__">
                <input type="hidden" name="teach2[__K__][del]" value="0" data-p2="del">
                <input type="text" name="teach2[__K__][code]" placeholder="เช่น ค21101" maxlength="20" data-p2="code">
              </td>
              <td>
                <input type="text" name="teach2[__K__][name]" placeholder="ชื่อรายวิชา" maxlength="150" data-p2="name">
              </td>
              <td>
                <select name="teach2[__K__][type_id]" data-p2="type_id">
          <?php foreach ($subjectTypes as $st): ?>
            <option value="<?= h((string) $st['subject_type_id']) ?>">
            <?= ref_option($st['subject_type_name'], $st['subject_type_id']) ?></option>
          <?php endforeach; ?>
                </select>
              </td>
              <td>
                <select name="teach2[__K__][class_level]" data-p2="class_level">
          <?php foreach ($levels as $lv => $lvLabel): ?>
            <option value="<?= h($lv) ?>"><?= h($shortLevel((string) $lv)) ?></option>
          <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" class="p2-num p2-credits" min="0.5" max="10" step="0.5" name="teach2[__K__][credits]"
                  value="1.0" data-p2="credits">
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[__K__][unit_times]" value="0"
                  data-p2="unit_times">
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[__K__][plan_times]" value="0"
                  data-p2="plan_times">
              </td>
              <td>
                <input type="number" class="p2-num" min="0" step="1" name="teach2[__K__][total_hours]" value="0"
                  data-p2="total_hours">
              </td>
              <td class="p2-act">
                <button type="button" class="btn-del" data-p2-del title="ลบรายวิชานี้"
                  aria-label="ลบรายวิชานี้"><?= ui_icon('trash') ?></button>
              </td>
            </tr>
          </template>
          <template id="tpl-p2-row2">
            <tr data-row-key="__K__">
              <td class="p2-sync-code"><span class="muted">- ยังไม่ระบุรหัส -</span></td>
              <td class="p2-sync-name"><span class="muted">- ยังไม่ระบุชื่อรายวิชา -</span></td>
              <td class="p2-sync-type">
          <?= h($subjectTypes ? ref_option($subjectTypes[0]['subject_type_name'], $subjectTypes[0]['subject_type_id']) : '-') ?>
              </td>
              <td class="p2-sync-level"><?= h($levels ? $shortLevel((string) array_key_first($levels)) : '-') ?></td>
              <td>
                <input type="number" class="p2-num" min="1" step="1" name="teach2[__K__][room_times]" value="1"
                  data-p2="room_times">
              </td>
              <td>
                <div class="p2-period-pill">
                  <span class="p2-period-val" data-p2="row_periods">2</span>
                  <span class="p2-period-unit">คาบ</span>
                </div>
              </td>
            </tr>
          </template>
        <?php endif; ?>

      <?php endif; ?>

      <?php if ($tab === '3'): ?>
        <h2 style="margin-top:0">ส่วนที่ 3 การรับนิเทศการสอน</h2>
        <div class="sup-layout">
          <div class="sup-group part-card--green">
            <div class="sup-row">
              <div class="field">
                <h2 style="font-size:.95rem;margin-top:0">ชื่อหน่วยงานภายนอก / นักวิชาการ / ศึกษานิเทศก์
                  (ถ้าไม่มีให้เว้นว่าง)</h2>
                <input id="sup-agency" type="text" name="sup[agency]" value="<?= h($sup['agency'] ?? '') ?>"
        <?= $editable ? '' : 'disabled' ?> placeholder="เช่น ศึกษานิเทศก์ สพม.">
              </div>
              <div class="field">
                <h2 style="font-size:.95rem;margin-top:0">จำนวนครั้งที่รับนิเทศจากหน่วยงานภายนอก <span
                  class="req">*</span></h2>
                <div class="unit-field unit-field--green">
                  <input id="sup-agency-times" type="number" min="0" step="1" name="sup[agency_times]"
                    value="<?= (int) ($sup['agency_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
                  <span class="unit-addon">ครั้ง/ภาคเรียน</span>
                </div>
              </div>
            </div>
          </div>

          <div class="sup-group part-card--pink">
            <div class="sup-row sup-row--3">
              <div class="field">
                <h2 style="font-size:.95rem;margin-top:0">เพื่อนครูนิเทศ (Buddy - เลือกกลุ่มสาระฯ)</h2>
                <select id="sup-buddy" name="sup[buddy_dept_id]" <?= $editable ? '' : 'disabled' ?>>
                  <option value="">-- ไม่ระบุ / ไม่มี --</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= h((string) $d['dept_id']) ?>"
          <?= (string) ($sup['buddy_dept_id'] ?? '') === (string) $d['dept_id'] ? 'selected' : '' ?>><?= h($d['dept_name']) ?></option>
        <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <h2 style="font-size:.95rem;margin-top:0">หัวหน้ากลุ่มสาระฯ ผู้นิเทศ (Coach - เลือกกลุ่มสาระฯ)</h2>
                <select id="sup-coach" name="sup[coach_dept_id]" <?= $editable ? '' : 'disabled' ?>>
                  <option value="">-- ไม่ระบุ / ไม่มี --</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= h((string) $d['dept_id']) ?>"
          <?= (string) ($sup['coach_dept_id'] ?? '') === (string) $d['dept_id'] ? 'selected' : '' ?>><?= h($d['dept_name']) ?></option>
        <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <h2 style="font-size:.95rem;margin-top:0">จำนวนครั้งจากเพื่อนครู / หัวหน้ากลุ่มฯ (Coach-Buddy) <span
                  class="req">*</span></h2>
                <div class="unit-field">
                  <input id="sup-coach-buddy-times" type="number" min="0" step="1" name="sup[coach_buddy_times]"
                    value="<?= (int) ($sup['coach_buddy_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
                  <span class="unit-addon">ครั้ง/ภาคเรียน</span>
                </div>
              </div>
            </div>
          </div>

          <div class="sup-group part-card--green">
            <div class="field">
              <h2 style="font-size:.95rem;margin-top:0">จำนวนครั้งที่รับนิเทศจากผู้บริหารสถานศึกษา <span
                class="req">*</span></h2>
              <div class="unit-field unit-field--green">
                <input id="sup-chair-times" type="number" min="0" step="1" name="sup[chair_times]"
                  value="<?= (int) ($sup['chair_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
                <span class="unit-addon">ครั้ง/ภาคเรียน</span>
              </div>
            </div>
          </div>
        </div>

      <?php endif; ?>

      <?php if ($tab === '1'): ?>
        <?php
        $hireYearTh = !empty($r['hire_date']) ? ((int) date('Y', strtotime($r['hire_date'])) + 543) : null;
        $expValue = experience_from($r['hire_date']);
        $eduTF = ((int) ($r['eduTF'] ?? 1) === 1) ? 'ตรง' : 'ไม่ตรง';
        ?>
        <h2>ส่วนที่ 1 ข้อมูลครูผู้สอน และการพัฒนาตนเอง</h2>
        <div class="part-stack">

          <section class="part-card part-card--green" aria-labelledby="part-teacher-title">
            <div class="part-head p2-head">
              <div class="p2-head__left">
                <span class="part-tag">ตอนที่ 1</span>
                <h3 class="part-title" id="part-teacher-title">ข้อมูลครูผู้สอน</h3>
              </div>
        <?php if ($own): ?>
          <a class="btn btn-line btn-sm no-print" href="profile.php">แก้ไขที่ข้อมูลส่วนตัว</a>
        <?php endif; ?>
            </div>
            <dl class="ro-info-grid">
              <div class="ro-info-item">
                <dt>รหัสครู</dt>
                <dd><?= h((string) $r['teacher_id']) ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>ชื่อ - นามสกุล</dt>
                <dd><?= h(teacher_name($r)) ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>เพศ</dt>
                <dd><?= h(trim((string) ($r['gender'] ?? '')) !== '' ? (string) $r['gender'] : '-') ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>กลุ่มสาระการเรียนรู้ / กลุ่มงานที่สังกัด</dt>
                <dd><?= h(trim((string) ($r['dept_name'] ?? '')) !== '' ? (string) $r['dept_name'] : '-') ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>ปี พ.ศ. ที่บรรจุ</dt>
                <dd><?= $hireYearTh ? 'พ.ศ. ' . $hireYearTh : '-' ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>ประสบการณ์สอน</dt>
                <dd class="ro-info-val--exp" title="คำนวณจากวันบรรจุ <?= h((string) ($r['hire_date'] ?? '')) ?>">
        <?= $expValue !== null ? h(num($expValue)) . ' ปี' : '-' ?></dd>
              </div>
              <div class="ro-info-item">
                <dt>การปฏิบัติการสอนเทียบกับวิชาเอก</dt>
                <dd><?= $eduTF === 'ตรง' ? 'ตรงกับวิชาเอกและความถนัด' : 'ไม่ตรงกับวิชาเอก' ?></dd>
              </div>
            </dl>
          </section>

          <section class="part-card part-card--pink" aria-labelledby="part-dev-title">
            <div class="part-head">
              <span class="part-tag">ตอนที่ 2</span>
              <h3 class="part-title" id="part-dev-title">ข้อมูลการอบรมพัฒนาตนเอง</h3>
            </div>
            <p class="part-lead">ข้าพเจ้าเข้ารับการพัฒนาตนเองอย่างต่อเนื่องในการจัดการเรียนรู้ในรูปแบบของการอบรมสัมมนา
              ศึกษาดูงาน การศึกษาต่อในระดับที่สูงขึ้นและจากการค้นคว้าเอกสาร ตำรา อินเทอร์เน็ต และแหล่งความรู้อื่น ๆ
              อย่างต่อเนื่อง</p>
            <div class="grid2">
              <div class="field">
                <label class="f" for="rpt-training-times">จำนวนครั้งที่เข้ารับการอบรม/พัฒนาตนเอง <span
                  class="req">*</span></label>
                <div class="unit-field">
                  <input id="rpt-training-times" type="number" min="0" step="1" name="sem[training_times]"
                    value="<?= (int) ($seminar['training_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
                  <span class="unit-addon">ครั้ง</span>
                </div>
              </div>
              <div class="field">
                <label class="f" for="rpt-training-hours">จำนวนชั่วโมงการอบรมรวม <span class="req">*</span></label>
                <div class="unit-field">
                  <input id="rpt-training-hours" type="number" min="0" step="0.01" name="sem[training_hours]"
                    value="<?= h(num($seminar['training_hours'] ?? 0)) ?>" <?= $editable ? '' : 'disabled' ?>>
                  <span class="unit-addon">ชั่วโมง</span>
                </div>
              </div>
            </div>
          </section>

        </div>

      <?php endif; /* tab guard */ ?>
    <?php endif; /* outer 1/2/3 */ ?>

    <?php // ============================ TAB 4/5/6 ============================ ?>
    <?php if (in_array($tab, ['4', '5', '6'], true)): ?>

      <?php if ($tab === '4'): ?>
        <h2 style="margin-top:0">ส่วนที่ 4 ข้อมูลความสำเร็จจากการใช้หลักสูตรสถานศึกษา</h2>
        <div class="part-stack">
          <section class="part-card part-card--green">
            <h3 class="p5-title p5-title--green">ผลความสำเร็จจากการใช้หลักสูตรสถานศึกษา <span class="req">*</span></h3>
            <div class="p4-guide">
              ความสำเร็จของการนำไปใช้ ร่วมกับคณะครู อาจารย์
              ในและนอกองค์กรพัฒนาหลักสูตรสถานศึกษาตามหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช 2551 (ฉบับปรับปรุง
              พุทธศักราช 2560) นโยบายรัฐบาล กระทรวงศึกษาธิการ และบริบทชุมชน
              จัดทำหน่วยการเรียนรู้ในการพัฒนาการเรียนรู้ที่มีประสิทธิภาพ รวมทั้งร่วมพัฒนาทักษะ
              และผลสัมฤทธิ์ทางการเรียนของนักเรียน เพื่อยกระดับให้สูงขึ้น จนปรากฏผลสัมฤทธิ์
              ผลงาน/ได้รับรางวัลทั้งส่วนโรงเรียนและนักเรียนในปีการศึกษา <?= (int) $r['academic_year'] ?> ดังนี้
              <span class="p4-guide__accent">(ระบุอันดับที่ได้ / ชื่อรายการแข่งขันและหน่วยงานที่จัด
                หรือคะแนนผลสัมฤทธิ์ทางการเรียน หรือผลคะแนน O-NET ในภาพรวมเชิงเปรียบเทียบ)</span>
            </div>
            <div class="field">
              <textarea style="min-height:220px" name="refl[success]" <?= $editable ? '' : 'disabled' ?>
                    placeholder="ระบุรายละเอียดผลความสำเร็จ ผลงาน รางวัล หรือผลสัมฤทธิ์ทางการเรียน..."><?= h($refl['success'] ?? '') ?></textarea>
            </div>
          </section>
        </div>
      <?php endif; ?>

      <?php if ($tab === '5'): ?>
        <h2 style="margin-top:0">ส่วนที่ 5 ปัญหาและวิธีการแก้ปัญหา</h2>
        <div class="part-stack">
          <section class="part-card part-card--pink">
            <h3 class="p5-title p5-title--pink">ปัญหาและอุปสรรคของการนำหลักสูตรไปใช้</h3>
            <div class="field">
              <textarea style="min-height:170px" name="refl[problem]" <?= $editable ? '' : 'disabled' ?>
                    placeholder="ระบุปัญหาและอุปสรรคของการนำหลักสูตรไปใช้ (ถ้ามี)..."><?= h($refl['problem'] ?? '') ?></textarea>
            </div>
          </section>

          <section class="part-card part-card--green">
            <h3 class="p5-title p5-title--green">แนวทางและวิธีการแก้ปัญหาที่ได้ดำเนินการ</h3>
            <div class="field">
              <textarea style="min-height:170px" name="refl[solution]" <?= $editable ? '' : 'disabled' ?>
                    placeholder="ระบุแนวทางและวิธีการแก้ปัญหาที่ได้ดำเนินการ..."><?= h($refl['solution'] ?? '') ?></textarea>
            </div>
          </section>
        </div>
      <?php endif; ?>

      <?php if ($tab === '6'): ?>
        <h2 style="margin-top:0">ส่วนที่ 6 ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษา</h2>
        <div class="part-stack">
          <section class="part-card part-card--green">
            <h3 class="p5-title p5-title--green">ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป</h3>
            <p class="p6-sub">ข้อเสนอแนะต่อกลุ่มสาระการเรียนรู้ งานพัฒนาหลักสูตร หรือสถานศึกษา
              เพื่อปรับปรุงและพัฒนาหลักสูตรในรอบถัดไป</p>
            <div class="field">
              <textarea style="min-height:260px" name="refl[suggestion]" <?= $editable ? '' : 'disabled' ?>
                    placeholder="พิมพ์รายละเอียดข้อเสนอแนะ..."><?= h($refl['suggestion'] ?? '') ?></textarea>
            </div>
          </section>
        </div>
      <?php endif; ?>

    <?php endif; /* 4/5/6 */ ?>

    <?php
    $curTabNum = (int) $tab;
    $prevTab = $curTabNum > 1 ? $curTabNum - 1 : null;
    $nextTab = $curTabNum < 6 ? $curTabNum + 1 : null;
    ?>
    <div class="tab-step-nav no-print">
      <?php if ($prevTab !== null): ?>
        <a class="btn btn-line btn-sm tab-step-nav__prev" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=<?= $prevTab ?>">
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
          <span><?= h($reportSections[(string) $prevTab]['step']) ?></span>
        </a>
      <?php else: ?>
        <span></span>
      <?php endif; ?>
      <?php if ($nextTab !== null): ?>
        <a class="btn btn-line btn-sm tab-step-nav__next" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=<?= $nextTab ?>">
          <span><?= h($reportSections[(string) $nextTab]['step']) ?></span>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>
      <?php endif; ?>
    </div>

  </div><!-- /tab-body -->

  <?php if ($editable): ?>
    <div class="form-actions no-print">
      <button class="btn btn-line" type="submit"
        onclick="document.getElementById('actionField').value='save'">บันทึกฉบับร่าง</button>
      <button class="btn" type="submit" onclick="document.getElementById('actionField').value='submit'">
    <?= ui_icon('check') ?>บันทึกและส่งรายงาน
      </button>
    </div>
  <?php endif; ?>
</form>

<?php if ($editable && $tab === '2'): ?>
  <form method="post" action="report.php?id=<?= h(rawurlencode($id)) ?>&amp;tab=2" id="addsubject">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="add_subject">
  </form>
<?php endif; ?>

<?php if ($editable): ?>
  <div id="confirmModal" class="confirm-modal" hidden>
    <div class="confirm-modal__card" role="alertdialog" aria-modal="true" aria-labelledby="confirmModalTitle"
      aria-describedby="confirmModalText">
      <span class="confirm-modal__icon" aria-hidden="true">!</span>
      <h3 id="confirmModalTitle">ยืนยันการลบข้อมูล</h3>
      <p id="confirmModalText"></p>
      <div class="confirm-modal__actions">
        <button type="button" class="btn btn-line" data-confirm-cancel>ยกเลิก</button>
        <button type="button" class="btn btn-red" data-confirm-ok>ลบเลย</button>
      </div>
    </div>
  </div>
<?php endif; ?>

<script>
  (function () {
    var seq = 0;

    function numOf(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function fmt(n) { return (Math.round(n * 10) / 10).toString(); }
    function isDel(tr) {
      var hid = tr.querySelector('input[name$="[del]"]');
      return !!(hid && hid.value === '1');
    }

    // ช่องเลือกรายวิชา: พิมพ์ในช่องเพื่อค้นหาได้ทันที (select ยังเป็นตัวเก็บค่าจริง)
    function enhanceSubject(sel) {
      if (sel.dataset.ssel || sel.disabled) return;
      sel.dataset.ssel = '1';

      var opts = [];
      Array.prototype.forEach.call(sel.options, function (o) {
        if (o.value === '') return;
        opts.push({ value: o.value, label: o.textContent.trim().replace(/\s+/g, ' ') });
      });

      var wrap = document.createElement('div');
      wrap.className = 'ssel';
      sel.parentNode.insertBefore(wrap, sel);
      wrap.appendChild(sel);

      var input = document.createElement('input');
      input.type = 'text';
      input.className = 'ssel-input';
      input.autocomplete = 'off';
      input.spellcheck = false;
      input.placeholder = 'พิมพ์รหัสหรือชื่อวิชา...';
      var list = document.createElement('ul');
      list.className = 'ssel-list';
      list.setAttribute('role', 'listbox');
      list.hidden = true;
      wrap.appendChild(input);
      wrap.appendChild(list);

      var shown = [];
      var cur = null;

      function pickedLabel() {
        var o = sel.options[sel.selectedIndex];
        return o && o.value ? o.textContent.trim().replace(/\s+/g, ' ') : '';
      }
      function resetText() { input.value = pickedLabel(); }
      function close() { list.hidden = true; }

      // ลอยเหนือการ์ด/ตาราง (position:fixed) เพื่อไม่ให้ถูก overflow ของการ์ดตัด
      function placeList() {
        if (list.hidden) return;
        var r = input.getBoundingClientRect();
        var top = r.bottom + 4;
        list.style.position = 'fixed';
        list.style.left = r.left + 'px';
        list.style.width = r.width + 'px';
        list.style.right = 'auto';
        list.style.top = top + 'px';
        list.style.maxHeight = Math.max(120, Math.min(240, window.innerHeight - top - 12)) + 'px';
      }
      window.addEventListener('scroll', placeList, true);
      window.addEventListener('resize', placeList);

      function setCur(i) {
        var els = list.querySelectorAll('.ssel-item');
        if (!els.length) { cur = null; return; }
        if (i < 0) i = els.length - 1;
        if (i >= els.length) i = 0;
        Array.prototype.forEach.call(els, function (e) {
          e.classList.remove('on');
          e.removeAttribute('aria-selected');
        });
        els[i].classList.add('on');
        els[i].setAttribute('aria-selected', 'true');
        cur = shown[i];
        if (els[i].scrollIntoView) els[i].scrollIntoView({ block: 'nearest' });
      }

      function draw() {
        var key = input.value.trim().toLowerCase();
        shown = opts.filter(function (o) {
          return key === '' || o.label.toLowerCase().indexOf(key) >= 0;
        });
        list.innerHTML = '';
        if (!shown.length) {
          var none = document.createElement('li');
          none.className = 'ssel-empty';
          none.textContent = 'ไม่พบวิชาที่ตรงกัน - เพิ่มวิชาใหม่ได้ในช่องด้านบน';
          list.appendChild(none);
          cur = null;
          list.hidden = false;
          placeList();
          return;
        }
        shown.forEach(function (o) {
          var li = document.createElement('li');
          li.className = 'ssel-item';
          li.setAttribute('role', 'option');
          li.textContent = o.label;
          li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(o); });
          li.addEventListener('mouseenter', function () {
            Array.prototype.forEach.call(list.querySelectorAll('.ssel-item'), function (e) { e.classList.remove('on'); });
            li.classList.add('on');
            cur = o;
          });
          list.appendChild(li);
        });
        list.hidden = false;
        placeList();
        var idx = -1;
        shown.forEach(function (o, i) { if (o.value === sel.value) idx = i; });
        setCur(idx >= 0 ? idx : 0);
      }

      function choose(o) {
        sel.value = o.value;
        resetText();
        close();
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }

      input.addEventListener('focus', function () { input.select(); draw(); });
      input.addEventListener('input', draw);
      input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (list.hidden) { draw(); return; }
          var i = cur ? shown.indexOf(cur) : -1;
          setCur(i + (e.key === 'ArrowDown' ? 1 : -1));
        } else if (e.key === 'Enter') {
          if (!list.hidden && cur) { e.preventDefault(); choose(cur); }
        } else if (e.key === 'Escape') {
          close();
          resetText();
        }
      });
      input.addEventListener('blur', function () {
        setTimeout(function () { close(); resetText(); }, 90);
      });

      resetText();
    }

    /* ---------- เพิ่ม / ลบ แถว ---------- */
    function addRow(tplId, target) {
      var tpl = document.getElementById(tplId);
      var table = document.querySelector('table[data-rows="' + target + '"]');
      if (!tpl || !table || !tpl.content) return null;
      var tr = tpl.content.firstElementChild.cloneNode(true);
      var k = 'new' + (++seq);
      tr.querySelectorAll('[name]').forEach(function (el) {
        el.name = el.name.replace('__K__', k);
      });
      table.querySelectorAll('tbody tr.empty-row').forEach(function (er) {
        er.parentNode.removeChild(er);
      });
      table.querySelector('tbody').appendChild(tr);
      tr.querySelectorAll('select[name$="[subject_id]"]').forEach(enhanceSubject);
      return tr;
    }

    document.querySelectorAll('[data-add]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var tr = addRow(btn.getAttribute('data-add'), btn.getAttribute('data-target'));
        if (tr) {
          var f = tr.querySelector('.ssel-input, select, input:not([type="hidden"])');
          if (f) f.focus();
        }
        recalc();
      });
    });

    /* ---------- ยืนยันการลบ / ยืนยันการส่งรายงาน ด้วย modal ---------- */
    var confirmModal = document.getElementById('confirmModal');
    var pendingDel = null;
    var pendingSubmit = false;
    var lastFocus = null;

    function rowLabel(tr) {
      var el = tr.querySelector('input[type="text"], select, input[type="date"]');
      if (!el) return 'รายการนี้';
      if (el.tagName === 'SELECT') {
        var o = el.options[el.selectedIndex];
        return (o && o.text && o.text.indexOf('-') !== 0) ? o.text.trim() : 'รายการนี้';
      }
      return el.value.trim() || 'รายการนี้';
    }

    function applyDelete(btn, tr) {
      var hid = tr.querySelector('input[name$="[del]"]');
      if (!hid || /\[new\d+\]/.test(hid.name)) {
        tr.parentNode.removeChild(tr);
        recalc();
        return;
      }
      hid.value = '1';
      tr.classList.add('row-del');
      if (!btn.dataset.origHtml) btn.dataset.origHtml = btn.innerHTML;
      btn.classList.remove('btn-del');
      btn.classList.add('btn-del--undo');
      btn.textContent = 'เลิก';
      btn.title = 'เลิกการลบ';
      btn.setAttribute('aria-label', 'เลิกการลบแถวนี้');
      recalc();
    }

    function undoDelete(btn, tr) {
      var hid = tr.querySelector('input[name$="[del]"]');
      if (!hid) return;
      hid.value = '0';
      tr.classList.remove('row-del');
      btn.classList.remove('btn-del--undo');
      btn.classList.add('btn-del');
      if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
      btn.title = 'ลบแถวนี้';
      btn.setAttribute('aria-label', 'ลบแถวนี้');
      recalc();
    }

    function openConfirm(title, isOk, okLabel, msg) {
      confirmModal.querySelector('.confirm-modal__icon').textContent = isOk ? '\u2713' : '!';
      confirmModal.querySelector('.confirm-modal__icon').classList.toggle('is-ok', isOk);
      document.getElementById('confirmModalTitle').textContent = title;
      var okBtn = confirmModal.querySelector('[data-confirm-ok]');
      okBtn.textContent = okLabel;
      okBtn.classList.toggle('btn-red', !isOk);
      document.getElementById('confirmModalText').textContent = msg;
      lastFocus = document.activeElement;
      confirmModal.hidden = false;
      okBtn.focus();
    }

    function closeConfirm() {
      if (!confirmModal) return;
      confirmModal.hidden = true;
      pendingDel = null;
      if (pendingSubmit) {
        var af = document.getElementById('actionField');
        if (af) af.value = 'save';
      }
      pendingSubmit = false;
      if (lastFocus && lastFocus.focus) lastFocus.focus();
      lastFocus = null;
    }

    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-del-row]') : null;
      if (!btn) return;
      e.preventDefault();
      var tr = btn.closest('tr');
      var hid = tr.querySelector('input[name$="[del]"]');

      if (hid && hid.value === '1') {
        undoDelete(btn, tr);
        return;
      }
      if (!confirmModal) {
        applyDelete(btn, tr);
        return;
      }

      pendingDel = { btn: btn, tr: tr };
      pendingSubmit = false;
      var isNew = !hid || /\[new\d+\]/.test(hid.name);
      var msg = 'ยืนยันลบ "' + rowLabel(tr) + '"? ' +
        (isNew ? 'แถวจะหายทันที' : 'ข้อมูลจะถูกลบจริงเมื่อกด บันทึก');
      openConfirm('ยืนยันการลบข้อมูล', false, 'ลบเลย', msg);
    });

    var rptForm = document.getElementById('rpt');
    if (rptForm && confirmModal) {
      rptForm.addEventListener('submit', function (e) {
        var af = document.getElementById('actionField');
        if (!af || af.value !== 'submit') return;
        e.preventDefault();
        pendingDel = null;
        pendingSubmit = true;
        openConfirm('ยืนยันการส่งรายงาน', true, 'ส่งรายงาน',
          'ส่งรายงานให้ประธานกลุ่มสาระตรวจ? หลังส่งจะแก้ไขไม่ได้จนกว่าจะถูกส่งคืน');
      });
    }

    if (confirmModal) {
      confirmModal.querySelector('[data-confirm-ok]').addEventListener('click', function () {
        if (pendingSubmit) {
          pendingSubmit = false;
          confirmModal.hidden = true;
          if (rptForm) rptForm.submit();
          return;
        }
        if (!pendingDel) return;
        var p = pendingDel;
        closeConfirm();
        applyDelete(p.btn, p.tr);
      });
      confirmModal.querySelector('[data-confirm-cancel]').addEventListener('click', closeConfirm);
      confirmModal.addEventListener('click', function (e) { if (e.target === confirmModal) closeConfirm(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !confirmModal.hidden) closeConfirm();
      });
    }

    /* ---------- รวมคาบอัตโนมัติระหว่างกรอก ---------- */
    function setTotal(key, v) {
      var el = document.querySelector('[data-total="' + key + '"]');
      if (el) el.textContent = fmt(v) + ' คาบ/สัปดาห์';
    }

    function recalc() {
      var tbls = document.querySelectorAll('table[data-rows^="teach"]');
      if (!tbls.length) return;
      var total = 0;
      tbls.forEach(function (tbl) {
        var sub = 0, cnt = 0;
        tbl.querySelectorAll('tbody > tr').forEach(function (tr) {
          if (tr.classList.contains('empty-row') || isDel(tr)) return;
          var r = tr.querySelector('input[name$="[room_times]"]');
          var p = tr.querySelector('input[name$="[period_times]"]');
          if (!r || !p) return;
          sub += numOf(r.value) * numOf(p.value);
          cnt++;
        });
        total += sub;
        var stat = document.querySelector('[data-term-stat="' + tbl.getAttribute('data-rows') + '"]');
        if (stat) stat.textContent = cnt + ' รายวิชา · ' + fmt(sub) + ' คาบ/สัปดาห์';
      });
      setTotal('teach-total', total);
    }

    /* ---------- คำนวณคาบ/สัปดาห์อัตโนมัติ = หน่วยกิต × 2 × จำนวนห้อง ---------- */
    function creditsOfRow(tr) {
      var sel = tr.querySelector('select[name$="[subject_id]"]');
      if (!sel || sel.selectedIndex < 0) return 0;
      var opt = sel.options[sel.selectedIndex];
      if (!opt) return 0;
      var c = parseFloat(opt.getAttribute('data-credits'));
      return isNaN(c) ? 0 : c;
    }
    function calcPeriodForRow(tr) {
      if (!tr) return;
      var room = tr.querySelector('input[name$="[room_times]"]');
      var period = tr.querySelector('input[name$="[period_times]"]');
      if (!room || !period) return;
      var cr = creditsOfRow(tr);
      var r = parseFloat(room.value);
      if (isNaN(r)) r = 0;
      var val = cr * 2 * r;
      period.value = (Math.round(val * 10) / 10);
    }
    function calcAllPeriods() {
      document.querySelectorAll('table[data-rows^="teach"] tbody > tr').forEach(function (tr) {
        if (tr.classList.contains('empty-row')) return;
        calcPeriodForRow(tr);
      });
    }

    // เมื่อเลือกวิชาหรือเปลี่ยนจำนวนห้อง ให้คำนวณใหม่
    document.addEventListener('change', function (e) {
      var t = e.target;
      if (!t) return;
      if (t.matches && (t.matches('select[name$="[subject_id]"]') || t.matches('input[name$="[room_times]"]'))) {
        var tr = t.closest('tr');
        calcPeriodForRow(tr);
        recalc();
      }
    });
    document.addEventListener('input', function (e) {
      var t = e.target;
      if (t && t.matches && t.matches('input[name$="[room_times]"]')) {
        var tr = t.closest('tr');
        calcPeriodForRow(tr);
        recalc();
      }
    });

    // ครอบฟังก์ชัน addRow เดิมเพื่อคำนวณคาบให้แถวใหม่
    var _origAddRow = (typeof addRow === 'function') ? addRow : null;

    // hook via MutationObserver: เมื่อมีแถวใหม่เพิ่ม คำนวณคาบ
    var _mo = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n && n.nodeType === 1) {
            if (n.tagName === 'TR') calcPeriodForRow(n);
            if (n.querySelectorAll) n.querySelectorAll('tr').forEach(calcPeriodForRow);
          }
        });
      });
    });
    document.querySelectorAll('table[data-rows^="teach"]').forEach(function (tbl) {
      _mo.observe(tbl.querySelector('tbody') || tbl, { childList: true, subtree: true });
    });

    document.addEventListener('input', recalc);
    document.addEventListener('change', recalc);

    document.querySelectorAll('select[name$="[subject_id]"]').forEach(enhanceSubject);
    // คำนวณคาบเริ่มต้นสำหรับแถวที่มีอยู่ (เฉพาะเมื่อยังว่าง)
    document.querySelectorAll('table[data-rows^="teach"] tbody > tr').forEach(function (tr) {
      if (tr.classList.contains('empty-row')) return;
      var p = tr.querySelector('input[name$="[period_times]"]');
      if (p && (p.value === '' || p.value === '0')) calcPeriodForRow(tr);
    });
    recalc();

    // =====================================================================
    // ส่วนที่ 2 แบบใหม่ (สลับภาคเรียนที่ 1 / 2 + ตอนที่ 1 / 2 / 3 / สรุปผล)
    // =====================================================================
    var p2Root = document.getElementById('p2Root');
    if (p2Root) {
      var p2Seq = 0;

      // สลับแท็บภาคเรียนที่ 1 / 2
      document.querySelectorAll('[data-sem-tab]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var sem = btn.getAttribute('data-sem-tab');
          document.querySelectorAll('[data-sem-tab]').forEach(function (b) {
            var on = b.getAttribute('data-sem-tab') === sem;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
          });
          p2Root.querySelectorAll('[data-sem-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-sem-panel') !== sem;
          });
        });
      });

      function initSemPanel(panel) {
        var sem = panel.getAttribute('data-sem-panel');
        var body1 = panel.querySelector('[data-p2-body1]');
        var body2 = panel.querySelector('[data-p2-body2]');
        var addBtn = panel.querySelector('[data-p2-add]');

        function setOut(name, val) {
          var el = panel.querySelector('[data-p2-out="' + name + '"]');
          if (el) el.textContent = String(val);
        }

        function syncRow(tr1) {
          var key = tr1.getAttribute('data-row-key');
          var tr2 = body2.querySelector('tr[data-row-key="' + key + '"]');
          if (!tr2) return;

          var code = (tr1.querySelector('[data-p2="code"]') || {}).value || '';
          var name = (tr1.querySelector('[data-p2="name"]') || {}).value || '';
          var typeSel = tr1.querySelector('[data-p2="type_id"]');
          var lvSel = tr1.querySelector('[data-p2="class_level"]');

          var cCell = tr2.querySelector('.p2-sync-code');
          var nCell = tr2.querySelector('.p2-sync-name');
          var tCell = tr2.querySelector('.p2-sync-type');
          var lCell = tr2.querySelector('.p2-sync-level');

          if (cCell) {
            cCell.innerHTML = code.trim() ? '' : '<span class="muted">- ยังไม่ระบุรหัส -</span>';
            if (code.trim()) cCell.textContent = code.trim();
          }
          if (nCell) {
            nCell.innerHTML = name.trim() ? '' : '<span class="muted">- ยังไม่ระบุชื่อรายวิชา -</span>';
            if (name.trim()) nCell.textContent = name.trim();
          }
          if (tCell && typeSel && typeSel.selectedIndex >= 0) {
            tCell.textContent = typeSel.options[typeSel.selectedIndex].textContent.trim();
          }
          if (lCell && lvSel && lvSel.selectedIndex >= 0) {
            lCell.textContent = lvSel.options[lvSel.selectedIndex].textContent.trim();
          }
        }

        function recalcPanel() {
          var rows1 = body1 ? Array.prototype.slice.call(body1.querySelectorAll('tr[data-row-key]')) : [];
          var activeCount = 0;
          var sumCredits = 0, sumUnits = 0, sumPlans = 0, sumHours = 0;
          var sumRooms = 0, sumPeriods = 0;

          rows1.forEach(function (tr1) {
            var delInp = tr1.querySelector('[data-p2="del"]');
            var isDeleted = !!(delInp && delInp.value === '1');
            var key = tr1.getAttribute('data-row-key');
            var tr2 = body2 ? body2.querySelector('tr[data-row-key="' + key + '"]') : null;

            if (isDeleted) {
              tr1.style.display = 'none';
              if (tr2) tr2.style.display = 'none';
              return;
            }

            activeCount++;
            var credits = numOf((tr1.querySelector('[data-p2="credits"]') || {}).value);
            var units = numOf((tr1.querySelector('[data-p2="unit_times"]') || {}).value);
            var plans = numOf((tr1.querySelector('[data-p2="plan_times"]') || {}).value);
            var hours = numOf((tr1.querySelector('[data-p2="total_hours"]') || {}).value);
            var rooms = tr2 ? numOf((tr2.querySelector('[data-p2="room_times"]') || {}).value) : 0;
            var rowPeriods = credits * 2 * rooms;

            if (tr2) {
              var pVal = tr2.querySelector('[data-p2="row_periods"]');
              if (pVal) pVal.textContent = fmt(rowPeriods);
            }

            sumCredits += credits;
            sumUnits += units;
            sumPlans += plans;
            sumHours += hours;
            sumRooms += rooms;
            sumPeriods += rowPeriods;
          });

          var emp1 = body1 ? body1.querySelector('.p2-empty') : null;
          var emp2 = body2 ? body2.querySelector('.p2-empty') : null;
          if (emp1) emp1.style.display = activeCount === 0 ? '' : 'none';
          if (emp2) emp2.style.display = activeCount === 0 ? '' : 'none';

          var actSum = 0;
          panel.querySelectorAll('[data-p2-act]').forEach(function (inp) {
            actSum += Math.max(0, numOf(inp.value));
          });

          setOut('count1', activeCount);
          setOut('count2', activeCount);
          setOut('sumCredits', fmt(sumCredits));
          setOut('sumUnits', Math.round(sumUnits));
          setOut('sumPlans', Math.round(sumPlans));
          setOut('sumHours', Math.round(sumHours));
          setOut('sumRooms', Math.round(sumRooms));
          setOut('sumPeriods', fmt(sumPeriods));
          setOut('actTotal', fmt(actSum));

          setOut('sumAllSubjects', activeCount);
          setOut('sumAllRooms', Math.round(sumRooms));
          setOut('sumAllPeriods', fmt(sumPeriods));
          setOut('sumAllAct', fmt(actSum));
          setOut('sumNet', fmt(sumPeriods + actSum));

          var badge = document.querySelector('[data-sem-badge="' + sem + '"]');
          if (badge) badge.textContent = String(activeCount);
        }

        if (addBtn) {
          addBtn.addEventListener('click', function () {
            var tpl1 = document.getElementById('tpl-p2-row1');
            var tpl2 = document.getElementById('tpl-p2-row2');
            if (!tpl1 || !tpl2) return;
            var k = 'n' + sem + '_' + (++p2Seq) + '_' + Date.now();
            var d1 = document.createElement('tbody');
            d1.innerHTML = tpl1.innerHTML.replace(/__K__/g, k).replace(/__SEM__/g, sem);
            var tr1 = d1.firstElementChild;
            var d2 = document.createElement('tbody');
            d2.innerHTML = tpl2.innerHTML.replace(/__K__/g, k);
            var tr2 = d2.firstElementChild;

            body1.appendChild(tr1);
            body2.appendChild(tr2);
            syncRow(tr1);
            recalcPanel();
            var codeInp = tr1.querySelector('[data-p2="code"]');
            if (codeInp) codeInp.focus();
          });
        }

        panel.addEventListener('click', function (e) {
          var btn = e.target.closest('[data-p2-del]');
          if (!btn) return;
          var tr1 = btn.closest('tr[data-row-key]');
          if (!tr1) return;
          var key = tr1.getAttribute('data-row-key');
          var tr2 = body2.querySelector('tr[data-row-key="' + key + '"]');
          var hasTid = !!tr1.querySelector('input[name$="[tid]"]');
          if (hasTid) {
            var delInp = tr1.querySelector('[data-p2="del"]');
            if (delInp) delInp.value = '1';
          } else {
            tr1.remove();
            if (tr2) tr2.remove();
          }
          recalcPanel();
        });

        panel.addEventListener('input', function (e) {
          var tr1 = e.target.closest('[data-p2-body1] tr[data-row-key]');
          if (tr1) syncRow(tr1);
          recalcPanel();
        });
        panel.addEventListener('change', function (e) {
          var tr1 = e.target.closest('[data-p2-body1] tr[data-row-key]');
          if (tr1) syncRow(tr1);
          recalcPanel();
        });

        recalcPanel();
      }

      p2Root.querySelectorAll('[data-sem-panel]').forEach(initSemPanel);
    }
  })();
</script>
<?php page_foot();
