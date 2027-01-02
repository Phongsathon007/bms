<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!can_view_summary($user)) {
    error_page(
        403,
        'หน้านี้สำหรับผู้ดูแลระบบ เจ้าหน้าที่งานหลักสูตร และผู้บริหาร',
        'บัญชีของคุณไม่มีสิทธิ์เข้าถึงรายงานสรุป',
        $user
    );
}

/** ลิงก์หน้ารายงานสรุปพร้อมพารามิเตอร์ที่กำหนด */
function summary_url(array $params): string
{
    $clean = [];
    foreach ($params as $k => $v) {
        $v = trim((string)$v);
        if ($v !== '') {
            $clean[$k] = $v;
        }
    }
    return 'summary.php' . ($clean ? '?' . http_build_query($clean) : '');
}

/** ตัวเลขแบบตัดศูนย์ท้ายทศนิยม */
function sum_fmt($v, int $dec = 2): string
{
    $s = number_format((float)$v, $dec, '.', '');
    if (str_contains($s, '.')) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return ($s === '' || $s === '-0') ? '0' : $s;
}

/** ค่าเริ่มต้นของชุดตัวชี้วัด */
function sum_empty_bucket(): array
{
    return [
        'total_teachers'       => 0,
        'approved_teachers'    => 0,
        'major_match'          => 0,
        'subject_rows'         => 0,
        'basic_rows'           => 0,
        'extra_rows'           => 0,
        'unit_sum'             => 0,
        'plan_sum'             => 0,
        'hour_sum'             => 0.0,
        'credit_sum'           => 0.0,
        'room_sum'             => 0,
        'period_sum'           => 0.0,
        'activity_sum'         => 0,
        'agency_sum'           => 0,
        'coach_buddy_sum'      => 0,
        'chair_sum'            => 0,
        'supervision_sum'      => 0,
        'training_times'       => 0,
        'training_hours'       => 0.0,
        'avg_periods'          => 0.0,
        'avg_training_hours'   => 0.0,
    ];
}

function sum_text_or_dash($text): string
{
    $text = trim((string)$text);
    return $text !== '' ? nl2br(h($text)) : '<span class="muted">-</span>';
}

/** ตัวเลขเดี่ยวในตารางสรุป: เลขศูนย์แสดงจางกว่าเพื่อลดความรก */
function sum_count_html(int $n): string
{
    return $n === 0 ? '<span class="sum-zero">0</span>' : (string)$n;
}

/** สัดส่วน เช่น 1 / 2 */
function sum_ratio_html(int $done, int $total): string
{
    $doneHtml = $done === 0 ? '<span class="sum-zero">0</span>' : '<b>' . $done . '</b>';
    return '<span class="sum-ratio">' . $doneHtml . '<span class="sum-of">/ ' . $total . '</span></span>';
}

/** ค่าหลัก + หน่วย + คำอธิบายย่อย (บรรทัดถัดไป) */
function sum_value_html(string $main, string $sub = '', bool $zero = false, string $unit = ''): string
{
    if ($zero) {
        return '<span class="sum-zero">0</span>';
    }
    $html = '<b>' . h($main) . '</b>';
    if ($unit !== '') {
        $html .= ' <span class="sum-unit">' . h($unit) . '</span>';
    }
    if ($sub !== '') {
        $html .= '<span class="sum-inline-sub">' . h($sub) . '</span>';
    }
    return $html;
}

$years = year_options();
$yearBe = (int)($_GET['year_be'] ?? 0);
if (!in_array($yearBe, $years, true)) {
    $yearBe = active_year();
}

$depts = all('SELECT dept_id, dept_name, dept_head_id FROM TBDepartment ORDER BY dept_id');
$deptMap = [];
foreach ($depts as $d) {
    $deptMap[(string)$d['dept_id']] = $d;
}

$deptId = trim((string)($_GET['dept_id'] ?? ''));
if ($deptId === '' || !isset($deptMap[$deptId])) {
    $deptId = $depts ? (string)$depts[0]['dept_id'] : '';
}

$tab = (string)($_GET['tab'] ?? 'school');
if (!in_array($tab, ['school', 'dept', 'tracking'], true)) {
    $tab = 'school';
}

// ภาคเรียนที่ต้องจัดทำรายงานของปีที่เลือก (ใช้คำนวณยอดต้องทำ/ความคืบหน้า)
$requiredSems = year_required_semesters($yearBe);
$semCount     = count($requiredSems);
$semNote      = $semCount === 2
    ? '2 ภาคเรียน/คน'
    : ($semCount === 1 ? '1 ภาคเรียน/คน · ' . semesters_label($requiredSems) : 'ไม่ต้องจัดทำรายงาน');

/* ---------- ข้อมูลตั้งต้น ---------- */
$teacherCounts = [];
foreach (all('SELECT dept_id, COUNT(*) AS cnt FROM TBTeacher GROUP BY dept_id') as $row) {
    $teacherCounts[(string)$row['dept_id']] = (int)$row['cnt'];
}

$reports = all(
    'SELECT r.report_id, r.teacher_id, r.status, r.semester, r.submitted_at, r.approved_at, r.approved_by,
            t.prefix, t.gender, t.teacher_name, t.dept_id, t.eduTF, t.hire_date
       FROM TBReport r
       JOIN TBTeacher t ON t.teacher_id = r.teacher_id
      WHERE r.academic_year = ?
      ORDER BY t.teacher_name, t.teacher_id, r.semester',
    [$yearBe]
);

