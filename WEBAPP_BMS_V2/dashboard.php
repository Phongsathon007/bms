<?php
require_once __DIR__ . '/inc/layout.php';

$user       = require_login();
$isAdmin    = (($user['role'] ?? '') === 'ADMIN');
$canSetYear = can_set_year($user);
$isManager  = is_manager($user);
$isDirector = (($user['role'] ?? '') === 'DIRECTOR');
$canSeeSchool = can_view_summary($user); // ภาพรวมทั้งโรงเรียนสำหรับ ADMIN / เจ้าหน้าที่หลักสูตร / ผู้บริหาร
$myId = trim((string)($user['teacher_id'] ?? ''));
$showOwnWork  = !$isAdmin && !$isDirector && $myId !== '';
// คิวรออนุมัติ: ประธานกลุ่มสาระ (ตาม TBDepartment.dept_head_id) และเจ้าหน้าที่งานหลักสูตร
// ADMIN / DIRECTOR ดูรายงานได้แต่ไม่มีสิทธิ์อนุมัติ
$canApproveAny = (($user['role'] ?? '') === 'CURRICULUM_OFFICER') || is_dept_head($user);
$showQueue    = !$isAdmin && !$isDirector && $canApproveAny && $myId !== '';

// จัดการ POST: ผู้ใช้ที่มีรายงานของตนเองสามารถเปิด/ปิดภาคเรียนของตนเองได้จากหน้าหลัก
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));
    if ($postAction === 'toggle_semester') {
        if (!$showOwnWork) {
            error_page(403, 'ไม่อนุญาตให้ทำรายการนี้', 'บัญชีของคุณไม่มีรายงานของตนเอง', $user);
        }
        check_csrf();
        $toggleYear = (int)($_POST['year_be'] ?? 0);
        $sem        = (int)($_POST['semester'] ?? 0);
        $enable     = ((string)($_POST['enable'] ?? '1')) === '1';
        try {
            if ($toggleYear !== 2569 || $toggleYear !== active_year()) {
                throw new InvalidArgumentException('สามารถปรับสถานะภาคเรียนได้เฉพาะปีการศึกษา 2569 เท่านั้น');
            }
            if (!$enable) {
                $curSt = (string)(scalar(
                    'SELECT status FROM TBReport WHERE teacher_id = ? AND academic_year = ? AND semester = ?',
                    [$myId, $toggleYear, $sem]
                ) ?? '');
                if (in_array($curSt, ['PENDING', 'APPROVED'], true)) {
                    throw new InvalidArgumentException('รายงานที่ส่งหรืออนุมัติแล้วไม่สามารถปิดใช้งานได้');
                }
            }
            set_teacher_semester($toggleYear, $sem, $enable, $myId);
            flash(($enable ? 'เปิดจัดทำรายงาน' : 'ระบุงดจัดทำรายงาน') . semester_name($sem) . ' ปีการศึกษา ' . $toggleYear . ' แล้ว');
        } catch (Throwable $e) {
            flash($e->getMessage(), 'err');
        }
        redirect('dashboard.php');
    }
    if (!$isAdmin) {
        error_page(403, 'ไม่อนุญาตให้ทำรายการนี้', 'หน้าหลักไม่มีรายการที่บัญชีของคุณส่งได้', $user);
    }
}

$yearBe   = active_year();
$yearLabel = $yearBe;
$roundSt  = year_round_status($yearBe);
$roundRd  = $roundSt['round'];
$roundWindowText = ($roundRd['start_date'] !== '' || $roundRd['end_date'] !== '')
    ? (($roundRd['start_date'] !== '' ? date_th_short($roundRd['start_date']) : 'ไม่กำหนด')
      . ' - '
      . ($roundRd['end_date'] !== '' ? date_th_short($roundRd['end_date']) : 'ไม่กำหนด'))
    : 'ไม่จำกัดช่วงวันที่';

// ภาคเรียนที่ต้องจัดทำรายงานของปีการศึกษานี้ (ระดับโรงเรียน + ระดับรายบุคคล)
$requiredSems   = year_required_semesters($yearBe);
$semCount       = count($requiredSems);
$myRequiredSems = $myId !== '' ? teacher_required_semesters($yearBe, $myId) : $requiredSems;
$disabledSems   = array_values(array_diff([1, 2], $myRequiredSems));
$semInSql       = $requiredSems ? implode(',', $requiredSems) : '0';
$semCardLabel   = semesters_label($myRequiredSems);
$expectedNote   = $semCount === 2
    ? '2 ภาคเรียน/คน'
    : ($semCount === 1 ? '1 ภาคเรียน/คน' : 'ไม่ต้องจัดทำรายงาน');

