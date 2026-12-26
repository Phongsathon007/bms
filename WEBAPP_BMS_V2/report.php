<?php
require_once __DIR__ . '/inc/layout.php';

// รุ่นของไฟล์นี้ - แสดงบนหน้าจอเพื่อตรวจว่าเบราว์เซอร์ใช้ไฟล์ใหม่แล้ว
define('REPORT_BUILD', '2026-12-26.4');

$user = require_login();
$id   = trim((string)($_GET['id'] ?? ''));

$r = one(
    'SELECT r.*, t.prefix, t.teacher_name, t.hire_date, t.dept_id, d.dept_name
       FROM TBReport r
       JOIN TBTeacher t      ON t.teacher_id = r.teacher_id
       LEFT JOIN TBDepartment d ON d.dept_id = t.dept_id
      WHERE r.report_id = ?',
    [$id]
);
if (!$r) {
    http_response_code(404);
    exit('ไม่พบรายงาน');
}

$own      = is_own_report($user, $r);
$editable = $own && in_array($r['status'], ['DRAFT', 'REVISION'], true);
$isMgr    = is_manager($user);
if (!can_access_report($user, $r)) {
    http_response_code(403);
    exit('คุณไม่มีสิทธิ์เปิดรายงานฉบับนี้');
}

$tab = $_GET['tab'] ?? '1';
if (!in_array($tab, ['1', '2', '3'], true)) {
    $tab = '1';
}