// รายงานทั้งหมดของครูแต่ละคน และรายงานที่อนุมัติแล้ว (ใช้สรุปผลรายปี)
$reportsByTeacher = [];
$approvedByTeacher = [];
foreach ($reports as $rep) {
    $did = (string)$rep['dept_id'];
    $tid = (string)$rep['teacher_id'];
    $reportsByTeacher[$did][$tid][] = $rep;
    if ((string)$rep['status'] === 'APPROVED') {
        $approvedByTeacher[$did][$tid][] = $rep;
    }
}

/* ---------- ข้อมูลประกอบของรายงานที่อนุมัติแล้ว ---------- */
$teachByReport = [];
foreach (all(
    'SELECT tt.report_id, tt.teaching_id, tt.subject_id, tt.class_level,
            tt.room_times, tt.period_times,
            s.subject_type_id, s.unit_times, s.plan_times, s.total_hours, s.credits
       FROM TBTeaching tt
       JOIN TBReport r  ON r.report_id = tt.report_id
       JOIN TBSubject s ON s.subject_id = tt.subject_id
      WHERE r.academic_year = ? AND r.status = ?
      ORDER BY tt.report_id, tt.teaching_id',
    [$yearBe, 'APPROVED']
) as $t) {
    $teachByReport[(string)$t['report_id']][] = $t;
}

$actByReport = [];
foreach (all(
    'SELECT a.report_id,
            COALESCE(SUM(a.activity_1), 0) AS act1,
            COALESCE(SUM(a.activity_2), 0) AS act2,
            COALESCE(SUM(a.activity_3), 0) AS act3
       FROM TBActivity a
       JOIN TBReport r ON r.report_id = a.report_id
      WHERE r.academic_year = ? AND r.status = ?
      GROUP BY a.report_id',
    [$yearBe, 'APPROVED']
) as $a) {
    $actByReport[(string)$a['report_id']] = (int)$a['act1'] + (int)$a['act2'] + (int)$a['act3'];
}

$supByReport = [];
foreach (all(
    'SELECT s.report_id,
            COALESCE(SUM(s.agency_times), 0) AS agency_times,
            COALESCE(SUM(s.coach_buddy_times), 0) AS coach_buddy_times,
            COALESCE(SUM(s.chair_times), 0) AS chair_times
       FROM TBSupervision s
       JOIN TBReport r ON r.report_id = s.report_id
      WHERE r.academic_year = ? AND r.status = ?
      GROUP BY s.report_id',
    [$yearBe, 'APPROVED']
) as $s) {
    $supByReport[(string)$s['report_id']] = [
        'agency'      => (int)$s['agency_times'],
        'coach_buddy' => (int)$s['coach_buddy_times'],
        'chair'       => (int)$s['chair_times'],
    ];
}

$semByReport = [];
foreach (all(
    'SELECT sm.report_id,
            COALESCE(SUM(sm.training_times), 0) AS training_times,
            COALESCE(SUM(sm.training_hours), 0) AS training_hours
       FROM TBSeminar sm
       JOIN TBReport r ON r.report_id = sm.report_id
      WHERE r.academic_year = ? AND r.status = ?
      GROUP BY sm.report_id',
    [$yearBe, 'APPROVED']
) as $sm) {
    $semByReport[(string)$sm['report_id']] = [
        'times' => (int)$sm['training_times'],
        'hours' => (float)$sm['training_hours'],
    ];
}

$reflByReport = [];
foreach (all(
    'SELECT rf.report_id, rf.success, rf.problem, rf.solution, rf.suggestion
       FROM TBReflection rf
       JOIN TBReport r ON r.report_id = rf.report_id
      WHERE r.academic_year = ? AND r.status = ?',
    [$yearBe, 'APPROVED']
) as $rf) {
    $reflByReport[(string)$rf['report_id']] = $rf;
}

/* ---------- สรุปตามกลุ่มสาระ ---------- */
$deptBuckets = [];
$school = sum_empty_bucket();
$school['subject_group_approved'] = 0;
$school['subject_group_reports'] = 0;