// รายงานของฉันทุกปี (รายงานรายภาคเรียน: 1 ครู = 2 ฉบับ/ปี)
$mine = $myId ? all(
    'SELECT r.*
       FROM TBReport r
      WHERE r.teacher_id = ?
      ORDER BY r.academic_year DESC, r.semester DESC, r.report_id DESC',
    [$myId]
) : [];

// รายงานปีการศึกษาปัจจุบัน แยกตามภาคเรียนที่ 1 / 2
$currentBySem = [1 => null, 2 => null];
foreach ($mine as $m) {
    if ((int)$m['academic_year'] !== $yearBe) {
        continue;
    }
    $mSem = (int)($m['semester'] ?? 1);
    if (array_key_exists($mSem, $currentBySem) && $currentBySem[$mSem] === null) {
        $currentBySem[$mSem] = $m;
    }
}

// "รายงานของฉัน" แสดงรายงานปีปัจจุบันทั้ง 2 ภาคเรียนในทุกสถานะ
// (ยังไม่รายงาน / ไม่ต้องจัดทำ / DRAFT / PENDING / REVISION / APPROVED)
$workItems = [];
$editableReports = [];
$missingSems = [];
foreach ([1, 2] as $sem) {
    $rep = $currentBySem[$sem];
    $isRequired = in_array($sem, $myRequiredSems, true);
    $workItems[] = ['semester' => $sem, 'report' => $rep, 'required' => $isRequired];
    if (!$rep) {
        if ($isRequired) {
            $missingSems[] = $sem;
        }
        continue;
    }
    if ($rep['status'] === 'REVISION' || ($rep['status'] === 'DRAFT' && $roundSt['open'])) {
        if ($isRequired) {
            $editableReports[] = $rep;
        }
    }
}
$firstEditable = $editableReports[0] ?? null;

// รายงานย้อนหลัง = รายงานที่อนุมัติแล้วทั้งหมด (ทุกปี รวมปีปัจจุบัน) เปิดดู/พิมพ์ได้อย่างเดียว
$approvedMine = array_values(array_filter($mine, static fn($m) => (string)$m['status'] === 'APPROVED'));

// คิวรออนุมัติ (เฉพาะรายการที่บัญชีนี้มีสิทธิ์อนุมัติจริง)
$queue = [];
if ($showQueue) {
    $pendingRows = all(
        "SELECT r.report_id, r.status, r.semester, r.submitted_at, r.academic_year,
                t.teacher_id, t.prefix, t.teacher_name, t.dept_id, d.dept_name
           FROM TBReport r
           JOIN TBTeacher t    ON t.teacher_id = r.teacher_id
           JOIN TBDepartment d ON d.dept_id = t.dept_id
          WHERE r.status = 'PENDING' AND r.academic_year = ? AND r.semester IN ($semInSql)
          ORDER BY r.submitted_at",
        [$yearBe]
    );
    foreach ($pendingRows as $row) {
        if (can_approve_report($user, $row)) {
            $queue[] = $row;
        }
    }
}

