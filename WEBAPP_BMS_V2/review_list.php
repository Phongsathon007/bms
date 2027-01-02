<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!is_manager($user)) {
    error_page(403, 'หน้านี้สำหรับประธานกลุ่มสาระและผู้บริหาร', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้าตรวจรายงาน', $user);
}

/** ลิงก์หน้ารายการพร้อมตัวกรองที่กำหนด (ตัดค่าที่ว่างออก) */
function review_list_url(array $params): string
{
    $clean = [];
    foreach ($params as $k => $v) {
        $v = trim((string)$v);
        if ($v !== '') {
            $clean[$k] = $v;
        }
    }
    return 'review_list.php' . ($clean ? '?' . http_build_query($clean) : '');
}

$years = year_options();
$yearBe = (int)($_GET['year_be'] ?? 0);
if (!in_array($yearBe, $years, true)) {
    $yearBe = active_year();
}

// ผู้บริหาร / เจ้าหน้าที่หลักสูตร / ADMIN → เห็นทุกกลุ่มสาระ และมีตัวกรองกลุ่มสาระ
$canAllDepts = in_array($user['role'], ['ADMIN', 'CURRICULUM_OFFICER', 'DIRECTOR'], true);
$depts = $canAllDepts
    ? all('SELECT dept_id, dept_name FROM TBDepartment ORDER BY dept_id')
    : [];
$deptId = $canAllDepts ? trim((string)($_GET['dept_id'] ?? '')) : '';
if ($deptId !== '') {
    $validDept = false;
    foreach ($depts as $d) {
        if ((string)$d['dept_id'] === $deptId) {
            $validDept = true;
            break;
        }
    }
    if (!$validDept) {
        $deptId = '';
    }
}

$validStatuses = ['DRAFT', 'PENDING', 'REVISION', 'APPROVED'];
$status = trim((string)($_GET['status'] ?? ''));
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}

$semesterFilter = (int)($_GET['semester'] ?? 0);
if (!in_array($semesterFilter, [1, 2], true)) {
    $semesterFilter = 0;
}

$where  = ['1 = 1'];
$params = [];
$where[]  = 'r.academic_year = ?';
$params[] = $yearBe;
if ($semesterFilter > 0) {
    $where[]  = 'r.semester = ?';
    $params[] = $semesterFilter;
}
if ($status !== '') {
    $where[]  = 'r.status = ?';
    $params[] = $status;
}
if ($canAllDepts) {
    if ($deptId !== '') {
        $where[]  = 't.dept_id = ?';
        $params[] = $deptId;
    }
} elseif ((is_dept_head($user) || $user['role'] === 'DEPT_HEAD') && !empty($user['dept_id'])) {
    $where[]  = 't.dept_id = ?';
    $params[] = (string)$user['dept_id'];
} else {
    $where[] = '1 = 0';
}

$rows = all(
    'SELECT r.report_id, r.status, r.semester, r.submitted_at, r.academic_year,
            t.prefix, t.teacher_name,
            d.dept_name
       FROM TBReport r
       JOIN TBTeacher t    ON t.teacher_id = r.teacher_id
       JOIN TBDepartment d ON d.dept_id = t.dept_id
      WHERE ' . implode(' AND ', $where) . "
      ORDER BY FIELD(r.status, 'PENDING', 'DRAFT', 'REVISION', 'APPROVED'),
               d.dept_id, t.teacher_name, t.prefix, t.teacher_id, r.semester",
    $params
);

$yearText = (string)$yearBe;
$hasFilters = ($canAllDepts && $deptId !== '') || $status !== '' || $semesterFilter > 0 || $yearBe !== active_year();