foreach ($depts as $d) {
    $did = (string)$d['dept_id'];
    $b = sum_empty_bucket();
    $b['dept_id']     = $did;
    $b['dept_name']   = (string)$d['dept_name'];
    $b['is_guidance'] = is_guidance_dept($did, (string)$d['dept_name']);
    $b['total_teachers'] = $teacherCounts[$did] ?? 0;
    $b['teachers'] = [];
    $b['approved_reports'] = 0;
    $approvedTeachers = $approvedByTeacher[$did] ?? [];

    foreach ($approvedTeachers as $tid => $reps) {
        // รวมข้อมูลจากรายงานที่อนุมัติแล้วทุกภาคเรียนของครูคนนี้ (1 แถวต่อครู เหมือนเดิม)
        $rep = $reps[0];
        $b['approved_teachers']++;
        $b['approved_reports'] += count($reps);
        if ((int)($rep['eduTF'] ?? 1) === 1) {
            $b['major_match']++;
        }

        $subjectCnt = 0;
        $units = 0;
        $plans = 0;
        $hours = 0.0;
        $credits = 0.0;
        $rooms = 0;
        $periods = 0.0;
        $actTotal = 0;
        $supAgency = 0;
        $supCoach = 0;
        $supChair = 0;
        $trainTimes = 0;
        $trainHours = 0.0;
        $reflParts = [
            'success'    => [],
            'problem'    => [],
            'solution'   => [],
            'suggestion' => [],
        ];

        foreach ($reps as $repItem) {
            $rid = (string)$repItem['report_id'];
            $rSem = (int)($repItem['semester'] ?? 1);

            if (!$b['is_guidance']) {
                foreach ($teachByReport[$rid] ?? [] as $t) {
                    $subjectCnt++;
                    if ((string)($t['subject_type_id'] ?? 'ST01') === 'ST01') {
                        $b['basic_rows']++;
                    } else {
                        $b['extra_rows']++;
                    }
                    $units   += (int)$t['unit_times'];
                    $plans   += (int)$t['plan_times'];
                    $hours   += (float)$t['total_hours'];
                    $credits += (float)$t['credits'];
                    $rooms   += (int)$t['room_times'];
                    $periods += (float)$t['period_times'] * (int)$t['room_times'];
                }
            }

            $actTotal += (int)($actByReport[$rid] ?? 0);

            $sup = $supByReport[$rid] ?? ['agency' => 0, 'coach_buddy' => 0, 'chair' => 0];
            $supAgency += $sup['agency'];
            $supCoach  += $sup['coach_buddy'];
            $supChair  += $sup['chair'];

            $sem = $semByReport[$rid] ?? ['times' => 0, 'hours' => 0.0];
            $trainTimes += $sem['times'];
            $trainHours += $sem['hours'];

            // รวบรวมข้อความสะท้อนผลจากทุกภาคเรียนที่มีข้อมูล (ไม่ให้แถวว่างของอีกภาคเรียนทับข้อมูลเดิม)
            if (isset($reflByReport[$rid])) {
                foreach (['success', 'problem', 'solution', 'suggestion'] as $rfCol) {
                    $rfText = trim((string)($reflByReport[$rid][$rfCol] ?? ''));
                    if ($rfText !== '') {
                        $reflParts[$rfCol][$rSem] = $rfText;
                    }
                }
            }
        }

        $refl = [];
        foreach ($reflParts as $rfCol => $bySem) {
            $uniq = array_unique(array_values($bySem));
            if (!$bySem) {
                $refl[$rfCol] = '';
            } elseif (count($uniq) === 1) {
                $refl[$rfCol] = (string)reset($uniq);
            } else {
                $chunks = [];
                foreach ($bySem as $semNo => $txt) {
                    $chunks[] = 'ภาคเรียนที่ ' . (int)$semNo . ': ' . $txt;
                }
                $refl[$rfCol] = implode("\n\n", $chunks);
            }
        }

        $supTotal = $supAgency + $supCoach + $supChair;
        if (!$b['is_guidance']) {
            $b['subject_rows'] += $subjectCnt;
            $b['unit_sum']     += $units;
            $b['plan_sum']     += $plans;
            $b['hour_sum']     += $hours;
            $b['credit_sum']   += $credits;
            $b['room_sum']     += $rooms;
            $b['period_sum']   += $periods;
        }
        $b['activity_sum']    += $actTotal;
        $b['agency_sum']      += $supAgency;
        $b['coach_buddy_sum'] += $supCoach;
        $b['chair_sum']       += $supChair;
        $b['supervision_sum'] += $supTotal;
        $b['training_times']  += $trainTimes;
        $b['training_hours']  += $trainHours;

        $b['teachers'][] = [
            'report_id'       => (string)$rep['report_id'],
            'teacher_id'      => (string)$tid,
            'full_name'       => teacher_name($rep),
            'experience'      => experience_from_year($yearBe, $rep['hire_date'] ?? null),
            'edu_match'       => (int)($rep['eduTF'] ?? 1) === 1,
            'subject_cnt'     => $subjectCnt,
            'unit_sum'        => $units,
            'plan_sum'        => $plans,
            'room_sum'        => $rooms,
            'period_sum'      => $periods,
            'activity_sum'    => $actTotal,
            'supervision_sum' => $supTotal,
            'training_times'  => $trainTimes,
            'training_hours'  => $trainHours,
            'success'         => (string)($refl['success'] ?? ''),
            'problem'         => (string)($refl['problem'] ?? ''),
            'solution'        => (string)($refl['solution'] ?? ''),
            'suggestion'      => (string)($refl['suggestion'] ?? ''),
        ];
    }

    $b['avg_periods'] = (!$b['is_guidance'] && $b['approved_reports'] > 0)
        ? round($b['period_sum'] / $b['approved_reports'], 2)
        : 0.0;
    $b['avg_training_hours'] = $b['approved_teachers'] > 0
        ? round($b['training_hours'] / $b['approved_teachers'], 2)
        : 0.0;

    $deptBuckets[$did] = $b;

    foreach ([
        'total_teachers', 'approved_teachers', 'major_match', 'subject_rows',
        'basic_rows', 'extra_rows', 'unit_sum', 'plan_sum', 'hour_sum',
        'credit_sum', 'room_sum', 'period_sum', 'activity_sum', 'agency_sum',
        'coach_buddy_sum', 'chair_sum', 'supervision_sum', 'training_times',
        'training_hours',
    ] as $key) {
        $school[$key] += $b[$key];
    }
    if (!$b['is_guidance']) {
        $school['subject_group_approved'] += $b['approved_teachers'];
        $school['subject_group_reports'] += (int)$b['approved_reports'];
    }
}