// ภาพรวมทั้งโรงเรียนประจำปีการศึกษาปัจจุบัน
$totalTeachers = 0;
$draftCnt = $pendingCnt = $revisionCnt = $approvedCnt = 0;
$submittedCnt = $notStarted = 0;
$submitPct = $approvePct = 0.0;
$deptProgress = [];
$deptExpectedMap = [];
if ($canSeeSchool) {
$allTeachersList = all('SELECT teacher_id, dept_id FROM TBTeacher');
$totalTeachers   = count($allTeachersList);
$expectedReports = 0;
foreach ($allTeachersList as $tRow) {
    $tid = (string)$tRow['teacher_id'];
    $did = (string)$tRow['dept_id'];
    $tReqCnt = count(teacher_required_semesters($yearBe, $tid));
    $expectedReports += $tReqCnt;
    $deptExpectedMap[$did] = ($deptExpectedMap[$did] ?? 0) + $tReqCnt;
}

$allYearReports = all(
    "SELECT r.report_id, r.teacher_id, r.semester, r.status, t.dept_id
       FROM TBReport r
       JOIN TBTeacher t ON t.teacher_id = r.teacher_id
      WHERE r.academic_year = ? AND r.semester IN ($semInSql)",
    [$yearBe]
);
$totalReports = 0;
$deptCountsMap = [];
foreach ($allYearReports as $yrRep) {
    $tid = (string)$yrRep['teacher_id'];
    $did = (string)$yrRep['dept_id'];
    $rSem = (int)($yrRep['semester'] ?? 1);
    if (!teacher_semester_enabled($yearBe, $rSem, $tid)) {
        continue;
    }
    $totalReports++;
    $st = (string)$yrRep['status'];
    if ($st === 'DRAFT') {
        $draftCnt++;
    } elseif ($st === 'PENDING') {
        $pendingCnt++;
    } elseif ($st === 'REVISION') {
        $revisionCnt++;
    } elseif ($st === 'APPROVED') {
        $approvedCnt++;
    }
    if (!isset($deptCountsMap[$did])) {
        $deptCountsMap[$did] = ['DRAFT' => 0, 'PENDING' => 0, 'REVISION' => 0, 'APPROVED' => 0];
    }
    if (isset($deptCountsMap[$did][$st])) {
        $deptCountsMap[$did][$st]++;
    }
}
$submittedCnt = $pendingCnt + $approvedCnt;
$notStarted   = max(0, $expectedReports - $totalReports);
$submitPct    = $expectedReports > 0 ? round(($submittedCnt / $expectedReports) * 100, 1) : 0.0;
$approvePct   = $expectedReports > 0 ? round(($approvedCnt / $expectedReports) * 100, 1) : 0.0;

// ความคืบหน้าแยกตามกลุ่มสาระการเรียนรู้ / กลุ่มงาน
$deptProgress = all(
    'SELECT d.dept_id, d.dept_name, COUNT(DISTINCT t.teacher_id) AS teacher_cnt
       FROM TBDepartment d
       LEFT JOIN TBTeacher t ON t.dept_id = d.dept_id
      GROUP BY d.dept_id, d.dept_name
      ORDER BY d.dept_id'
);
foreach ($deptProgress as &$dpRef) {
    $did = (string)$dpRef['dept_id'];
    $dc  = $deptCountsMap[$did] ?? ['DRAFT' => 0, 'PENDING' => 0, 'REVISION' => 0, 'APPROVED' => 0];
    $dpRef['draft_cnt']    = $dc['DRAFT'];
    $dpRef['pending_cnt']  = $dc['PENDING'];
    $dpRef['revision_cnt'] = $dc['REVISION'];
    $dpRef['approved_cnt'] = $dc['APPROVED'];
    $dpRef['expected_cnt'] = $deptExpectedMap[$did] ?? ((int)$dpRef['teacher_cnt'] * $semCount);
}
unset($dpRef);
}

$displayName = trim(teacher_name($user));
if ($displayName === '') {
    $displayName = (string) ($user['username'] ?? '');
}

// บรรทัดรองใต้ชื่อ: กลุ่มสาระ/กลุ่มงานที่สังกัด ถ้าไม่มีให้ใช้ชื่อบทบาทแทน
$greetSub = '';
if (!empty($user['dept_name'])) {
    $greetSub = dept_full_label((string)$user['dept_name'], (string)($user['dept_id'] ?? ''));
} elseif (!empty($user['role'])) {
    $greetSub = role_label((string)$user['role']);
}
$greetingSubHtml = $greetSub !== '' && $greetSub !== '-'
    ? '<span class="d2-greeting-sub">' . h($greetSub) . '</span>'
    : '';

if ($isAdmin) {
    // ADMIN คงการแสดงผลแบบเดิม
    $greetingHtml = h('สวัสดี, ' . $displayName);
} else {
    // 2 บรรทัด: คำทักทายตามตำแหน่ง/บทบาท
    // - ผู้บริหาร (DIRECTOR) -> "สวัสดีผู้บริหาร"
    // - ประธานกลุ่มสาระฯ (ตาม TBDepartment.dept_head_id) -> "สวัสดีประธานกลุ่มสาระการเรียนรู้"
    // - อื่น ๆ -> "สวัสดีคุณครู"
    // บรรทัดที่ 2 = คำนำหน้า + ชื่อ (เช่น นางสมศรี ใจดี)
    $greetName = trim(teacher_name($user));
    $greetLine2 = $greetName !== '' ? $greetName : $displayName;
    if (($user['role'] ?? '') === 'DIRECTOR') {
        $greetTitle = 'สวัสดีผู้บริหาร';
    } elseif (is_dept_head($user)) {
        $greetTitle = 'สวัสดีประธานกลุ่มสาระการเรียนรู้';
    } else {
        $greetTitle = 'สวัสดีคุณครู';
    }
    $greetingHtml = h($greetTitle) . '<br>' . h($greetLine2);
}

