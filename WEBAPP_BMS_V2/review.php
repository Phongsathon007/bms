<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!is_manager($user)) {
    error_page(403, 'หน้านี้สำหรับประธานกลุ่มสาระและผู้บริหาร', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้าตรวจรายงาน', $user);
}

$id = trim((string)($_GET['id'] ?? ''));
$r = one(
    'SELECT r.*, t.prefix, t.gender, t.teacher_name, t.hire_date, t.eduTF, t.dept_id, d.dept_name
       FROM TBReport r
       JOIN TBTeacher t      ON t.teacher_id = r.teacher_id
       JOIN TBDepartment d   ON d.dept_id = t.dept_id
      WHERE r.report_id = ?',
    [$id]
);
if (!$r) {
    error_report_not_found($id, $user);
}
if ($user['role'] === 'DEPT_HEAD' && !empty($user['dept_id'])
    && (string)$user['dept_id'] !== (string)$r['dept_id']) {
    error_page(403, 'รายงานนี้ไม่ได้อยู่ในกลุ่มสาระของคุณ', 'คุณดูได้เฉพาะรายงานของครูในกลุ่มสาระการเรียนรู้ของคุณ', $user);
}

$canApprove = ($user['role'] === 'DEPT_HEAD' && $r['status'] === 'PENDING');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($r['status'] !== 'PENDING') {
        flash('รายงานนี้ไม่ได้อยู่ในสถานะรออนุมัติ', 'err');
        redirect('review.php?id=' . rawurlencode($id));
    }
    if ($user['role'] !== 'DEPT_HEAD') {
        flash('เฉพาะประธานกลุ่มสาระการเรียนรู้เท่านั้นที่อนุมัติหรือส่งคืนรายงานได้', 'err');
        redirect('review.php?id=' . rawurlencode($id));
    }
    if ($act === 'approve' && empty($user['teacher_id'])) {
        flash('บัญชีนี้ไม่ผูกกับข้อมูลครู จึงไม่สามารถอนุมัติรายงานได้', 'err');
        redirect('review.php?id=' . rawurlencode($id));
    }
    try {
        if ($act === 'approve') {
            q("UPDATE TBReport
                  SET status = 'APPROVED', approved_by = ?, approved_at = NOW(), revision_note = NULL
                WHERE report_id = ?",
              [$user['teacher_id'], $id]);
            flash('อนุมัติรายงานแล้ว');
            redirect('dashboard.php');
        } elseif ($act === 'reject') {
            $reason = trim((string)($_POST['reject_reason'] ?? ''));
            if ($reason === '') {
                flash('กรุณาระบุเหตุผลที่ส่งคืน', 'err');
                redirect('review.php?id=' . rawurlencode($id));
            }
            q("UPDATE TBReport
                  SET status = 'REVISION', revision_note = ?, approved_by = NULL, approved_at = NULL
                WHERE report_id = ?",
              [$reason, $id]);
            flash('ส่งคืนรายงานให้ครูแก้ไขแล้ว');
            redirect('dashboard.php');
        }
    } catch (Throwable $e) {
        flash('ทำรายการไม่สำเร็จ ' . $e->getMessage(), 'err');
    }
    redirect('dashboard.php');
}

// ---- สรุปข้อมูล ----
$teachings = all(
    'SELECT tt.*, s.subject_name, s.credits, s.unit_times, s.plan_times, s.total_hours,
            st.subject_type_name
       FROM TBTeaching tt
       JOIN TBSubject s           ON s.subject_id = tt.subject_id
       LEFT JOIN TBSubjectType st ON st.subject_type_id = s.subject_type_id
      WHERE tt.report_id = ?
      ORDER BY tt.semester, s.subject_id, tt.class_level',
    [$id]
);
$activitiesBySem = [];
foreach (all('SELECT * FROM TBActivity WHERE report_id = ? ORDER BY semester', [$id]) as $ar) {
    $activitiesBySem[(int)$ar['semester']] = $ar;
}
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