$school['avg_periods'] = $school['subject_group_reports'] > 0
    ? round($school['period_sum'] / $school['subject_group_reports'], 2)
    : 0.0;
$school['avg_training_hours'] = $school['approved_teachers'] > 0
    ? round($school['training_hours'] / $school['approved_teachers'], 2)
    : 0.0;

/* ---------- ติดตามสถานะการส่ง (ทุกสถานะ) ---------- */
$tracking = [];
$trackTotal = [
    'teachers'    => 0,
    'not_started' => 0,
    'DRAFT'       => 0,
    'PENDING'     => 0,
    'REVISION'    => 0,
    'APPROVED'    => 0,
];
$deptExpectedCounts = [];
foreach (all('SELECT teacher_id, dept_id FROM TBTeacher') as $tRow) {
    $did = (string)$tRow['dept_id'];
    $tid = (string)$tRow['teacher_id'];
    $deptExpectedCounts[$did] = ($deptExpectedCounts[$did] ?? 0) + count(teacher_required_semesters($yearBe, $tid));
}
$trackExpectedTotal = 0;
foreach ($depts as $d) {
    $did = (string)$d['dept_id'];
    $total = $teacherCounts[$did] ?? 0;
    $expected = $deptExpectedCounts[$did] ?? ($total * $semCount);
    $trackExpectedTotal += $expected;
    // นับจำนวนรายงานจริงแยกตามสถานะ (เฉพาะภาคเรียนที่ครูต้องจัดทำรายงาน)
    $st = ['DRAFT' => 0, 'PENDING' => 0, 'REVISION' => 0, 'APPROVED' => 0, 'total' => 0];
    foreach ($reportsByTeacher[$did] ?? [] as $tid => $reps) {
        $tReqSems = teacher_required_semesters($yearBe, (string)$tid);
        foreach ($reps as $rep) {
            if (!in_array((int)($rep['semester'] ?? 1), $tReqSems, true)) {
                continue;
            }
            $statusKey = (string)$rep['status'];
            if (isset($st[$statusKey])) {
                $st[$statusKey]++;
            }
            $st['total']++;
        }
    }
    $notStarted = max(0, $expected - (int)$st['total']);
    $pct = $expected > 0 ? round(((int)$st['APPROVED'] / $expected) * 100, 1) : 0.0;

    $tracking[] = [
        'dept_id'     => $did,
        'dept_name'   => (string)$d['dept_name'],
        'teachers'    => $total,
        'not_started' => $notStarted,
        'DRAFT'       => (int)$st['DRAFT'],
        'PENDING'     => (int)$st['PENDING'],
        'REVISION'    => (int)$st['REVISION'],
        'APPROVED'    => (int)$st['APPROVED'],
        'pct'         => $pct,
    ];

    $trackTotal['teachers']    += $total;
    $trackTotal['not_started'] += $notStarted;
    $trackTotal['DRAFT']       += (int)$st['DRAFT'];
    $trackTotal['PENDING']     += (int)$st['PENDING'];
    $trackTotal['REVISION']    += (int)$st['REVISION'];
    $trackTotal['APPROVED']    += (int)$st['APPROVED'];
}
$trackExpected = $trackExpectedTotal;
$trackTotal['pct'] = $trackExpected > 0
    ? round(($trackTotal['APPROVED'] / $trackExpected) * 100, 1)
    : 0.0;

$selectedDept = $deptId !== '' ? ($deptBuckets[$deptId] ?? null) : null;

page_head('รายงานสรุป', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สรุปรายปี · ปีการศึกษา <?= h((string)$yearBe) ?></span>
    <h1>รายงานสรุป</h1>
    <p class="page-sub">สรุปผลการใช้หลักสูตรสถานศึกษาและติดตามสถานะการส่งรายงาน เฉพาะรายงานที่อนุมัติแล้ว</p>
  </div>
  <div class="page-actions">
    <form class="sum-year-form" method="get" action="summary.php">
      <input type="hidden" name="tab" value="<?= h($tab) ?>">
      <?php if ($tab === 'dept' && $deptId !== ''): ?>
        <input type="hidden" name="dept_id" value="<?= h($deptId) ?>">
      <?php endif; ?>
      <label for="sum-year">ปีการศึกษา</label>
      <select id="sum-year" name="year_be" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int)$y ?>" <?= (int)$y === $yearBe ? 'selected' : '' ?>><?= (int)$y ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <a class="btn" href="summary_print.php?year_be=<?= (int)$yearBe ?>" target="_blank" rel="noopener">
      <?= ui_icon('report') ?>พิมพ์ PDF
    </a>
  </div>
</div>

<nav class="tabs" aria-label="มุมมองรายงานสรุป">
  <a class="<?= $tab === 'school' ? 'on' : '' ?>" href="<?= h(summary_url(['year_be' => $yearBe, 'tab' => 'school'])) ?>">
    <span class="tab-num">1</span><span>ภาพรวมทั้งโรงเรียน</span>
  </a>
  <a class="<?= $tab === 'dept' ? 'on' : '' ?>" href="<?= h(summary_url(['year_be' => $yearBe, 'tab' => 'dept', 'dept_id' => $deptId])) ?>">
    <span class="tab-num">2</span><span>ระดับกลุ่มสาระ</span>
  </a>
  <a class="<?= $tab === 'tracking' ? 'on' : '' ?>" href="<?= h(summary_url(['year_be' => $yearBe, 'tab' => 'tracking'])) ?>">
    <span class="tab-num">3</span><span>ติดตามสถานะการส่ง</span>
  </a>