// เมนูลัดตามสิทธิ์
$adminMenus = [
    ['admin/departments.php', 'user',     'ประธานกลุ่มสาระ',   'แต่งตั้งประธานกลุ่มสาระฯ / หัวหน้างาน'],
    ['academic_year.php',     'calendar', 'ปีการศึกษา',         'ตั้งค่าปีการศึกษาและช่วงวันเปิด-ปิดรับ'],
    ['review_list.php',       'report',   'รายงานในกลุ่มสาระ',  'ดูและตรวจสอบรายงานทั้งโรงเรียน'],
    ['admin/index.php',       'db',       'ภาพรวมฐานข้อมูล',   'สรุปจำนวนข้อมูลในตารางทั้งหมด'],
    ['admin/tables.php',      'list',     'ตารางทั้งหมด',      'จัดการข้อมูลครู บัญชี และรายวิชา'],
    ['admin/backup.php',      'download', 'สำรองข้อมูล',       'ดาวน์โหลดไฟล์สำรองฐานข้อมูล'],
    ['admin/restore.php',     'upload',   'กู้คืนข้อมูล',       'นำเข้าไฟล์สำรองฐานข้อมูล'],
    ['admin/audit.php',       'history',  'ประวัติการใช้งาน',   'ตรวจสอบบันทึกการแก้ไขในระบบ'],
];

$shortcuts = $isAdmin ? $adminMenus : [];