$levels = class_levels();
$shortLevel = static function (string $lv) use ($levels): string {
    $lbl = (string)($levels[$lv] ?? $lv);
    return (string)preg_replace('/^มัธยมศึกษาปีที่\s*/u', 'ม.', $lbl);
};
$teachBySem = [1 => [], 2 => []];
foreach ($teachings as $t) {
    $sKey = ((int)($t['semester'] ?? 1) === 2) ? 2 : 1;
    $teachBySem[$sKey][] = $t;
}
$hireYearTh = !empty($r['hire_date']) ? ((int)date('Y', strtotime($r['hire_date'])) + 543) : null;
$expValue   = experience_from($r['hire_date']);
$eduTFLabel = ((int)($r['eduTF'] ?? 1) === 1) ? 'ตรงกับวิชาเอกและความถนัด' : 'ไม่ตรงกับวิชาเอก';
$isGuidance = is_guidance_dept($r['dept_id'] ?? '', $r['dept_name'] ?? '');

page_head('ตรวจรายงาน ' . teacher_name($r), $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">ตรวจรายงาน · ปีการศึกษา <?= (int)$r['academic_year'] ?></span>
    <h1><?= h(teacher_name($r)) ?></h1>
    <div class="page-meta">
      <?= badge($r['status']) ?>
      <span class="muted"><?= h($r['dept_name']) ?></span>
      <?php if ($r['submitted_at']): ?>
        <span class="muted">ส่งเมื่อ <?= h(date_th($r['submitted_at'])) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="page-actions no-print">
    <a class="btn btn-line btn-sm" href="review_list.php"><?= ui_icon('list') ?>รายการรายงาน</a>
    <a class="btn btn-sm" href="print.php?id=<?= h(rawurlencode($id)) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์ / PDF</a>
  </div>
</div>

<?php if ($r['status'] === 'REVISION' && $r['revision_note']): ?>
  <div class="flash flash-err">ส่งคืน <?= h($r['revision_note']) ?></div>
<?php endif; ?>

<!-- ส่วนที่ 1 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 1 ข้อมูลครูผู้สอน และการพัฒนาตนเอง</h2>
  <div class="part-stack">
    <section class="part-card part-card--green">
      <div class="part-head">
        <span class="part-tag">ตอนที่ 1</span>
        <h3 class="part-title">ข้อมูลครูผู้สอน</h3>
      </div>
      <dl class="ro-info-grid">
        <div class="ro-info-item">
          <dt>รหัสครู</dt>
          <dd><?= h((string)$r['teacher_id']) ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>ชื่อ - นามสกุล</dt>
          <dd><?= h(teacher_name($r)) ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>เพศ</dt>
          <dd><?= h(trim((string)($r['gender'] ?? '')) !== '' ? (string)$r['gender'] : '-') ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>กลุ่มสาระการเรียนรู้ / กลุ่มงานที่สังกัด</dt>
          <dd><?= h(trim((string)($r['dept_name'] ?? '')) !== '' ? (string)$r['dept_name'] : '-') ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>ปี พ.ศ. ที่บรรจุ</dt>
          <dd><?= $hireYearTh ? 'พ.ศ. ' . $hireYearTh : '-' ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>ประสบการณ์สอน</dt>
          <dd class="ro-info-val--exp"><?= $expValue !== null ? h(num($expValue)) . ' ปี' : '-' ?></dd>
        </div>
        <div class="ro-info-item">
          <dt>การปฏิบัติการสอนเทียบกับวิชาเอก</dt>
          <dd><?= h($eduTFLabel) ?></dd>
        </div>
      </dl>
    </section>

    <section class="part-card part-card--pink">
      <div class="part-head">
        <span class="part-tag">ตอนที่ 2</span>
        <h3 class="part-title">ข้อมูลการอบรมพัฒนาตนเอง</h3>
      </div>
      <dl class="rv-kv-grid rv-kv-grid--2">
        <div class="rv-kv">
          <dt>จำนวนครั้งที่เข้ารับการอบรม/พัฒนาตนเอง</dt>
          <dd><strong class="p2-accent-p"><?= (int)($seminar['training_times'] ?? 0) ?></strong> ครั้ง</dd>
        </div>
        <div class="rv-kv">
          <dt>จำนวนชั่วโมงการอบรมรวม</dt>
          <dd><strong class="p2-accent-p"><?= h(num($seminar['training_hours'] ?? 0)) ?></strong> ชั่วโมง</dd>
        </div>
      </dl>
    </section>
  </div>
</div>

<!-- ส่วนที่ 2 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 2 ข้อมูลรายงานการสอนตามหลักสูตรสถานศึกษา</h2>
  <div class="rv-sem-stack">
  <?php foreach ([1, 2] as $sem):
    $semRows = $teachBySem[$sem];
    $actS = $activitiesBySem[$sem] ?? [];
    $act1 = (int)($actS['activity_1'] ?? 0);
    $act2 = (int)($actS['activity_2'] ?? 0);
    $act3 = (int)($actS['activity_3'] ?? 0);
    $actSum = $act1 + $act2 + $act3;
    $sumCredits = 0.0; $sumUnits = 0; $sumPlans = 0; $sumHours = 0; $sumRooms = 0; $sumPeriods = 0.0;
    foreach ($semRows as $t) {
        $sumCredits += (float)$t['credits'];
        $sumUnits   += (int)$t['unit_times'];
        $sumPlans   += (int)$t['plan_times'];
        $sumHours   += (int)$t['total_hours'];
        $sumRooms   += (int)$t['room_times'];
        $sumPeriods += (float)$t['credits'] * 2 * (int)$t['room_times'];
    }
  ?>
    <div class="rv-sem-block">
      <div class="rv-sem-head">
        <span class="rv-sem-pill">ภาคเรียนที่ <?= $sem ?> / ปีการศึกษา <?= (int)$r['academic_year'] ?></span>
      </div>
      <div class="part-stack">
        <!-- ตอนที่ 1 -->
        <section class="part-card part-card--green">
          <div class="part-head">
            <span class="part-tag"><?= $isGuidance ? 'ตอนที่ 1 - 2' : 'ตอนที่ 1' ?></span>
            <h3 class="part-title"><?= $isGuidance ? 'รายวิชาที่เปิดสอนและจำนวนห้องเรียนในภาคเรียนที่ ' . $sem : 'รายวิชาที่เปิดสอนในภาคเรียนที่ ' . $sem ?></h3>
          </div>
          <?php if ($isGuidance): ?>
            <div class="p2-exempt-box">
              <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
              <span>ครูสังกัด <strong><?= h($r['dept_name'] ?? 'กลุ่มงานแนะแนว') ?></strong> ระบบยกเว้นการกรอกรายวิชาในตอนที่ 1 และตอนที่ 2 (ตรวจสอบข้อมูลใน <strong>ตอนที่ 3 กิจกรรมพัฒนาผู้เรียน</strong> ด้านล่าง)</span>
            </div>
          <?php else: ?>
          <div class="p2-table-wrap">
            <table class="p2-table">
              <thead>
                <tr>
                  <th>รหัสวิชา</th>
                  <th>ชื่อรายวิชา</th>
                  <th>ประเภทวิชา</th>
                  <th>ระดับชั้น</th>
                  <th>หน่วยกิต</th>
                  <th>จำนวนหน่วยการเรียนรู้</th>
                  <th>จำนวนแผนการสอน</th>
                  <th>เวลารวม (ชม.)</th>
                </tr>
              </thead>
              <tbody>
              <?php if (!$semRows): ?>
                <tr class="p2-empty"><td colspan="8">- ไม่มีรายวิชาในภาคเรียนที่ <?= $sem ?> -</td></tr>
              <?php else: ?>
                <?php foreach ($semRows as $row): ?>
                <tr>
                  <td class="p2-sync-code"><?= h($row['subject_id']) ?></td>
                  <td><?= h($row['subject_name']) ?></td>
                  <td class="p2-sync-type"><?= h($row['subject_type_name'] ?? '-') ?></td>
                  <td class="p2-sync-level"><?= h($shortLevel((string)$row['class_level'])) ?></td>
                  <td class="p2-tfoot__val"><?= h(num($row['credits'])) ?></td>
                  <td class="p2-tfoot__val"><?= (int)$row['unit_times'] ?></td>
                  <td class="p2-tfoot__val"><?= (int)$row['plan_times'] ?></td>
                  <td class="p2-tfoot__val"><?= (int)$row['total_hours'] ?></td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
              </tbody>
              <?php if ($semRows): ?>
              <tfoot>
                <tr class="p2-tfoot">
                  <td colspan="4" class="p2-tfoot__label">รวมรายวิชาที่สอนในภาคเรียน <span class="p2-accent-g"><?= count($semRows) ?></span> รายวิชา</td>
                  <td class="p2-tfoot__val"><?= h(num($sumCredits)) ?></td>
                  <td class="p2-tfoot__val"><?= (int)$sumUnits ?></td>
                  <td class="p2-tfoot__val"><?= (int)$sumPlans ?></td>
                  <td class="p2-tfoot__val"><?= (int)$sumHours ?></td>
                </tr>
              </tfoot>
              <?php endif; ?>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <!-- ตอนที่ 2 และ ตอนที่ 3 -->
        <div class="<?= $isGuidance ? 'p2-split p2-split--single' : 'p2-split' ?>">
          <?php if (!$isGuidance): ?>
          <section class="part-card part-card--pink">
            <div class="part-head">
              <span class="part-tag">ตอนที่ 2</span>
              <h3 class="part-title">จำนวนห้องเรียนและคาบรวมต่อสัปดาห์</h3>
            </div>
            <div class="p2-table-wrap">
              <table class="p2-table p2-table--2">
                <thead>
                  <tr>
                    <th>รหัสวิชา</th>
                    <th>ชื่อรายวิชา</th>
                    <th>ประเภทวิชา</th>
                    <th>ระดับชั้น</th>
                    <th>จำนวนห้อง</th>
                    <th>คาบรวม/สัปดาห์</th>
                  </tr>
                </thead>
                <tbody>
                <?php if (!$semRows): ?>
                  <tr class="p2-empty"><td colspan="6">- ไม่มีรายวิชา -</td></tr>
                <?php else: ?>
                  <?php foreach ($semRows as $row):
                    $rowPeriods = (float)$row['credits'] * 2 * (int)$row['room_times'];
                  ?>
                  <tr>
                    <td class="p2-sync-code"><?= h($row['subject_id']) ?></td>
                    <td><?= h($row['subject_name']) ?></td>
                    <td class="p2-sync-type"><?= h($row['subject_type_name'] ?? '-') ?></td>
                    <td class="p2-sync-level"><?= h($shortLevel((string)$row['class_level'])) ?></td>
                    <td class="p2-tfoot__val"><?= (int)$row['room_times'] ?></td>
                    <td>
                      <div class="p2-period-pill">
                        <span><?= h(num($rowPeriods)) ?></span>
                        <span class="p2-period-unit">คาบ</span>
                      </div>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
              </table>
            </div>
            <div class="p2-subbar p2-subbar--pink">
              <span>สรุปรวม (<?= count($semRows) ?> รายวิชา)</span>
              <span class="p2-subbar__right">
                <span>จำนวนห้อง <strong class="p2-accent-p"><?= (int)$sumRooms ?></strong> ห้อง</span>
                <span>คาบรวม <strong class="p2-accent-p"><?= h(num($sumPeriods)) ?></strong> คาบ/สัปดาห์</span>
              </span>
            </div>
          </section>
          <?php endif; ?>

          <section class="part-card part-card--green p2-act-card">
            <div class="part-head">
              <span class="part-tag">ตอนที่ 3</span>
              <h3 class="part-title">กิจกรรมพัฒนาผู้เรียน</h3>
            </div>
            <dl class="rv-act-list">
              <div class="rv-act-row">
                <dt>กิจกรรมพัฒนาผู้เรียน (แนะแนว/ลูกเสือ-เนตรนารี/ชุมนุม)</dt>
                <dd><strong><?= $act1 ?></strong> คาบ/สัปดาห์</dd>
              </div>
              <div class="rv-act-row">
                <dt>กิจกรรมลูกเสืออาสา</dt>
                <dd><strong><?= $act3 ?></strong> คาบ/สัปดาห์</dd>
              </div>
              <div class="rv-act-row">
                <dt>กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้</dt>
                <dd><strong><?= $act2 ?></strong> คาบ/สัปดาห์</dd>
              </div>
            </dl>
            <div class="p2-subbar p2-subbar--green">
              <span>รวมกิจกรรมพัฒนาผู้เรียนที่สอนในภาคเรียน</span>
              <strong class="p2-accent-g"><?= $actSum ?> คาบ/สัปดาห์</strong>
            </div>
          </section>
        </div>

        <!-- สรุปผล -->
        <section class="p2-summary">
          <div class="p2-summary__side">
            <h3>สรุปผลการจัดทำและการใช้หลักสูตรสถานศึกษา</h3>
            <p>ภาคเรียนที่ <?= $sem ?>/ปีการศึกษา <?= (int)$r['academic_year'] ?></p>
          </div>
          <div class="p2-summary__body">
            <?php if (!$isGuidance): ?>
            <div class="p2-summary__row">
              <span>จำนวนรายวิชาทั้งหมด</span>
              <strong><?= count($semRows) ?> วิชา</strong>
            </div>
            <div class="p2-summary__row">
              <span>จำนวนห้องเรียนที่สอนทั้งหมด</span>
              <strong><?= (int)$sumRooms ?> ห้อง</strong>
            </div>
            <div class="p2-summary__row">
              <span>รวมจำนวนคาบสอนทั้งหมด</span>
              <strong class="p2-accent-p"><?= h(num($sumPeriods)) ?> คาบ/สัปดาห์</strong>
            </div>
            <?php endif; ?>
            <div class="p2-summary__row">
              <span>รวมจำนวนคาบกิจกรรมพัฒนาผู้เรียนทั้งหมด</span>
              <strong class="p2-accent-g"><?= $actSum ?> คาบ/สัปดาห์</strong>
            </div>
            <div class="p2-summary__row p2-summary__row--net">
              <span>รวมสุทธิ</span>
              <strong class="p2-accent-p"><?= h(num(($isGuidance ? 0 : $sumPeriods) + $actSum)) ?> คาบ/สัปดาห์</strong>
            </div>
          </div>
        </section>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- ส่วนที่ 3 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 3 การรับนิเทศการสอน</h2>
  <div class="sup-layout">
    <div class="sup-group part-card--green">
      <dl class="rv-kv-grid rv-kv-grid--sup2">
        <div class="rv-kv">
          <dt>ชื่อหน่วยงานภายนอก / นักวิชาการ / ศึกษานิเทศก์</dt>
          <dd><?= h(($sup['agency'] ?? '') !== '' && $sup['agency'] !== null ? (string)$sup['agency'] : '-') ?></dd>
        </div>
        <div class="rv-kv">
          <dt>จำนวนครั้งที่รับนิเทศจากหน่วยงานภายนอก</dt>
          <dd><strong class="p2-accent-g"><?= (int)($sup['agency_times'] ?? 0) ?></strong> ครั้ง/ภาคเรียน</dd>
        </div>
      </dl>
    </div>

    <div class="sup-group part-card--pink">
      <dl class="rv-kv-grid rv-kv-grid--3">
        <div class="rv-kv">
          <dt>เพื่อนครูนิเทศ (Buddy)</dt>
          <dd><?= h($sup['buddy_dept_name'] ?? '-') ?></dd>
        </div>
        <div class="rv-kv">
          <dt>หัวหน้ากลุ่มสาระฯ ผู้นิเทศ (Coach)</dt>
          <dd><?= h($sup['coach_dept_name'] ?? '-') ?></dd>
        </div>
        <div class="rv-kv">
          <dt>จำนวนครั้งจากเพื่อนครู / หัวหน้ากลุ่มฯ (Coach-Buddy)</dt>
          <dd><strong class="p2-accent-p"><?= (int)($sup['coach_buddy_times'] ?? 0) ?></strong> ครั้ง/ภาคเรียน</dd>
        </div>
      </dl>
    </div>

    <div class="sup-group part-card--green">
      <dl class="rv-kv-grid">
        <div class="rv-kv">
          <dt>จำนวนครั้งที่รับนิเทศจากผู้บริหารสถานศึกษา</dt>
          <dd><strong class="p2-accent-g"><?= (int)($sup['chair_times'] ?? 0) ?></strong> ครั้ง/ภาคเรียน</dd>
        </div>
      </dl>
    </div>
  </div>
</div>

<!-- ส่วนที่ 4 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 4 ข้อมูลความสำเร็จจากการใช้หลักสูตรสถานศึกษา</h2>
  <section class="part-card part-card--green">
    <h3 class="p5-title p5-title--green">ผลความสำเร็จจากการใช้หลักสูตรสถานศึกษา</h3>
    <div class="rv-text"><?= trim((string)($refl['success'] ?? '')) !== '' ? nl2br(h((string)$refl['success'])) : '<span class="muted">- ยังไม่กรอกข้อมูล -</span>' ?></div>
  </section>
</div>

<!-- ส่วนที่ 5 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 5 ปัญหาและวิธีการแก้ปัญหา</h2>
  <div class="part-stack">
    <section class="part-card part-card--pink">
      <h3 class="p5-title p5-title--pink">ปัญหาและอุปสรรคของการนำหลักสูตรไปใช้</h3>
      <div class="rv-text"><?= trim((string)($refl['problem'] ?? '')) !== '' ? nl2br(h((string)$refl['problem'])) : '<span class="muted">- ไม่มีข้อมูล -</span>' ?></div>
    </section>
    <section class="part-card part-card--green">
      <h3 class="p5-title p5-title--green">แนวทางและวิธีการแก้ปัญหาที่ได้ดำเนินการ</h3>
      <div class="rv-text"><?= trim((string)($refl['solution'] ?? '')) !== '' ? nl2br(h((string)$refl['solution'])) : '<span class="muted">- ไม่มีข้อมูล -</span>' ?></div>
    </section>
  </div>
</div>

<!-- ส่วนที่ 6 -->
<div class="card rv-section">
  <h2 class="rv-sec-title">ส่วนที่ 6 ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษา</h2>
  <section class="part-card part-card--green">
    <h3 class="p5-title p5-title--green">ข้อเสนอแนะในการพัฒนาหลักสูตรสถานศึกษาครั้งต่อไป</h3>
    <div class="rv-text"><?= trim((string)($refl['suggestion'] ?? '')) !== '' ? nl2br(h((string)$refl['suggestion'])) : '<span class="muted">- ไม่มีข้อมูล -</span>' ?></div>
  </section>
</div>

<?php if ($r['status'] === 'PENDING' && $canApprove): ?>
<div class="card no-print">
  <div class="card-head">
    <h2>ผลการตรวจ</h2>
    <span class="muted">เลือกดำเนินการกับรายงานฉบับนี้</span>
  </div>
  <div class="review-grid">
    <div class="review-panel">
      <h3>อนุมัติรายงาน</h3>
      <p class="hint">ยืนยันว่ารายงานถูกต้องครบถ้วน</p>
      <form method="post" class="js-confirm" data-confirm="อนุมัติรายงานฉบับนี้?" data-confirm-title="ยืนยันการอนุมัติ" data-confirm-ok="อนุมัติ">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="approve">
        <button class="btn btn-block" type="submit"><?= ui_icon('check') ?>อนุมัติ</button>
      </form>
    </div>
    <div class="review-panel">
      <h3>ส่งคืนให้แก้ไข</h3>
      <p class="hint">ระบุสิ่งที่ต้องแก้ไขให้ครูทราบ</p>
      <form method="post" class="js-confirm" data-confirm="ส่งคืนรายงานให้ครูแก้ไข?" data-confirm-title="ยืนยันการส่งคืน" data-confirm-ok="ส่งคืน" data-confirm-danger="1">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="reject">
        <div class="field">
          <label class="f">เหตุผลที่ส่งคืน <span class="req">*</span></label>
          <input type="text" name="reject_reason" placeholder="เช่น หน่วยกิตไม่ตรงกับหลักสูตร" required>
        </div>
        <button class="btn btn-red btn-block" type="submit"><?= ui_icon('alert') ?>ส่งคืนให้แก้ไข</button>
      </form>
    </div>
  </div>
</div>
<?php elseif ($r['status'] === 'PENDING'): ?>
  <div class="flash no-print">คุณเปิดดูรายงานนี้ในฐานะผู้ดู - การอนุมัติหรือส่งคืนเป็นสิทธิ์ของประธานกลุ่มสาระการเรียนรู้</div>
<?php endif; ?>
<?php if ($r['status'] === 'PENDING' && $canApprove): ?>
<div id="confirmModal" class="confirm-modal" hidden>
  <div class="confirm-modal__card" role="alertdialog" aria-modal="true"
       aria-labelledby="confirmModalTitle" aria-describedby="confirmModalText">
    <span class="confirm-modal__icon" aria-hidden="true">!</span>
    <h3 id="confirmModalTitle">ยืนยันการทำรายการ</h3>
    <p id="confirmModalText"></p>
    <div class="confirm-modal__actions">
      <button type="button" class="btn btn-line" data-confirm-cancel>ยกเลิก</button>
      <button type="button" class="btn" data-confirm-ok>ตกลง</button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('confirmModal');
  if (!modal) return;
  var text = document.getElementById('confirmModalText');
  var titleEl = document.getElementById('confirmModalTitle');
  var iconEl = modal.querySelector('.confirm-modal__icon');
  var okBtn = modal.querySelector('[data-confirm-ok]');
  var cancelBtn = modal.querySelector('[data-confirm-cancel]');
  var pending = null;
  var lastFocus = null;

  function close() {
    modal.hidden = true;
    pending = null;
    if (lastFocus && lastFocus.focus) lastFocus.focus();
    lastFocus = null;
  }

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.classList || !f.classList.contains('js-confirm')) return;
    e.preventDefault();
    var danger = f.getAttribute('data-confirm-danger') === '1';
    pending = f;
    lastFocus = document.activeElement;
    text.textContent = f.getAttribute('data-confirm') || 'ยืนยันการทำรายการนี้?';
    titleEl.textContent = f.getAttribute('data-confirm-title') || 'ยืนยันการทำรายการ';
    okBtn.textContent = f.getAttribute('data-confirm-ok') || 'ตกลง';
    okBtn.classList.toggle('btn-red', danger);
    iconEl.textContent = danger ? '!' : '\u2713';
    iconEl.classList.toggle('is-ok', !danger);
    modal.hidden = false;
    okBtn.focus();
  });

  okBtn.addEventListener('click', function () {
    if (!pending) return;
    var f = pending;
    pending = null;
    modal.hidden = true;
    f.submit();
  });

  cancelBtn.addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) close();
  });
})();
</script>
<?php endif; ?>
<?php page_foot(); ?>