page_head('รายงานในกลุ่มสาระ', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">สำหรับผู้ตรวจ · ปีการศึกษา <?= h($yearText) ?></span>
    <h1>รายงานในกลุ่มสาระ</h1>
    <p class="page-sub"><?= $canAllDepts
        ? 'ตรวจสอบรายงานของครูทุกกลุ่มสาระการเรียนรู้'
        : 'ตรวจสอบ อนุมัติ หรือส่งคืนรายงานของครูในกลุ่มสาระการเรียนรู้' ?></p>
  </div>
</div>

<div class="card">
  <form method="get" action="review_list.php" class="rl-filters" id="reviewFilters">
    <div class="field">
      <label for="rl-year">ปีการศึกษา</label>
      <select id="rl-year" name="year_be">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int)$y ?>" <?= (int)$y === $yearBe ? 'selected' : '' ?>>
            <?= (int)$y ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="rl-sem">ภาคเรียน</label>
      <select id="rl-sem" name="semester">
        <option value="">ทุกภาคเรียน</option>
        <option value="1" <?= $semesterFilter === 1 ? 'selected' : '' ?>>ภาคเรียนที่ 1</option>
        <option value="2" <?= $semesterFilter === 2 ? 'selected' : '' ?>>ภาคเรียนที่ 2</option>
      </select>
    </div>
    <?php if ($canAllDepts): ?>
    <div class="field">
      <label for="rl-dept">กลุ่มสาระการเรียนรู้</label>
      <select id="rl-dept" name="dept_id">
        <option value="">ทุกกลุ่มสาระการเรียนรู้</option>
        <?php foreach ($depts as $d): ?>
          <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)$d['dept_id'] === $deptId ? 'selected' : '' ?>>
            <?= h($d['dept_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="field">
      <label for="rl-status">สถานะรายงาน</label>
      <select id="rl-status" name="status">
        <option value="">ทุกสถานะ</option>
        <?php foreach ($validStatuses as $st): ?>
          <option value="<?= h($st) ?>" <?= $st === $status ? 'selected' : '' ?>>
            <?= h(status_label($st)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="rl-filter-actions">
      <button class="btn" type="submit">กรอง</button>
      <a class="btn btn-line" href="review_list.php">ล้าง</a>
    </div>
  </form>

  <div class="card-head" style="margin-top:1.15rem">
    <h2>รายการรายงาน <span class="count-pill"><?= count($rows) ?></span></h2>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state compact">
      <?php if ($hasFilters): ?>
        <b>ไม่พบรายงานตามตัวกรองที่เลือก</b>
        <p>ลองเลือกกลุ่มสาระการเรียนรู้ หรือปีการศึกษาอื่น · <a href="<?= h(review_list_url(['year_be' => $yearBe])) ?>">ล้างตัวกรอง</a></p>
      <?php else: ?>
        <b>ไม่มีรายงานในปีการศึกษานี้</b>
        <p>เมื่อครูสร้างและส่งรายงาน รายการจะปรากฏที่นี่</p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table rl-table">
        <thead>
          <tr>
            <th>ครูผู้สอน</th>
            <th>กลุ่มสาระการเรียนรู้</th>
            <th>ภาคเรียนที่</th>
            <th>วันที่ส่ง</th>
            <th>สถานะ</th>
            <th class="rl-actions">จัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= h(teacher_name($row)) ?></td>
            <td><?= h((string)$row['dept_name']) ?></td>
            <td class="rl-nowrap"><?= (int)($row['semester'] ?? 1) ?>/<?= (int)$row['academic_year'] ?></td>
            <td class="rl-nowrap">
              <?php if ($row['submitted_at']): ?>
                <?= h(date_th($row['submitted_at'])) ?>
              <?php else: ?>
                <span class="muted">-</span>
              <?php endif; ?>
            </td>
            <td class="rl-nowrap"><?= badge((string)$row['status']) ?></td>
            <td class="rl-actions">
              <div class="row-actions">
                <a class="btn btn-sm btn-line" href="review.php?id=<?= h(rawurlencode((string)$row['report_id'])) ?>"><?= ui_icon('eye') ?>ตรวจ</a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