page_head('หน้าหลัก', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow"><?= $canSeeSchool ? 'ภาพรวมทั้งโรงเรียน' : 'รายงานของฉัน' ?> · ปีการศึกษา <?= $yearLabel ?></span>
    <h1 class="d2-greeting"><?= $greetingHtml ?><?= $greetingSubHtml ?></h1>
    <p class="page-sub"><?= $isAdmin
        ? 'ติดตามความคืบหน้าการส่งรายงานทั้งโรงเรียน และเข้าถึงเมนูจัดการระบบได้จากหน้านี้'
        : ($isDirector
            ? 'ติดตามความคืบหน้าการส่งรายงานทั้งโรงเรียน'
            : ($canSeeSchool
                ? 'ติดตามความคืบหน้าการส่งรายงานทั้งโรงเรียน และสถานะรายงานของคุณ'
                : 'ติดตามสถานะรายงานของคุณ และรายการที่ต้องดำเนินการ')) ?></p>
  </div>
  <div class="page-actions">
    <?php if ($showOwnWork): ?>
      <?php foreach ($editableReports as $idx => $edRep): ?>
        <a class="btn<?= $idx > 0 ? ' btn-line' : '' ?>" href="report.php?id=<?= h(rawurlencode((string)$edRep['report_id'])) ?>"><?= ui_icon('edit') ?>เขียนรายงานต่อ (ภาคเรียนที่ <?= (int)$edRep['semester'] ?>)</a>
      <?php endforeach; ?>
      <?php if ($missingSems): ?>
        <?php if ($roundSt['open']): ?>
          <?php foreach ($missingSems as $idx => $sem): ?>
            <form method="post" action="create_report.php" style="display:inline">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="year_be" value="<?= $yearLabel ?>">
              <input type="hidden" name="semester" value="<?= (int)$sem ?>">
              <button class="btn<?= ($firstEditable || $idx > 0) ? ' btn-line' : '' ?>" type="submit"><?= ui_icon('plus') ?>สร้างรายงาน ภาคเรียนที่ <?= (int)$sem ?></button>
            </form>
          <?php endforeach; ?>
        <?php else: ?>
          <button class="btn btn-line" type="button" disabled title="<?= h($roundSt['reason']) ?>">
            <?= ui_icon('alert') ?><?= h($roundSt['label']) ?>
          </button>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($isAdmin || $isDirector): ?>
      <?php if ($isAdmin && $canSetYear): ?>
        <a class="btn btn-line" href="academic_year.php"><?= ui_icon('calendar') ?>ตั้งค่าปีการศึกษา</a>
      <?php endif; ?>
      <?php if ($isManager): ?>
        <a class="btn" href="review_list.php?year_be=<?= $yearBe ?>"><?= ui_icon('report') ?>ดูรายงานทั้งหมด</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php if ($showOwnWork): ?>
<!-- 2. รายงานของฉัน -->
<section class="card d2-section" aria-label="รายงานของฉัน">
  <div class="card-head">
    <h2>รายงานของฉัน</h2>
    <span class="muted">ปีการศึกษา <?= (int)$yearBe ?> · <?= h($semCardLabel) ?><?= $disabledSems ? ' · ไม่ต้องทำ' . h(implode(' และ ', array_map(static fn($s) => 'ภาคเรียนที่ ' . $s, $disabledSems))) : '' ?></span>
  </div>
  <div class="mr-body">
    <div class="mr-grid">
      <?php foreach ($workItems as $wi):
        $sem = (int)$wi['semester'];
        $rep = $wi['report'];
        $isRequired = !empty($wi['required']);
        $schoolSemOpen = in_array($sem, $requiredSems, true);
        $statusRaw = !$isRequired ? 'SKIP' : ($rep ? (string)$rep['status'] : 'NOTYET');
        $stKey = strtolower($statusRaw); // approved / pending / draft / revision / notyet / skip
        $repEditable = $rep && $isRequired && ($statusRaw === 'REVISION' || ($statusRaw === 'DRAFT' && $roundSt['open']));
        $lockDisable = $isRequired && $rep && in_array($statusRaw, ['PENDING', 'APPROVED'], true);
        $confirmAttrs = $isRequired
            ? ' data-confirm-title="ยืนยันการงดจัดทำรายงาน" data-confirm-text="ต้องการงดจัดทำรายงานภาคเรียนที่ ' . $sem . ' ปีการศึกษา ' . (int)$yearBe . ' หรือไม่? เมื่อระบุแล้วจะไม่สามารถสร้างหรือแก้ไขรายงานภาคเรียนนี้ได้"'
            : '';
        ?>
        <article class="mr-card" data-status="<?= h($stKey) ?>">
          <div class="mr-top">
            <div>
              <div class="mr-kicker">ภาคเรียนที่</div>
              <h3 class="mr-title"><?= $sem ?>/<?= (int)$yearBe ?></h3>
            </div>
            <div class="mr-top-actions">
              <?php if (!$isRequired): ?>
                <span class="badge st-skip">ไม่ต้องจัดทำ</span>
              <?php else: ?>
                <?= $rep ? badge($statusRaw) : '<span class="badge st-notyet">ยังไม่รายงาน</span>' ?>
              <?php endif; ?>
              <?php if ($yearBe === 2569 && $schoolSemOpen): ?>
                <?php if ($lockDisable): ?>
                  <button class="mr-sem-btn is-disable" type="button" disabled
                          title="รายงานที่ส่งหรืออนุมัติแล้วไม่สามารถงดจัดทำได้">งดจัดทำรายงาน</button>
                <?php else: ?>
                  <form method="post" action="dashboard.php" class="mr-sem-form"<?= $confirmAttrs ?>>
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_semester">
                    <input type="hidden" name="year_be" value="<?= (int)$yearBe ?>">
                    <input type="hidden" name="semester" value="<?= $sem ?>">
                    <input type="hidden" name="enable" value="<?= $isRequired ? '0' : '1' ?>">
                    <button class="mr-sem-btn <?= $isRequired ? 'is-disable' : 'is-enable' ?>" type="submit"
                            title="<?= $isRequired ? 'คลิกเพื่อระบุว่างดจัดทำรายงานภาคเรียนนี้' : 'คลิกเพื่อเปิดจัดทำรายงานภาคเรียนนี้' ?>">
                      <?= $isRequired ? 'งดจัดทำรายงาน' : 'เปิดจัดทำรายงาน' ?>
                    </button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
          <div class="mr-meta">
            <?php if (!$rep): ?>
              <?php if (!$isRequired): ?>
                <div>สถานะ<strong>ไม่ต้องจัดทำรายงานภาคเรียนที่ <?= $sem ?></strong></div>
              <?php else: ?>
                <div>สถานะ<strong>ยังไม่ได้สร้างรายงานภาคเรียนที่ <?= $sem ?></strong></div>
              <?php endif; ?>
            <?php else: ?>
              <div>ส่งรายงานเมื่อ<strong><?= $rep['submitted_at'] ? h(date_th($rep['submitted_at'])) : 'ยังไม่ส่ง' ?></strong></div>
              <?php if ($statusRaw === 'PENDING'): ?>
                <div>รอตรวจโดย<strong><?= h(report_approver_label($rep)) ?></strong></div>
              <?php elseif ($statusRaw === 'APPROVED'): ?>
                <div>อนุมัติเมื่อ<strong><?= !empty($rep['approved_at']) ? h(date_th($rep['approved_at'])) : '-' ?></strong></div>
              <?php elseif ($statusRaw === 'REVISION' && !empty($rep['revision_note'])): ?>
                <div class="mr-meta-note">หมายเหตุ<strong><?= h((string)$rep['revision_note']) ?></strong></div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <div class="mr-act">
            <?php if (!$rep): ?>
              <?php if (!$isRequired): ?>
                <span class="mr-skip-note">ภาคเรียนนี้ไม่ต้องจัดทำรายงาน</span>
              <?php elseif ($roundSt['open']): ?>
                <form method="post" action="create_report.php" class="mr-act-form">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="year_be" value="<?= (int)$yearBe ?>">
                  <input type="hidden" name="semester" value="<?= $sem ?>">
                  <button class="btn btn-sm" type="submit"><?= ui_icon('plus') ?>สร้างรายงาน</button>
                </form>
              <?php else: ?>
                <button class="btn btn-sm btn-line" type="button" disabled title="<?= h($roundSt['reason']) ?>">
                  <?= ui_icon('alert') ?><?= h($roundSt['label']) ?>
                </button>
              <?php endif; ?>
            <?php elseif ($repEditable): ?>
              <a class="btn btn-sm" href="report.php?id=<?= h(rawurlencode((string)$rep['report_id'])) ?>"><?= ui_icon('edit') ?>เขียนรายงานต่อ</a>
              <a class="btn btn-sm btn-line" href="print.php?id=<?= h(rawurlencode((string)$rep['report_id'])) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์</a>
            <?php else: ?>
              <a class="btn btn-sm btn-line" href="report.php?id=<?= h(rawurlencode((string)$rep['report_id'])) ?>&amp;tab=1"><?= ui_icon('eye') ?>เปิดดู</a>
              <a class="btn btn-sm btn-line" href="print.php?id=<?= h(rawurlencode((string)$rep['report_id'])) ?>" target="_blank"><?= ui_icon('report') ?>พิมพ์</a>
            <?php endif; ?>
          </div>
          <div class="doc-stack" aria-hidden="true">
            <div class="d-back"><span class="d-ln l"></span><span class="d-ln s"></span></div>
            <div class="d-front"><span class="d-ln l"></span><span class="d-ln s"></span></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($showQueue): ?>
<!-- รออนุมัติ -->
<section class="card d2-section" id="queue" aria-label="รออนุมัติ">
  <div class="card-head">
    <h2>รออนุมัติ <span class="count-pill"><?= count($queue) ?></span></h2>
  </div>
  <?php if (!$queue): ?>
    <div class="empty-state compact">
      <b>ไม่มีรายงานที่รออนุมัติ</b>
      <p>เมื่อครูส่งรายงาน รายการจะปรากฏที่นี่</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead><tr><th>ครู</th><th>กลุ่มสาระ</th><th>ภาคเรียนที่</th><th>ส่งเมื่อ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($queue as $row): ?>
        <tr>
          <td><?= h(teacher_name($row)) ?></td>
          <td><?= h($row['dept_name']) ?></td>
          <td><?= (int)($row['semester'] ?? 1) ?>/<?= (int)$row['academic_year'] ?></td>
          <td class="muted"><?= h(date_th($row['submitted_at'])) ?></td>
          <td><div class="row-actions"><a class="btn btn-sm" href="review.php?id=<?= h(rawurlencode((string)$row['report_id'])) ?>"><?= ui_icon('eye') ?>ตรวจ</a></div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canSeeSchool): ?>
