<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!is_manager($user)) {
    error_page(403, 'หน้านี้สำหรับประธานกลุ่มสาระและผู้บริหาร', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้าตรวจรายงาน', $user);
}

$id = trim((string)($_GET['id'] ?? ''));
$r = one(
    'SELECT r.*, t.prefix, t.teacher_name, t.hire_date, t.dept_id, d.dept_name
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
        flash('ทำรายการไม่สำเร็จ: ' . $e->getMessage(), 'err');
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
    <a class="btn btn-line btn-sm" href="dashboard.php"><?= ui_icon('home') ?>หน้าหลัก</a>
    <a class="btn btn-sm" href="print.php?id=<?= h(rawurlencode($id)) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์ / PDF</a>
  </div>
</div>

<?php if ($r['status'] === 'REVISION' && $r['revision_note']): ?>
  <div class="flash flash-err">ส่งคืน: <?= h($r['revision_note']) ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h2>1. ข้อมูลพื้นฐานของครู</h2></div>

  <h3>1.1 รายวิชาและระดับชั้นที่สอน</h3>
  <?php if (!$teachings): ?>
    <p class="muted">- ยังไม่กรอกข้อมูล -</p>
  <?php else: ?>
  <table>
    <thead><tr><th>ภาค</th><th>รายวิชา</th><th>ระดับชั้น</th><th class="num">ห้อง</th><th class="num">คาบ/สัปดาห์</th></tr></thead>
    <tbody>
    <?php foreach ($teachings as $a): ?>
      <tr>
        <td><?= (int)$a['semester'] ?></td>
        <td><?= h($a['subject_id'] . ' ' . $a['subject_name']) ?></td>
        <td><?= h($a['class_level']) ?></td>
        <td class="num"><?= (int)$a['room_times'] ?></td>
        <td class="num"><?= (int)$a['period_times'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3>กิจกรรมตามหลักสูตร</h3>
  <?php if (!$activities): ?>
    <p class="muted">- ยังไม่กรอกข้อมูล -</p>
  <?php else: ?>
  <table>
    <thead><tr><th>ภาค</th><th class="num">กิจกรรมพัฒนาผู้เรียน</th><th class="num">ลดเวลาเรียน-เพิ่มเวลารู้</th><th class="num">ลูกเสืออาสา</th></tr></thead>
    <tbody>
    <?php foreach ($activities as $act): ?>
      <tr>
        <td><?= (int)$act['semester'] ?></td>
        <td class="num"><?= (int)$act['activity_1'] ?> ครั้ง</td>
        <td class="num"><?= (int)$act['activity_2'] ?> ครั้ง</td>
        <td class="num"><?= (int)$act['activity_3'] ?> ครั้ง</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3>1.2 การรับนิเทศ</h3>
  <?php if (!$sup): ?><p class="muted">- ยังไม่กรอกข้อมูล -</p><?php else: ?>
  <table>
    <thead><tr><th>แหล่งนิเทศ</th><th>รายละเอียด</th><th class="num">ครั้ง/ปี</th></tr></thead>
    <tbody>
      <tr>
        <td>นักวิชาการ/ศึกษานิเทศก์</td>
        <td><?= h(($sup['agency'] ?? '') !== '' && $sup['agency'] !== null ? $sup['agency'] : '-') ?></td>
        <td class="num"><?= (int)$sup['agency_times'] ?></td>
      </tr>
      <tr>
        <td>เพื่อนครู หัวหน้ากลุ่มสาระ และผู้บริหาร</td>
        <td>เพื่อนครู: <?= h($sup['buddy_dept_name'] ?? '-') ?> · หัวหน้ากลุ่มสาระ: <?= h($sup['coach_dept_name'] ?? '-') ?></td>
        <td class="num"><?= (int)$sup['coach_buddy_times'] + (int)$sup['chair_times'] ?></td>
      </tr>
    </tbody>
  </table>
  <?php endif; ?>

  <h3>1.3 การพัฒนาตนเอง</h3>
  <p class="muted">ประสบการณ์สอน <?= h(num(effective_experience($r))) ?> ปี ·
     อบรม <?= (int)($seminar['training_times'] ?? 0) ?> ครั้ง ·
     <?= h(num($seminar['training_hours'] ?? 0)) ?> ชั่วโมง</p>
</div>

<div class="card">
  <div class="card-head"><h2>2. การจัดทำและการใช้หลักสูตร</h2></div>

  <h3>2.1 หน่วยการเรียนรู้และแผนการจัดการเรียนรู้</h3>
  <?php if (!$teachings): ?>
    <p class="muted">- ยังไม่กรอกข้อมูล -</p>
  <?php else: ?>
  <table>
    <thead><tr><th>รายวิชา</th><th>ระดับชั้น</th><th class="num">หน่วย</th><th class="num">แผน</th>
      <th class="num">ชั่วโมงรวม</th><th class="num">หน่วยกิต</th></tr></thead>
    <tbody>
    <?php foreach ($teachings as $t): ?>
      <tr>
        <td><?= h($t['subject_id'] . ' ' . $t['subject_name']) ?></td>
        <td><?= h($t['class_level']) ?></td>
        <td class="num"><?= (int)$t['unit_times'] ?></td>
        <td class="num"><?= (int)$t['plan_times'] ?></td>
        <td class="num"><?= (int)$t['total_hours'] ?></td>
        <td class="num"><?= h(num($t['credits'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php foreach ([
      'success'    => '2.2 ผลสำเร็จ',
      'problem'    => 'ปัญหาและอุปสรรค',
      'solution'   => '2.3 แนวทางแก้ไขปัญหา',
      'suggestion' => '3. ข้อเสนอแนะ',
  ] as $key => $label): ?>
    <div class="narrative">
      <h3><?= h($label) ?></h3>
      <p><?= h(($refl[$key] ?? '') ?: '-') ?></p>
    </div>
  <?php endforeach; ?>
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