// =====================================================================
// บันทึก / ส่งรายงาน
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'save';

    if (!$editable) {
        flash('รายงานนี้แก้ไขไม่ได้ (สถานะ: ' . status_label($r['status']) . ')', 'err');
        redirect('report.php?id=' . rawurlencode($id) . '&tab=' . $tab);
    }

    // ---- เพิ่มวิชาใหม่เข้าฐานข้อมูล (ครูกรอกเองได้) ----
    if ($action === 'add_subject') {
        $ns        = (array)($_POST['new_subject'] ?? []);
        $code      = trim((string)($ns['code'] ?? ''));
        $name      = trim((string)($ns['name'] ?? ''));
        $deptId    = trim((string)($ns['dept_id'] ?? ''));
        $typeId    = ref_id('TBSubjectType', 'subject_type_id', $ns['type_id'] ?? '');
        $credits   = (float)($ns['credits'] ?? 0);
        $unitTimes = (int)($ns['unit_times'] ?? 0);
        $planTimes = (int)($ns['plan_times'] ?? 0);
        $hours     = (int)($ns['hours'] ?? 0);

        if ($code === '' || $name === '' || ref_id('TBDepartment', 'dept_id', $deptId) === null || $credits <= 0) {
            flash('กรอกรหัสวิชา ชื่อวิชา กลุ่มสาระ และหน่วยกิตให้ครบก่อนบันทึกวิชาใหม่', 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        if ($credits > 10) {
            flash('หน่วยกิตต้องไม่เกิน 10', 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        if ($unitTimes < 0 || $planTimes < 0 || $hours < 0) {
            flash('จำนวนหน่วย แผน และชั่วโมงต้องไม่เป็นค่าลบ', 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        if ($typeId === null) {
            $typeId = scalar('SELECT subject_type_id FROM TBSubjectType ORDER BY subject_type_id LIMIT 1');
        }
        if ($typeId === null) {
            flash('ยังไม่มีประเภทวิชาในฐานข้อมูล', 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        $dup = one('SELECT subject_id FROM TBSubject WHERE subject_id = ?', [$code]);
        if ($dup) {
            flash("มีวิชารหัส $code อยู่ในฐานข้อมูลแล้ว เลือกจากรายการได้เลย", 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        q('INSERT INTO TBSubject (subject_id, subject_name, subject_type_id, dept_id, unit_times, plan_times, total_hours, credits)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
          [$code, $name, $typeId, $deptId, $unitTimes, $planTimes, $hours, $credits]);
        flash("เพิ่มวิชา $code $name แล้ว - เลือกได้จากช่องรายวิชา");
        redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
    }

    if ($action === 'submit') {
        $subjects = (int)scalar('SELECT COUNT(*) FROM TBTeaching WHERE report_id = ?', [$id]);
        if ($subjects === 0) {
            flash('กรอกรายวิชาที่สอนในข้อ 1.1 อย่างน้อย 1 รายวิชาก่อนส่งรายงาน', 'err');
            redirect('report.php?id=' . rawurlencode($id) . '&tab=1');
        }
        q("UPDATE TBReport SET status = 'PENDING', submitted_at = NOW() WHERE report_id = ?", [$id]);
        flash('ส่งรายงานให้ประธานกลุ่มสาระตรวจแล้ว');
        redirect('dashboard.php');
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
                $val = trim((string)$_POST['refl'][$col]);
                q("UPDATE TBReflection SET $col = ? WHERE report_id = ?",
                  [$val === '' ? null : $val, $id]);
            }
        }

        // 1.2 การรับนิเทศ (1 รายงาน : 1 แถว)
        if (isset($_POST['sup']) && is_array($_POST['sup'])) {
            $s = $_POST['sup'];
            $agency        = trim((string)($s['agency'] ?? '')) ?: null;
            $agencyTimes   = max(0, (int)($s['agency_times'] ?? 0));
            $buddyDeptId   = ref_id('TBDepartment', 'dept_id', $s['buddy_dept_id'] ?? '');
            $coachDeptId   = ref_id('TBDepartment', 'dept_id', $s['coach_dept_id'] ?? '');
            // แยกจำนวนครั้ง: เพื่อนครู/หัวหน้ากลุ่มสาระ -> coach_buddy_times, ผู้บริหาร -> chair_times
            $coachBuddy    = max(0, (int)($s['coach_buddy_times'] ?? 0));
            $chairTimes    = max(0, (int)($s['chair_times'] ?? 0));

            $existing = one(
                'SELECT supervision_id FROM TBSupervision WHERE report_id = ? ORDER BY supervision_id LIMIT 1',
                [$id]
            );
            if ($existing) {
                q('UPDATE TBSupervision
                      SET agency = ?, agency_times = ?, buddy_dept_id = ?, coach_dept_id = ?,
                          coach_buddy_times = ?, chair_times = ?
                    WHERE supervision_id = ?',
                  [$agency, $agencyTimes, $buddyDeptId, $coachDeptId, $coachBuddy, $chairTimes,
                   $existing['supervision_id']]);
            } else {
                q('INSERT INTO TBSupervision
                      (supervision_id, report_id, agency, agency_times, buddy_dept_id, coach_dept_id,
                       coach_buddy_times, chair_times)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                  [id_next('SV'), $id, $agency, $agencyTimes, $buddyDeptId, $coachDeptId,
                   $coachBuddy, $chairTimes]);
            }
        }

        // 1.3 การพัฒนาตนเอง (1 รายงาน : 1 แถว)
        if (isset($_POST['sem']) && is_array($_POST['sem'])) {
            $tTimes = max(0, (int)($_POST['sem']['training_times'] ?? 0));
            $tHours = max(0.0, (float)($_POST['sem']['training_hours'] ?? 0));
            q('INSERT INTO TBSeminar (report_id, training_times, training_hours) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE training_times = VALUES(training_times), training_hours = VALUES(training_hours)',
              [$id, $tTimes, $tHours]);
        }

        // กิจกรรมตามหลักสูตร (1 รายงาน : 1 แถวต่อภาคเรียน)
        if (isset($_POST['act']) && is_array($_POST['act'])) {
            foreach ($_POST['act'] as $semKey => $a) {
                $semester = (int)$semKey;
                if (!in_array($semester, [1, 2], true) || !is_array($a)) {
                    continue;
                }
                $a1 = max(0, (int)($a['activity_1'] ?? 0));
                $a2 = max(0, (int)($a['activity_2'] ?? 0));
                $a3 = max(0, (int)($a['activity_3'] ?? 0));
                q('INSERT INTO TBActivity (report_id, semester, activity_1, activity_2, activity_3)
                   VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE activity_1 = VALUES(activity_1),
                                           activity_2 = VALUES(activity_2), activity_3 = VALUES(activity_3)',
                  [$id, $semester, $a1, $a2, $a3]);
            }
        }

        // 1.1 รายการสอน (TBTeaching)
        $levels = class_levels();
        foreach (($_POST['teach'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $tid        = trim((string)($row['tid'] ?? ''));
            $isExisting = ctype_digit($tid);

            if (!empty($row['del'])) {
                if ($isExisting) {
                    q('DELETE FROM TBTeaching WHERE teaching_id = ? AND report_id = ?', [(int)$tid, $id]);
                }
                continue;
            }

            $subjectId  = ref_id('TBSubject', 'subject_id', $row['subject_id'] ?? '');
            $semester   = (int)($row['semester'] ?? 0);
            $classLevel = trim((string)($row['class_level'] ?? ''));
            $rooms      = (int)($row['room_times'] ?? 0);
            $periods    = (int)($row['period_times'] ?? 0);

            if ($subjectId === null || !in_array($semester, [1, 2], true)
                || !array_key_exists($classLevel, $levels) || $rooms <= 0 || $periods <= 0) {
                $skipped++;
                continue;
            }

            if ($isExisting) {
                q('UPDATE TBTeaching
                      SET subject_id = ?, semester = ?, class_level = ?, room_times = ?, period_times = ?
                    WHERE teaching_id = ? AND report_id = ?',
                  [$subjectId, $semester, $classLevel, $rooms, $periods, (int)$tid, $id]);
            } else {
                q('INSERT INTO TBTeaching
                      (report_id, subject_id, semester, class_level, room_times, period_times)
                   VALUES (?, ?, ?, ?, ?, ?)',
                  [$id, $subjectId, $semester, $classLevel, $rooms, $periods]);
            }
        }

        db()->commit();
        flash($skipped > 0
            ? "บันทึกแล้ว แต่มี $skipped แถวที่ข้อมูลไม่ครบ (ขาดวิชา/ภาคเรียน/ระดับชั้น/จำนวนห้อง/คาบ) จึงยังไม่ถูกบันทึก"
            : 'บันทึกแล้ว');
    } catch (Throwable $e) {
        db()->rollBack();
        flash('บันทึกไม่สำเร็จ: ' . $e->getMessage(), 'err');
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
        $out = htmlspecialchars('ตัวเลือก ' . (string)$id, ENT_QUOTES, 'UTF-8');
    }
    return $out;
}

$subjectTypes = all('SELECT subject_type_id, subject_type_name FROM TBSubjectType ORDER BY subject_type_id');
$departments  = all('SELECT dept_id, dept_name FROM TBDepartment ORDER BY dept_name');
$subjects     = all(
    'SELECT s.subject_id, s.subject_name, s.credits, s.unit_times, s.plan_times, s.total_hours,
            s.dept_id, d.dept_name
       FROM TBSubject s
       JOIN TBDepartment d ON d.dept_id = s.dept_id
      ORDER BY s.subject_id'
);
$levels = class_levels();

$teachings = all(
    'SELECT tt.*, s.subject_name, s.credits, s.unit_times, s.plan_times, s.total_hours,
            st.subject_type_name
       FROM TBTeaching tt
       JOIN TBSubject s            ON s.subject_id = tt.subject_id
       LEFT JOIN TBSubjectType st  ON st.subject_type_id = s.subject_type_id
      WHERE tt.report_id = ?
      ORDER BY tt.semester, s.subject_id, tt.class_level',
    [$id]
);
$activities = [];
foreach (all('SELECT * FROM TBActivity WHERE report_id = ?', [$id]) as $ar) {
    $activities[(int)$ar['semester']] = $ar;
}
$sup      = one('SELECT * FROM TBSupervision WHERE report_id = ? ORDER BY supervision_id LIMIT 1', [$id]);
$seminar  = one('SELECT * FROM TBSeminar WHERE report_id = ?', [$id]);
$refl     = one('SELECT * FROM TBReflection WHERE report_id = ?', [$id]) ?? [];

$teachTotal = 0.0;
foreach ($teachings as $t) {
    $teachTotal += (float)$t['room_times'] * (float)$t['period_times'];
}

page_head('รายงานของ ' . teacher_name($r), $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">รายงานการใช้หลักสูตร · ปีการศึกษา <?= (int)$r['academic_year'] ?></span>
    <h1>รายงานของ <?= h(teacher_name($r)) ?></h1>
    <div class="page-meta">
      <?= badge($r['status']) ?>
      <span class="muted"><?= h($r['dept_name'] ?? '-') ?></span>
      <span class="muted" style="opacity:.55">ไฟล์รุ่น <?= REPORT_BUILD ?></span>
      <?php if ($r['revision_note']): ?>
        <span class="page-note">เหตุผลที่ส่งคืน: <?= h($r['revision_note']) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="page-actions no-print">
    <a class="btn btn-line btn-sm" href="dashboard.php"><?= ui_icon('home') ?>หน้าหลัก</a>
    <a class="btn btn-sm" href="print.php?id=<?= h(rawurlencode($id)) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์ / PDF</a>
  </div>
</div>

<?php if (!$editable): ?>
  <div class="flash flash-err no-print">
    <?= $own ? 'รายงานนี้แก้ไขไม่ได้ เพราะ' : 'คุณเปิดดูในฐานะผู้ตรวจ รายงานนี้' ?>
    สถานะ "<?= h(status_label($r['status'])) ?>"<?= $own ? ' - ถ้าต้องแก้ไข ให้ประธานกลุ่มสาระส่งคืนก่อน' : '' ?>
  </div>
<?php endif; ?>

<nav class="tabs no-print" aria-label="ส่วนของรายงาน">
  <a class="<?= $tab === '1' ? 'on' : '' ?>" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=1"<?= $tab === '1' ? ' aria-current="page"' : '' ?>>1. ข้อมูลพื้นฐานของครู</a>
  <a class="<?= $tab === '2' ? 'on' : '' ?>" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=2"<?= $tab === '2' ? ' aria-current="page"' : '' ?>>2. การจัดทำหลักสูตร</a>
  <a class="<?= $tab === '3' ? 'on' : '' ?>" href="?id=<?= h(rawurlencode($id)) ?>&amp;tab=3"<?= $tab === '3' ? ' aria-current="page"' : '' ?>>3. ข้อเสนอแนะ</a>
</nav>

<form method="post" action="report.php?id=<?= h(rawurlencode($id)) ?>&amp;tab=<?= h($tab) ?>" id="rpt">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="action" id="actionField" value="save">

<div class="tab-body">

<?php // ============================ TAB 1 ============================ ?>
<?php if ($tab === '1'): ?>

  <h2 style="margin-top:0">1.1 รายวิชาและระดับชั้นที่สอน</h2>

  <?php if ($editable): ?>
  <details class="addsub no-print">
    <summary>ไม่พบวิชาที่สอนในรายการ? เพิ่มวิชาใหม่ได้ที่นี่</summary>
    <div class="addsub-fields">
      <div class="field">
        <label class="f">รหัสวิชา <span class="req">*</span></label>
        <input type="text" form="addsubject" name="new_subject[code]" placeholder="เช่น ค 21102" maxlength="20" required>
      </div>
      <div class="field">
        <label class="f">ชื่อวิชา <span class="req">*</span></label>
        <input type="text" form="addsubject" name="new_subject[name]" placeholder="เช่น คณิตศาสตร์ 2" maxlength="150" required>
      </div>
      <div class="field">
        <label class="f">กลุ่มสาระการเรียนรู้ <span class="req">*</span></label>
        <select form="addsubject" name="new_subject[dept_id]" required>
          <option value="">- เลือกกลุ่มสาระ -</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)$d['dept_id'] === (string)($r['dept_id'] ?? '') ? 'selected' : '' ?>>
              <?= h($d['dept_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f">ประเภทวิชา</label>
        <select form="addsubject" name="new_subject[type_id]">
          <?php foreach ($subjectTypes as $st): ?>
            <option value="<?= h((string)$st['subject_type_id']) ?>"><?= ref_option($st['subject_type_name'], $st['subject_type_id']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f">หน่วยกิต <span class="req">*</span></label>
        <input type="number" form="addsubject" name="new_subject[credits]" min="0.5" max="10" step="0.5" placeholder="เช่น 1.5" required>
      </div>
      <div class="field">
        <label class="f">หน่วยการเรียนรู้ (หน่วย)</label>
        <input type="number" form="addsubject" name="new_subject[unit_times]" min="0" step="1" value="0">
      </div>
      <div class="field">
        <label class="f">แผนการจัดการเรียนรู้ (แผน)</label>
        <input type="number" form="addsubject" name="new_subject[plan_times]" min="0" step="1" value="0">
      </div>
      <div class="field">
        <label class="f">ชั่วโมงรวม</label>
        <input type="number" form="addsubject" name="new_subject[hours]" min="0" step="1" placeholder="เช่น 60">
      </div>
    </div>
    <button class="btn btn-sm" type="submit" form="addsubject">บันทึกวิชาใหม่</button>
  </details>

  <?php endif; ?>

  <?php foreach ([1, 2] as $sem):
    $semRows = array_values(array_filter($teachings, fn($row) => (int)$row['semester'] === $sem));
    $semTotal = 0.0;
    foreach ($semRows as $sr) {
        $semTotal += (float)$sr['room_times'] * (float)$sr['period_times'];
    }
  ?>
  <section class="teach-term teach-term--table" aria-labelledby="teach-term-<?= $sem ?>">
    <div class="teach-term__head">
      <h3 class="teach-term__title" id="teach-term-<?= $sem ?>">ภาคเรียนที่ <?= $sem ?></h3>
      <div class="teach-term__meta">
        <span class="teach-term__stat" data-term-stat="teach-<?= $sem ?>"><?= count($semRows) ?> รายวิชา · <?= h(num($semTotal)) ?> คาบ/สัปดาห์</span>
        <?php if ($editable): ?>
        <button type="button" class="btn-term-add no-print" data-add="tpl-teach-<?= $sem ?>" data-target="teach-<?= $sem ?>">
          <span class="btn-term-add__plus">+</span> เพิ่มรายวิชา
        </button>
        <?php endif; ?>
      </div>
    </div>
    <div class="teach-term__table">
    <table data-rows="teach-<?= $sem ?>">
      <thead>
        <tr>
          <th style="width:44%">รายวิชา</th>
          <th style="width:24%">ระดับชั้น</th>
          <th style="width:12%">จำนวนห้อง</th>
          <th style="width:12%">คาบ/สัปดาห์</th>
          <th style="width:8%"></th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$semRows): ?>
        <tr class="empty-row"><td colspan="5">ยังไม่มีรายวิชาในภาคเรียนที่ <?= $sem ?> - กดปุ่ม + เพิ่มรายวิชา ด้านบน</td></tr>
      <?php endif; ?>
      <?php foreach ($semRows as $row): $k = (string)$row['teaching_id']; ?>
        <tr>
          <td>
            <input type="hidden" name="teach[<?= h($k) ?>][tid]" value="<?= h($k) ?>">
            <input type="hidden" name="teach[<?= h($k) ?>][semester]" value="<?= $sem ?>">
            <select name="teach[<?= h($k) ?>][subject_id]" <?= $editable ? '' : 'disabled' ?>>
              <option value="">- เลือกวิชา -</option>
              <?php foreach ($subjects as $s): ?>
                <option value="<?= h((string)$s['subject_id']) ?>" data-credits="<?= h(num($s['credits'])) ?>"
                  <?= (string)$s['subject_id'] === (string)$row['subject_id'] ? 'selected' : '' ?>>
                  <?= h($s['subject_id'] . ' ' . $s['subject_name'] . ' (' . $s['dept_name'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </td>
          <td>
            <select name="teach[<?= h($k) ?>][class_level]" <?= $editable ? '' : 'disabled' ?>>
              <?php foreach ($levels as $lv => $lvLabel): ?>
                <option value="<?= h($lv) ?>" <?= (string)$row['class_level'] === (string)$lv ? 'selected' : '' ?>><?= h($lvLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td><input type="number" min="1" step="1" name="teach[<?= h($k) ?>][room_times]"
                     value="<?= (int)$row['room_times'] ?>" <?= $editable ? '' : 'disabled' ?>></td>
          <td><input type="number" min="1" step="1" name="teach[<?= h($k) ?>][period_times]"
                     value="<?= (int)$row['period_times'] ?>" <?= $editable ? '' : 'disabled' ?>></td>
          <td><?php if ($editable): ?>
            <input type="hidden" name="teach[<?= h($k) ?>][del]" value="0">
            <button type="button" class="btn-del" data-del-row title="ลบแถวนี้" aria-label="ลบแถวนี้"><?= ui_icon('trash') ?></button>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <?php endforeach; ?>

  <?php if ($editable): ?>
  <?php foreach ([1, 2] as $sem): ?>
  <template id="tpl-teach-<?= $sem ?>">
    <tr>
      <td>
        <input type="hidden" name="teach[__K__][del]" value="0">
        <input type="hidden" name="teach[__K__][semester]" value="<?= $sem ?>">
        <select name="teach[__K__][subject_id]">
          <option value="">- เลือกวิชา -</option>
          <?php foreach ($subjects as $s): ?>
            <option value="<?= h((string)$s['subject_id']) ?>" data-credits="<?= h(num($s['credits'])) ?>"><?= h($s['subject_id'] . ' ' . $s['subject_name'] . ' (' . $s['dept_name'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </td>
      <td>
        <select name="teach[__K__][class_level]">
          <?php foreach ($levels as $lv => $lvLabel): ?>
            <option value="<?= h($lv) ?>"><?= h($lvLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </td>
      <td><input type="number" min="1" step="1" name="teach[__K__][room_times]"></td>
      <td><input type="number" min="1" step="1" name="teach[__K__][period_times]"></td>
      <td><button type="button" class="btn-del" data-del-row title="ลบแถวนี้" aria-label="ลบแถวนี้"><?= ui_icon('trash') ?></button></td>
    </tr>
  </template>
  <?php endforeach; ?>
  <?php endif; ?>

  <div class="total-row">
    <span>รวมคาบสอนรายวิชา (จำนวนห้อง × คาบ/สัปดาห์)</span>
    <span data-total="teach-total"><?= h(num($teachTotal)) ?> คาบ/สัปดาห์</span>
  </div>

  <h2>กิจกรรมตามหลักสูตร</h2>
  <?php foreach ([1, 2] as $sem): $ar = $activities[$sem] ?? null; ?>
  <section class="teach-term" aria-labelledby="act-term-<?= $sem ?>">
    <div class="teach-term__head">
      <h3 class="teach-term__title" id="act-term-<?= $sem ?>">ภาคเรียนที่ <?= $sem ?></h3>
    </div>
    <div class="teach-term__body">
    <div class="grid2 act-grid">
      <div class="field">
        <label class="f" for="act-<?= $sem ?>-1">กิจกรรมพัฒนาผู้เรียน (แนะแนว / ลูกเสือ / ชุมนุม) - จำนวนครั้ง</label>
        <input id="act-<?= $sem ?>-1" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_1]" value="<?= (int)($ar['activity_1'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
      </div>
      <div class="field">
        <label class="f" for="act-<?= $sem ?>-2">กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้ - จำนวนครั้ง</label>
        <input id="act-<?= $sem ?>-2" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_2]" value="<?= (int)($ar['activity_2'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
      </div>
      <div class="field">
        <label class="f" for="act-<?= $sem ?>-3">กิจกรรมลูกเสืออาสา - จำนวนครั้ง</label>
        <input id="act-<?= $sem ?>-3" type="number" min="0" step="1" name="act[<?= $sem ?>][activity_3]" value="<?= (int)($ar['activity_3'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
      </div>
    </div>
    </div>
  </section>
  <?php endforeach; ?>

  <h2>1.2 การรับนิเทศการสอน</h2>
  <p class="hint">กรอกจำนวนครั้งที่ได้รับการนิเทศในปีการศึกษานี้ (ใส่ 0 ถ้าไม่มี)</p>
  <div class="sup-layout">
    <div class="sup-group">
      <h3 class="sup-group__title">นักวิชาการหรือศึกษานิเทศก์</h3>
      <div class="sup-row">
        <div class="field">
          <label class="f" for="sup-agency">ชื่อหน่วยงาน / ผู้ให้การนิเทศ</label>
          <input id="sup-agency" type="text" name="sup[agency]" value="<?= h($sup['agency'] ?? '') ?>" <?= $editable ? '' : 'disabled' ?> placeholder="เช่น ศึกษานิเทศก์ สพม.">
        </div>
        <div class="field">
          <label class="f" for="sup-agency-times">จำนวนครั้ง/ปี</label>
          <input id="sup-agency-times" type="number" min="0" step="1" name="sup[agency_times]" value="<?= (int)($sup['agency_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
        </div>
      </div>
    </div>

    <div class="sup-group">
      <h3 class="sup-group__title">เพื่อนครู หัวหน้ากลุ่มสาระ และผู้บริหาร</h3>
      <div class="sup-row sup-row--4">
        <div class="field">
          <label class="f" for="sup-buddy">กลุ่มสาระของเพื่อนครูนิเทศ</label>
          <select id="sup-buddy" name="sup[buddy_dept_id]" <?= $editable ? '' : 'disabled' ?>>
            <option value="">- ไม่ระบุ -</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)($sup['buddy_dept_id'] ?? '') === (string)$d['dept_id'] ? 'selected' : '' ?>><?= h($d['dept_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="f" for="sup-coach">กลุ่มสาระของหัวหน้ากลุ่มสาระ</label>
          <select id="sup-coach" name="sup[coach_dept_id]" <?= $editable ? '' : 'disabled' ?>>
            <option value="">- ไม่ระบุ -</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)($sup['coach_dept_id'] ?? '') === (string)$d['dept_id'] ? 'selected' : '' ?>><?= h($d['dept_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="f" for="sup-coach-buddy-times">จำนวนครั้ง (เพื่อนครู / หัวหน้ากลุ่มสาระ)/ปี</label>
          <input id="sup-coach-buddy-times" type="number" min="0" step="1" name="sup[coach_buddy_times]" value="<?= (int)($sup['coach_buddy_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
        </div>
        <div class="field">
          <label class="f" for="sup-chair-times">จำนวนครั้ง (ผู้บริหาร)/ปี</label>
          <input id="sup-chair-times" type="number" min="0" step="1" name="sup[chair_times]" value="<?= (int)($sup['chair_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
        </div>
      </div>
    </div>
  </div>

  <h2>1.3 การพัฒนาตนเองและประสบการณ์สอน</h2>
  <div class="grid2">
    <div class="field">
      <label class="f">ประสบการณ์ในการสอน (ปี) - คำนวณจากวันบรรจุอัตโนมัติ</label>
      <input type="number" min="0" max="60" step="0.5" name="experience_years"
             value="<?= h(num(experience_from($r['hire_date']))) ?>" disabled
             title="คำนวณจากวันบรรจุ <?= h($r['hire_date']) ?>">
    </div>
    <div class="field">
      <label class="f">จำนวนการอบรม (ครั้ง/ปีการศึกษา)</label>
      <input type="number" min="0" step="1" name="sem[training_times]"
             value="<?= (int)($seminar['training_times'] ?? 0) ?>" <?= $editable ? '' : 'disabled' ?>>
    </div>
    <div class="field">
      <label class="f">จำนวนชั่วโมงอบรม (ชั่วโมง/ปีการศึกษา)</label>
      <input type="number" min="0" step="0.01" name="sem[training_hours]"
             value="<?= h(num($seminar['training_hours'] ?? 0)) ?>" <?= $editable ? '' : 'disabled' ?>>
    </div>
  </div>

<?php // ============================ TAB 2 ============================ ?>
<?php elseif ($tab === '2'): ?>

  <h2 style="margin-top:0">2.1 หน่วยการเรียนรู้และแผนการจัดการเรียนรู้</h2>
  <?php if (!$teachings): ?>
    <p class="muted">ยังไม่มีรายวิชา - กรอกข้อ 1.1 ก่อน แล้วกลับมาดูข้อมูลที่นี่</p>
  <?php else: ?>
    <table>
      <thead><tr><th>รหัสวิชา</th><th>ชื่อวิชา</th><th>ระดับชั้น</th><th class="num">หน่วยการเรียนรู้</th>
        <th class="num">แผนการจัดการเรียนรู้</th><th class="num">ชั่วโมงรวม</th><th class="num">หน่วยกิต</th></tr></thead>
      <tbody>
      <?php foreach ($teachings as $u): ?>
        <tr>
          <td><?= h($u['subject_id']) ?></td>
          <td><?= h($u['subject_name']) ?></td>
          <td><?= h($u['class_level']) ?></td>
          <td class="num"><?= (int)$u['unit_times'] ?></td>
          <td class="num"><?= (int)$u['plan_times'] ?></td>
          <td class="num"><?= (int)$u['total_hours'] ?></td>
          <td class="num"><?= h(num($u['credits'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="hint">จำนวนหน่วยการเรียนรู้ แผนการจัดการเรียนรู้ ชั่วโมงรวม และหน่วยกิต อ่านจากข้อมูลรายวิชา</p>
  <?php endif; ?>

  <h2>2.2 ผลสำเร็จจากการจัดการเรียนรู้และปัญหาหรืออุปสรรค</h2>

  <div class="field">
    <label class="f">ผลสำเร็จจากการจัดการเรียนรู้</label>
    <textarea name="refl[success]" <?= $editable ? '' : 'disabled' ?>
      placeholder="ระบุผลสำเร็จ ผลงาน รางวัล หรือผลสัมฤทธิ์"><?= h($refl['success'] ?? '') ?></textarea>
  </div>
  <div class="field">
    <label class="f">ปัญหาและอุปสรรค</label>
    <textarea name="refl[problem]" <?= $editable ? '' : 'disabled' ?>><?= h($refl['problem'] ?? '') ?></textarea>
  </div>

  <h2>2.3 แนวทางแก้ไขปัญหา</h2>
  <div class="field">
    <textarea name="refl[solution]" <?= $editable ? '' : 'disabled' ?>><?= h($refl['solution'] ?? '') ?></textarea>
  </div>

<?php // ============================ TAB 3 ============================ ?>
<?php else: ?>

  <h2 style="margin-top:0">3. ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป</h2>
  <div class="field">
    <textarea style="min-height:260px" name="refl[suggestion]" <?= $editable ? '' : 'disabled' ?>><?= h($refl['suggestion'] ?? '') ?></textarea>
  </div>

<?php endif; ?>

</div><!-- /tab-body -->

<?php if ($editable): ?>
<div class="form-actions no-print">
  <button class="btn btn-line" type="submit" onclick="document.getElementById('actionField').value='save'">บันทึกฉบับร่าง</button>
  <button class="btn" type="submit" onclick="document.getElementById('actionField').value='submit'">
    <?= ui_icon('check') ?>บันทึกและส่งรายงาน
  </button>
</div>
<?php endif; ?>
</form>

<?php if ($editable && $tab === '1'): ?>
<form method="post" action="report.php?id=<?= h(rawurlencode($id)) ?>&amp;tab=1" id="addsubject">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="action" value="add_subject">
</form>
<?php endif; ?>

<?php if ($editable): ?>
<div id="confirmModal" class="confirm-modal" hidden>
  <div class="confirm-modal__card" role="alertdialog" aria-modal="true"
       aria-labelledby="confirmModalTitle" aria-describedby="confirmModalText">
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

document.addEventListener('input', recalc);
document.addEventListener('change', recalc);

document.querySelectorAll('select[name$="[subject_id]"]').forEach(enhanceSubject);
recalc();
})();
</script>
<?php page_foot();