<!-- 1. ภาพรวมทั้งโรงเรียน -->
<section class="d2-hero card" aria-label="ภาพรวมทั้งโรงเรียน">
  <div class="d2-hero__head">
    <div>
      <span class="d2-kicker">ภาพรวมทั้งโรงเรียน · ปีการศึกษา <?= $yearBe ?></span>
      <h2 class="d2-hero__title">สถานะการส่งรายงานการใช้หลักสูตรสถานศึกษา</h2>
      <p class="d2-hero__sub">
        รอบรับรายงาน <strong><?= h($roundWindowText) ?></strong>
        <span class="acy-status-pill acy-status-pill--sm acy-status-pill--<?= h($roundSt['code']) ?>"><?= h($roundSt['label']) ?></span>
      </p>
    </div>
    <div class="d2-hero__pct">
      <div class="d2-pct-num"><?= h(num($submitPct)) ?>%</div>
      <div class="d2-pct-lbl">ส่งแล้ว (<?= $submittedCnt ?>/<?= $expectedReports ?> ฉบับ)</div>
    </div>
  </div>

  <div class="d2-progress-bar" role="progressbar" aria-valuenow="<?= (int) round($submitPct) ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="d2-progress-fill d2-progress-fill--approved" style="width:<?= $approvePct ?>%" title="อนุมัติแล้ว <?= $approvedCnt ?> ฉบับ"></div>
    <div class="d2-progress-fill d2-progress-fill--pending" style="width:<?= max(0, $submitPct - $approvePct) ?>%" title="รออนุมัติ <?= $pendingCnt ?> ฉบับ"></div>
  </div>

  <div class="d2-kpi-grid">
    <div class="d2-kpi">
      <span class="d2-kpi__lbl">ครูทั้งหมด</span>
      <strong class="d2-kpi__val"><?= $totalTeachers ?></strong>
      <span class="d2-kpi__sub">ยังไม่ได้สร้าง <?= $notStarted ?> ฉบับ (<?= h($expectedNote) ?>)</span>
    </div>
    <div class="d2-kpi d2-kpi--muted">
      <span class="d2-kpi__lbl">ฉบับร่าง</span>
      <strong class="d2-kpi__val"><?= $draftCnt ?></strong>
      <span class="d2-kpi__sub">กำลังกรอกข้อมูล</span>
    </div>
    <div class="d2-kpi d2-kpi--amber">
      <span class="d2-kpi__lbl">รออนุมัติ</span>
      <strong class="d2-kpi__val"><?= $pendingCnt ?></strong>
      <span class="d2-kpi__sub">รอผู้อนุมัติตรวจ</span>
    </div>
    <div class="d2-kpi d2-kpi--pink">
      <span class="d2-kpi__lbl">ส่งคืนแก้ไข</span>
      <strong class="d2-kpi__val"><?= $revisionCnt ?></strong>
      <span class="d2-kpi__sub">รอครูแก้ไข</span>
    </div>
    <div class="d2-kpi d2-kpi--green">
      <span class="d2-kpi__lbl">อนุมัติแล้ว</span>
      <strong class="d2-kpi__val"><?= $approvedCnt ?></strong>
      <span class="d2-kpi__sub">คิดเป็น <?= h(num($approvePct)) ?>%</span>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($canSeeSchool): ?>
