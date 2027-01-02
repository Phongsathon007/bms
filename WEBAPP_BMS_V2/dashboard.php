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

// หน้าหลักไม่มีฟอร์มสำหรับบทบาทอื่น - กัน POST ที่ไม่ใช่ ADMIN
if (!$isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    error_page(403, 'ไม่อนุญาตให้ทำรายการนี้', 'หน้าหลักไม่มีรายการที่บัญชีของคุณส่งได้', $user);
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
// (ยังไม่รายงาน / DRAFT / PENDING / REVISION / APPROVED) โดยใช้สีตามสถานะบนการ์ด
$workItems = [];
$editableReports = [];
$missingSems = [];
foreach ([1, 2] as $sem) {
    $rep = $currentBySem[$sem];
    $workItems[] = ['semester' => $sem, 'report' => $rep];
    if (!$rep) {
        $missingSems[] = $sem;
        continue;
    }
    if ($rep['status'] === 'REVISION' || ($rep['status'] === 'DRAFT' && $roundSt['open'])) {
        $editableReports[] = $rep;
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
          WHERE r.status = 'PENDING' AND r.academic_year = ?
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
if ($canSeeSchool) {
$totalTeachers = (int) scalar('SELECT COUNT(*) FROM TBTeacher');
$schoolRow = one(
    "SELECT COUNT(*) AS total_reports,
            COALESCE(SUM(status = 'DRAFT'), 0) AS draft_cnt,
            COALESCE(SUM(status = 'PENDING'), 0) AS pending_cnt,
            COALESCE(SUM(status = 'REVISION'), 0) AS revision_cnt,
            COALESCE(SUM(status = 'APPROVED'), 0) AS approved_cnt
       FROM TBReport
      WHERE academic_year = ?",
    [$yearBe]
) ?? [];

$totalReports = (int) ($schoolRow['total_reports'] ?? 0);
$draftCnt     = (int) ($schoolRow['draft_cnt'] ?? 0);
$pendingCnt   = (int) ($schoolRow['pending_cnt'] ?? 0);
$revisionCnt  = (int) ($schoolRow['revision_cnt'] ?? 0);
$approvedCnt  = (int) ($schoolRow['approved_cnt'] ?? 0);
$submittedCnt = $pendingCnt + $approvedCnt;
// 1 ครู = 2 รายงาน/ปี (ภาคเรียนที่ 1 และ 2)
$expectedReports = $totalTeachers * 2;
$notStarted   = max(0, $expectedReports - $totalReports);
$submitPct    = $expectedReports > 0 ? round(($submittedCnt / $expectedReports) * 100, 1) : 0.0;
$approvePct   = $expectedReports > 0 ? round(($approvedCnt / $expectedReports) * 100, 1) : 0.0;

// ความคืบหน้าแยกตามกลุ่มสาระการเรียนรู้ / กลุ่มงาน
$deptProgress = all(
    "SELECT d.dept_id, d.dept_name,
            COUNT(DISTINCT t.teacher_id) AS teacher_cnt,
            COUNT(DISTINCT r.report_id) AS report_cnt,
            COALESCE(SUM(r.status = 'DRAFT'), 0) AS draft_cnt,
            COALESCE(SUM(r.status = 'PENDING'), 0) AS pending_cnt,
            COALESCE(SUM(r.status = 'REVISION'), 0) AS revision_cnt,
            COALESCE(SUM(r.status = 'APPROVED'), 0) AS approved_cnt
       FROM TBDepartment d
       LEFT JOIN TBTeacher t ON t.dept_id = d.dept_id
       LEFT JOIN TBReport r  ON r.teacher_id = t.teacher_id AND r.academic_year = ?
      GROUP BY d.dept_id, d.dept_name
      ORDER BY d.dept_id",
    [$yearBe]
);
}

$displayName = trim(teacher_name($user));
if ($displayName === '') {
    $displayName = (string) ($user['username'] ?? '');
}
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
    <span class="eyebrow"><?= $canSeeSchool ? 'ภาพรวมทั้งโรงเรียน' : 'รายงานของฉัน' ?> · ปีการศึกษา <?= $yearLabel ?><?= !empty($user['dept_name']) ? ' · ' . h(dept_full_label($user['dept_name'], $user['dept_id'] ?? '')) : '' ?></span>
    <h1 class="d2-greeting"><?= $greetingHtml ?></h1>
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
    <span class="muted">ปีการศึกษา <?= (int)$yearBe ?> · ภาคเรียนที่ 1 และ 2</span>
  </div>
  <div class="mr-body">
    <div class="mr-grid">
      <?php foreach ($workItems as $wi):
        $sem = (int)$wi['semester'];
        $rep = $wi['report'];
        $statusRaw = $rep ? (string)$rep['status'] : 'NOTYET';
        $stKey = strtolower($statusRaw); // approved / pending / draft / revision / notyet
        $repEditable = $rep && ($statusRaw === 'REVISION' || ($statusRaw === 'DRAFT' && $roundSt['open']));
        ?>
        <article class="mr-card" data-status="<?= h($stKey) ?>">
          <div class="mr-top">
            <div>
              <div class="mr-kicker">ภาคเรียนที่</div>
              <h3 class="mr-title"><?= $sem ?>/<?= (int)$yearBe ?></h3>
            </div>
            <?= $rep ? badge($statusRaw) : '<span class="badge st-notyet">ยังไม่รายงาน</span>' ?>
          </div>
          <div class="mr-meta">
            <?php if (!$rep): ?>
              <div>สถานะ<strong>ยังไม่ได้สร้างรายงานภาคเรียนที่ <?= $sem ?></strong></div>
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
              <?php if ($roundSt['open']): ?>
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
      <span class="d2-kpi__sub">ยังไม่ได้สร้าง <?= $notStarted ?> ฉบับ (2 ภาคเรียน/คน)</span>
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
        $dExpected = $tCnt * 2;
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
<?php page_foot();