</nav>

<?php if ($tab === 'school'): ?>
  <div class="stat-grid">
    <div class="stat">
      <span class="stat-icon"><?= ui_icon('user') ?></span>
      <span class="stat-body">
        <span class="stat-label">ครูที่อนุมัติแล้ว</span>
        <span class="stat-value"><?= (int)$school['approved_teachers'] ?> <small class="muted" style="font-size:.72rem;font-weight:500">/ <?= (int)$school['total_teachers'] ?> คน</small></span>
        <span class="stat-foot">คิดเป็น <?= h(sum_fmt($school['total_teachers'] > 0 ? round(($school['approved_teachers'] / $school['total_teachers']) * 100, 1) : 0, 1)) ?>% ของครูทั้งหมด</span>
      </span>
    </div>
    <div class="stat">
      <span class="stat-icon"><?= ui_icon('list') ?></span>
      <span class="stat-body">
        <span class="stat-label">รายการวิชาที่สอนรวม</span>
        <span class="stat-value"><?= (int)$school['subject_rows'] ?></span>
        <span class="stat-foot">พื้นฐาน <?= (int)$school['basic_rows'] ?> · เพิ่มเติม <?= (int)$school['extra_rows'] ?></span>
      </span>
    </div>
    <div class="stat">
      <span class="stat-icon"><?= ui_icon('clock') ?></span>
      <span class="stat-body">
        <span class="stat-label">ภาระงานสอนเฉลี่ย</span>
        <span class="stat-value"><?= h(sum_fmt($school['avg_periods'])) ?></span>
        <span class="stat-foot">คาบ/สัปดาห์/ฉบับ</span>
      </span>
    </div>
    <div class="stat">
      <span class="stat-icon"><?= ui_icon('calendar') ?></span>
      <span class="stat-body">
        <span class="stat-label">ชั่วโมงอบรมเฉลี่ย</span>
        <span class="stat-value"><?= h(sum_fmt($school['avg_training_hours'])) ?></span>
        <span class="stat-foot">ชม./คน · รวม <?= h(sum_fmt($school['training_hours'])) ?> ชม.</span>
      </span>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h2><?= ui_icon('chart') ?>ตัวชี้วัดแยกตามกลุ่มสาระการเรียนรู้</h2>
    </div>
    <?php if (!$depts): ?>
      <div class="empty-state compact"><b>ยังไม่มีข้อมูลกลุ่มสาระการเรียนรู้</b></div>
    <?php else: ?>
      <div class="table-scroll sum-scroll">
        <table class="data-table sum-table sum-table--school">
          <colgroup>
            <col style="width:16%">
            <col style="width:9%">
            <col style="width:7%">
            <col style="width:8%">
            <col style="width:8%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:12%">
            <col style="width:7%">
            <col style="width:6%">
            <col style="width:9%">
          </colgroup>
          <thead>
            <tr>
              <th>กลุ่มสาระการเรียนรู้</th>
              <th class="sum-num">ครูที่อนุมัติ<span class="sum-th-sub">/ ครูทั้งหมด (คน)</span></th>
              <th class="sum-num">ตรงเอก</th>
              <th class="sum-num">วิชา<br>พื้นฐาน</th>
              <th class="sum-num">วิชา<br>เพิ่มเติม</th>
              <th class="sum-num">หน่วย<br>การเรียนรู้</th>
              <th class="sum-num">แผน<br>การสอน</th>
              <th class="sum-num">คาบสอน<span class="sum-th-sub">ต่อสัปดาห์ · เฉลี่ย/ฉบับ</span></th>
              <th class="sum-num">กิจกรรม<span class="sum-th-sub">รายการ</span></th>
              <th class="sum-num">นิเทศ<span class="sum-th-sub">ครั้ง</span></th>
              <th class="sum-num">อบรม<span class="sum-th-sub">ชั่วโมง · ครั้ง</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($depts as $d):
              $did = (string)$d['dept_id'];
              $b = $deptBuckets[$did];
              $majorPct = $b['approved_teachers'] > 0 ? round(($b['major_match'] / $b['approved_teachers']) * 100, 1) : 0.0;
              $trainZero = (float)$b['training_hours'] <= 0 && (int)$b['training_times'] <= 0;
              ?>
              <tr>
                <td class="sum-name-cell">
                  <a class="sum-dept-link" href="<?= h(summary_url(['year_be' => $yearBe, 'tab' => 'dept', 'dept_id' => $did])) ?>"><?= h((string)$d['dept_name']) ?></a>
                </td>
                <td class="sum-num"><?= sum_ratio_html((int)$b['approved_teachers'], (int)$b['total_teachers']) ?></td>
                <td class="sum-num">
                  <?php if ($b['major_match'] > 0): ?>
                    <b><?= (int)$b['major_match'] ?></b> <span class="sum-inline-sub"><?= h(sum_fmt($majorPct, 1)) ?>%</span>
                  <?php else: ?>
                    <span class="sum-zero">0</span>
                  <?php endif; ?>
                </td>
                <?php if ($b['is_guidance']): ?>
                  <td class="sum-num sum-dash">–</td>
                  <td class="sum-num sum-dash">–</td>
                  <td class="sum-num sum-dash">–</td>
                  <td class="sum-num sum-dash">–</td>
                  <td class="sum-num sum-dash">–</td>
                <?php else: ?>
                  <td class="sum-num"><?= sum_count_html((int)$b['basic_rows']) ?></td>
                  <td class="sum-num"><?= sum_count_html((int)$b['extra_rows']) ?></td>
                  <td class="sum-num"><?= sum_count_html((int)$b['unit_sum']) ?></td>
                  <td class="sum-num"><?= sum_count_html((int)$b['plan_sum']) ?></td>
                  <td class="sum-num"><?= sum_value_html(sum_fmt($b['period_sum']), 'เฉลี่ย/ฉบับ ' . sum_fmt($b['avg_periods']), (float)$b['period_sum'] <= 0) ?></td>
                <?php endif; ?>
                <td class="sum-num"><?= sum_count_html((int)$b['activity_sum']) ?></td>
                <td class="sum-num"><?= sum_count_html((int)$b['supervision_sum']) ?></td>
                <td class="sum-num"><?= sum_value_html(sum_fmt($b['training_hours']), (int)$b['training_times'] > 0 ? (int)$b['training_times'] . ' ครั้ง' : '', $trainZero, 'ชม.') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="sum-total-row">
              <td>รวมทั้งโรงเรียน</td>
              <td class="sum-num"><?= sum_ratio_html((int)$school['approved_teachers'], (int)$school['total_teachers']) ?></td>
              <td class="sum-num">
                <?php if ($school['major_match'] > 0): ?>
                  <b><?= (int)$school['major_match'] ?></b> <span class="sum-inline-sub"><?= h(sum_fmt($school['approved_teachers'] > 0 ? round(($school['major_match'] / $school['approved_teachers']) * 100, 1) : 0, 1)) ?>%</span>
                <?php else: ?>
                  <span class="sum-zero">0</span>
                <?php endif; ?>
              </td>
              <td class="sum-num"><?= sum_count_html((int)$school['basic_rows']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$school['extra_rows']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$school['unit_sum']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$school['plan_sum']) ?></td>
              <td class="sum-num"><?= sum_value_html(sum_fmt($school['period_sum']), 'เฉลี่ย/ฉบับ ' . sum_fmt($school['avg_periods']), (float)$school['period_sum'] <= 0) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$school['activity_sum']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$school['supervision_sum']) ?></td>
              <td class="sum-num"><?= sum_value_html(sum_fmt($school['training_hours']), (int)$school['training_times'] > 0 ? (int)$school['training_times'] . ' ครั้ง' : '', (float)$school['training_hours'] <= 0 && (int)$school['training_times'] <= 0, 'ชม.') ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'dept'): ?>
  <?php if (!$depts || !$selectedDept): ?>
    <div class="card">
      <div class="empty-state compact"><b>ยังไม่มีข้อมูลกลุ่มสาระการเรียนรู้</b></div>
    </div>
  <?php else: ?>
    <div class="sum-toolbar">
      <form method="get" action="summary.php" class="sum-dept-form">
        <input type="hidden" name="year_be" value="<?= (int)$yearBe ?>">
        <input type="hidden" name="tab" value="dept">
        <div class="field">
          <label for="sum-dept">กลุ่มสาระการเรียนรู้</label>
          <select id="sum-dept" name="dept_id" onchange="this.form.submit()">
            <?php foreach ($depts as $d): ?>
              <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)$d['dept_id'] === $deptId ? 'selected' : '' ?>>
                <?= h((string)$d['dept_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>
    </div>

    <?php if ((int)$selectedDept['approved_teachers'] === 0): ?>
      <div class="card">
        <div class="empty-state">
          <span class="empty-icon"><?= ui_icon('report') ?></span>
          <b>ยังไม่มีรายงานที่อนุมัติแล้วในกลุ่มสาระนี้</b>
          <p>เมื่อรายงานของครูในกลุ่มสาระนี้ได้รับการอนุมัติ ข้อมูลสรุปจะแสดงที่นี่</p>
        </div>
      </div>
    <?php else: ?>
      <div class="stat-grid">
        <div class="stat">
          <span class="stat-icon"><?= ui_icon('user') ?></span>
          <span class="stat-body">
            <span class="stat-label">ครูที่อนุมัติแล้ว</span>
            <span class="stat-value"><?= (int)$selectedDept['approved_teachers'] ?> <small class="muted" style="font-size:.72rem;font-weight:500">/ <?= (int)$selectedDept['total_teachers'] ?> คน</small></span>
            <span class="stat-foot">คิดเป็น <?= h(sum_fmt($selectedDept['total_teachers'] > 0 ? round(($selectedDept['approved_teachers'] / $selectedDept['total_teachers']) * 100, 1) : 0, 1)) ?>% ของครูในกลุ่มสาระ</span>
          </span>
        </div>
        <div class="stat">
          <span class="stat-icon"><?= ui_icon('list') ?></span>
          <span class="stat-body">
            <span class="stat-label">แผนการจัดการเรียนรู้รวม</span>
            <span class="stat-value"><?= (int)$selectedDept['plan_sum'] ?></span>
            <span class="stat-foot">หน่วยการเรียนรู้ <?= (int)$selectedDept['unit_sum'] ?> หน่วย</span>
          </span>
        </div>
        <div class="stat">
          <span class="stat-icon"><?= ui_icon('clock') ?></span>
          <span class="stat-body">
            <span class="stat-label">คาบสอนรวม</span>
            <span class="stat-value"><?= $selectedDept['is_guidance'] ? '-' : h(sum_fmt($selectedDept['period_sum'])) ?></span>
            <span class="stat-foot"><?= $selectedDept['is_guidance'] ? 'กลุ่มงานแนะแนว' : 'เฉลี่ย ' . h(sum_fmt($selectedDept['avg_periods'])) . ' คาบ/สัปดาห์/ฉบับ' ?></span>
          </span>
        </div>
        <div class="stat">
          <span class="stat-icon"><?= ui_icon('calendar') ?></span>
          <span class="stat-body">
            <span class="stat-label">ชั่วโมงอบรมรวม</span>
            <span class="stat-value"><?= h(sum_fmt($selectedDept['training_hours'])) ?></span>
            <span class="stat-foot">เฉลี่ย <?= h(sum_fmt($selectedDept['avg_training_hours'])) ?> ชม./คน</span>
          </span>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h2><?= ui_icon('user') ?>ครูที่อนุมัติแล้ว</h2>
          <span class="count-pill"><?= count($selectedDept['teachers']) ?></span>
        </div>
        <div class="table-scroll sum-scroll">
          <table class="data-table sum-table sum-table--dept">
            <colgroup>
              <col style="width:17%">
              <col style="width:10%">
              <col style="width:10%">
              <col style="width:8%">
              <col style="width:8%">
              <col style="width:8%">
              <col style="width:7%">
              <col style="width:10%">
              <col style="width:7%">
              <col style="width:7%">
              <col style="width:8%">
            </colgroup>
            <thead>
              <tr>
                <th>ครูผู้สอน</th>
                <th class="sum-num">ประสบการณ์สอน</th>
                <th class="sum-center">วิชาเอก</th>
                <th class="sum-num">จำนวนวิชา<span class="sum-th-sub">รายการ</span></th>
                <th class="sum-num">หน่วย<span class="sum-th-sub">การเรียนรู้</span></th>
                <th class="sum-num">แผน<span class="sum-th-sub">การสอน</span></th>
                <th class="sum-num">ห้องเรียน</th>
                <th class="sum-num">คาบสอน<span class="sum-th-sub">ต่อสัปดาห์</span></th>
                <th class="sum-num">กิจกรรม<span class="sum-th-sub">รายการ</span></th>
                <th class="sum-num">นิเทศ<span class="sum-th-sub">ครั้ง</span></th>
                <th class="sum-num">อบรม<span class="sum-th-sub">ชั่วโมง</span></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($selectedDept['teachers'] as $t): ?>
                <tr>
                  <td class="sum-name-cell">
                    <span class="sum-teacher-name"><?= h((string)$t['full_name']) ?></span>
                  </td>
                  <td class="sum-num">
                    <?= $t['experience'] !== null ? (int)$t['experience'] . ' <span class="sum-unit">ปี</span>' : '<span class="sum-dash">–</span>' ?>
                  </td>
                  <td class="sum-center">
                    <span class="sum-match <?= $t['edu_match'] ? 'is-match' : '' ?>"><?= $t['edu_match'] ? 'ตรงเอก' : 'ไม่ตรงเอก' ?></span>
                  </td>
                  <?php if ($selectedDept['is_guidance']): ?>
                    <td class="sum-num sum-dash">–</td>
                    <td class="sum-num sum-dash">–</td>
                    <td class="sum-num sum-dash">–</td>
                    <td class="sum-num sum-dash">–</td>
                    <td class="sum-num sum-dash">–</td>
                  <?php else: ?>
                    <td class="sum-num"><?= sum_count_html((int)$t['subject_cnt']) ?></td>
                    <td class="sum-num"><?= sum_count_html((int)$t['unit_sum']) ?></td>
                    <td class="sum-num"><?= sum_count_html((int)$t['plan_sum']) ?></td>
                    <td class="sum-num"><?= sum_count_html((int)$t['room_sum']) ?></td>
                    <td class="sum-num"><?= (float)$t['period_sum'] <= 0 ? '<span class="sum-zero">0</span>' : h(sum_fmt($t['period_sum'])) ?></td>
                  <?php endif; ?>
                  <td class="sum-num"><?= sum_count_html((int)$t['activity_sum']) ?></td>
                  <td class="sum-num"><?= sum_count_html((int)$t['supervision_sum']) ?></td>
                  <td class="sum-num"><?= (float)$t['training_hours'] <= 0 ? '<span class="sum-zero">0</span>' : h(sum_fmt($t['training_hours'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h2><?= ui_icon('eye') ?>สรุปข้อมูลสะท้อนผลการจัดการเรียนรู้</h2>
          <span class="muted" style="font-size:.82rem">คลิกชื่อครูเพื่อเปิดอ่าน</span>
        </div>
        <div class="sum-refl-list">
          <?php foreach ($selectedDept['teachers'] as $t):
            $hasRefl = trim((string)$t['success']) !== ''
              || trim((string)$t['problem']) !== ''
              || trim((string)$t['solution']) !== ''
              || trim((string)$t['suggestion']) !== '';
            ?>
            <details class="sum-refl">
              <summary>
                <span class="sum-refl-name"><?= h((string)$t['full_name']) ?></span>
                <span class="tag <?= $hasRefl ? 'tag-green' : 'tag-neutral' ?>"><?= $hasRefl ? 'มีข้อมูล' : 'ยังไม่มีข้อมูล' ?></span>
              </summary>
              <div class="sum-refl-grid">
                <div class="sum-refl-item">
                  <span class="stat-label">ผลสำเร็จ</span>
                  <p><?= sum_text_or_dash($t['success']) ?></p>
                </div>
                <div class="sum-refl-item">
                  <span class="stat-label">ปัญหาและอุปสรรค</span>
                  <p><?= sum_text_or_dash($t['problem']) ?></p>
                </div>
                <div class="sum-refl-item">
                  <span class="stat-label">แนวทางแก้ปัญหา</span>
                  <p><?= sum_text_or_dash($t['solution']) ?></p>
                </div>
                <div class="sum-refl-item">
                  <span class="stat-label">ข้อเสนอแนะ</span>
                  <p><?= sum_text_or_dash($t['suggestion']) ?></p>
                </div>
              </div>
            </details>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>

<?php else: ?>
  <div class="card">
    <div class="card-head">
      <h2><?= ui_icon('history') ?>ติดตามสถานะการส่งรายงาน</h2>
      <span class="muted" style="font-size:.82rem">ทุกสถานะการส่งรายงาน (นับเป็นฉบับ · <?= h($semNote) ?>)</span>
    </div>
    <?php if (!$tracking): ?>
      <div class="empty-state compact"><b>ยังไม่มีข้อมูลกลุ่มสาระการเรียนรู้</b></div>
    <?php else: ?>
      <div class="table-scroll sum-scroll">
        <table class="data-table sum-table sum-table--track">
          <colgroup>
            <col style="width:27%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:19%">
          </colgroup>
          <thead>
            <tr>
              <th>กลุ่มสาระการเรียนรู้</th>
              <th class="sum-num">ครูทั้งหมด<span class="sum-th-sub">คน</span></th>
              <th class="sum-num">ยังไม่ส่ง<span class="sum-th-sub">ฉบับ</span></th>
              <th class="sum-num">ฉบับร่าง<span class="sum-th-sub">ฉบับ</span></th>
              <th class="sum-num">รออนุมัติ<span class="sum-th-sub">ฉบับ</span></th>
              <th class="sum-num">ต้องแก้ไข<span class="sum-th-sub">ฉบับ</span></th>
              <th class="sum-num">อนุมัติแล้ว<span class="sum-th-sub">ฉบับ</span></th>
              <th class="sum-progress-head">ความคืบหน้า</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($tracking as $tr): ?>
              <tr>
                <td class="sum-name-cell">
                  <a class="sum-dept-link" href="<?= h('review_list.php?' . http_build_query(['year_be' => $yearBe, 'dept_id' => $tr['dept_id']])) ?>"><?= h((string)$tr['dept_name']) ?></a>
                </td>
                <td class="sum-num"><?= sum_count_html((int)$tr['teachers']) ?></td>
                <td class="sum-num"><?= sum_count_html((int)$tr['not_started']) ?></td>
                <td class="sum-num"><?= sum_count_html((int)$tr['DRAFT']) ?></td>
                <td class="sum-num"><?= sum_count_html((int)$tr['PENDING']) ?></td>
                <td class="sum-num"><?= sum_count_html((int)$tr['REVISION']) ?></td>
                <td class="sum-num"><?= (int)$tr['APPROVED'] > 0 ? '<b class="sum-ok">' . (int)$tr['APPROVED'] . '</b>' : '<span class="sum-zero">0</span>' ?></td>
                <td class="sum-progress-cell">
                  <div class="d2-mini-prog">
                    <div class="d2-mini-prog__track">
                      <div class="d2-mini-prog__fill" style="width:<?= (float)$tr['pct'] ?>%"></div>
                    </div>
                    <span class="d2-mini-prog__txt<?= (float)$tr['pct'] <= 0 ? ' is-zero' : '' ?>"><?= h(sum_fmt($tr['pct'], 1)) ?>%</span>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="sum-total-row">
              <td>รวมทั้งโรงเรียน</td>
              <td class="sum-num"><?= sum_count_html((int)$trackTotal['teachers']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$trackTotal['not_started']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$trackTotal['DRAFT']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$trackTotal['PENDING']) ?></td>
              <td class="sum-num"><?= sum_count_html((int)$trackTotal['REVISION']) ?></td>
              <td class="sum-num"><?= (int)$trackTotal['APPROVED'] > 0 ? '<b class="sum-ok">' . (int)$trackTotal['APPROVED'] . '</b>' : '<span class="sum-zero">0</span>' ?></td>
              <td class="sum-progress-cell">
                <div class="d2-mini-prog">
                  <div class="d2-mini-prog__track">
                    <div class="d2-mini-prog__fill" style="width:<?= (float)$trackTotal['pct'] ?>%"></div>
                  </div>
                  <span class="d2-mini-prog__txt<?= (float)$trackTotal['pct'] <= 0 ? ' is-zero' : '' ?>"><?= h(sum_fmt($trackTotal['pct'], 1)) ?>%</span>
                </div>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php page_foot(); ?>