<!-- ความคืบหน้าการส่งรายงาน -->
<section class="card d2-section" aria-label="ความคืบหน้าการส่งรายงาน">
  <div class="card-head">
    <h2>ความคืบหน้าการส่งรายงานแยกตามกลุ่มสาระฯ / กลุ่มงาน</h2>
    <?php if ($isManager): ?>
      <a class="link-arrow" href="review_list.php?year_be=<?= $yearBe ?>">ดูรายการทั้งหมด <?= ui_icon('arrow') ?></a>
    <?php endif; ?>
  </div>

  <div class="table-scroll">
    <table class="data-table d2-table">
      <thead>
        <tr>
          <th>กลุ่มสาระการเรียนรู้ / กลุ่มงาน</th>
          <th class="num">ครูทั้งหมด</th>
          <th class="num">ฉบับร่าง</th>
          <th class="num">รออนุมัติ</th>
          <th class="num">ส่งคืนแก้ไข</th>
          <th class="num">อนุมัติแล้ว</th>
          <th style="min-width:190px">ความคืบหน้า (ส่งแล้ว)</th>
          <?php if ($isManager): ?>
            <th class="rl-actions">จัดการ</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($deptProgress as $dp):
        $tCnt   = (int) $dp['teacher_cnt'];
        $dDraft = (int) $dp['draft_cnt'];
        $dPend  = (int) $dp['pending_cnt'];
        $dRev   = (int) $dp['revision_cnt'];
        $dApp   = (int) $dp['approved_cnt'];
        $dSub   = $dPend + $dApp;
        $dExpected = (int)($dp['expected_cnt'] ?? ($tCnt * $semCount));
        $dPct   = $dExpected > 0 ? round(($dSub / $dExpected) * 100, 1) : 0.0;
      ?>
        <tr>
          <td>
            <strong><?= h(dept_full_label((string) $dp['dept_name'], (string) $dp['dept_id'])) ?></strong>
          </td>
          <td class="num"><?= $tCnt ?></td>
          <td class="num"><?= $dDraft ?></td>
          <td class="num"><?= $dPend > 0 ? '<strong class="d2-txt-amber">' . $dPend . '</strong>' : '0' ?></td>
          <td class="num"><?= $dRev > 0 ? '<strong class="d2-txt-pink">' . $dRev . '</strong>' : '0' ?></td>
          <td class="num"><?= $dApp > 0 ? '<strong class="d2-txt-green">' . $dApp . '</strong>' : '0' ?></td>
          <td>
            <div class="d2-mini-prog">
              <div class="d2-mini-prog__track">
                <div class="d2-mini-prog__fill" style="width:<?= $dPct ?>%"></div>
              </div>
              <span class="d2-mini-prog__txt"><?= $dSub ?>/<?= $dExpected ?> ฉบับ (<?= h(num($dPct)) ?>%)</span>
            </div>
          </td>
          <?php if ($isManager): ?>
            <td class="rl-actions">
              <a class="btn btn-sm btn-line" href="review_list.php?year_be=<?= $yearBe ?>&amp;dept_id=<?= h(rawurlencode((string) $dp['dept_id'])) ?>">ดูรายงาน</a>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($showOwnWork): ?>
<!-- รายงานย้อนหลัง (เฉพาะที่อนุมัติแล้ว เปิดดู/พิมพ์ได้อย่างเดียว) -->
<section class="card d2-section" aria-label="รายงานย้อนหลัง">
  <div class="card-head">
    <h2>รายงานย้อนหลัง</h2>
    <span class="muted"><?= count($approvedMine) ?> ฉบับ · เฉพาะรายงานที่อนุมัติแล้ว</span>
  </div>
  <?php if (!$approvedMine): ?>
    <div class="empty-state compact">
      <b>ไม่มีรายงานย้อนหลัง</b>
      <p>รายงานที่ได้รับอนุมัติแล้วจะแสดงที่นี่</p>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead><tr><th>ปีการศึกษา</th><th>ภาคเรียนที่</th><th>สถานะ</th><th>อนุมัติเมื่อ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($approvedMine as $m): ?>
        <tr>
          <td><b><?= (int)$m['academic_year'] ?></b></td>
          <td><b><?= (int)($m['semester'] ?? 1) ?></b></td>
          <td><?= badge((string)$m['status']) ?></td>
          <td class="muted"><?= h(date_th($m['approved_at'] ?? null)) ?></td>
          <td><div class="row-actions">
            <a class="btn btn-sm btn-line" href="report.php?id=<?= h(rawurlencode((string)$m['report_id'])) ?>&amp;tab=1">เปิดดู</a>
            <a class="btn btn-sm btn-line" href="print.php?id=<?= h(rawurlencode((string)$m['report_id'])) ?>" target="_blank">พิมพ์</a>
          </div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($shortcuts): ?>
<!-- เมนูลัด -->
<section class="card d2-section" aria-label="<?= $isAdmin ? 'เมนูสำหรับผู้ดูแลระบบ' : 'ทางลัด' ?>">
  <div class="card-head">
    <h2><?= $isAdmin ? 'เมนูสำหรับผู้ดูแลระบบ' : 'ทางลัด' ?></h2>
    <span class="muted"><?= $isAdmin ? 'สิทธิ์ผู้ดูแลระบบ (ADMIN)' : 'เมนูที่บัญชีของคุณใช้งานได้' ?></span>
  </div>

  <div class="d2-menu-grid">
    <?php foreach ($shortcuts as [$href, $ico, $title, $desc]): ?>
      <a class="d2-menu-card" href="<?= h($href) ?>">
        <span class="d2-menu-card__ico"><?= ui_icon($ico) ?></span>
        <span class="d2-menu-card__body">
          <strong><?= h($title) ?></strong>
          <small><?= h($desc) ?></small>
        </span>
        <?= ui_icon('arrow', 'ico d2-menu-card__arrow') ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($showOwnWork): ?>
<div class="session-modal" id="semConfirmModal" hidden>
  <div class="session-modal__card" role="dialog" aria-modal="true"
       aria-labelledby="semConfirmTitle" aria-describedby="semConfirmText">
    <span class="session-modal__icon" aria-hidden="true">!</span>
    <h3 id="semConfirmTitle">ยืนยันการงดจัดทำรายงาน</h3>
    <p id="semConfirmText"></p>
    <div class="session-modal__actions">
      <button type="button" class="btn btn-line" id="semConfirmCancel">ยกเลิก</button>
      <button type="button" class="btn" id="semConfirmOk">ยืนยันงดจัดทำรายงาน</button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('semConfirmModal');
  if (!modal) return;
  var titleEl = document.getElementById('semConfirmTitle');
  var textEl  = document.getElementById('semConfirmText');
  var btnOk   = document.getElementById('semConfirmOk');
  var btnCancel = document.getElementById('semConfirmCancel');
  var pendingForm = null;

  function closeModal() {
    modal.hidden = true;
    pendingForm = null;
  }

  document.querySelectorAll('.mr-sem-form[data-confirm-text]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      pendingForm = form;
      titleEl.textContent = form.getAttribute('data-confirm-title') || 'ยืนยันรายการ';
      textEl.textContent  = form.getAttribute('data-confirm-text') || '';
      modal.hidden = false;
      btnCancel.focus();
    });
  });

  btnOk.addEventListener('click', function () {
    if (!pendingForm) return;
    var f = pendingForm;
    pendingForm = null;
    modal.hidden = true;
    f.submit();
  });
  btnCancel.addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeModal();
  });
})();
</script>
<?php endif; ?>
<?php page_foot();
