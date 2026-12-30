<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
$canProfile = in_array($user['role'], ['TEACHER', 'DEPT_HEAD', 'CURRICULUM_OFFICER', 'DIRECTOR'], true)
    && !empty($user['teacher_id']);
if (!$canProfile) {
    error_page(403, 'หน้านี้สำหรับครูและผู้บริหารที่ผูกข้อมูลครูเท่านั้น', 'บัญชีของคุณไม่มีข้อมูลครูผูกอยู่ จึงเปิดหน้าข้อมูลส่วนตัวไม่ได้', $user);
}

$teacher = one(
    'SELECT t.teacher_id, t.prefix, t.teacher_name, t.gender, t.eduTF, t.hire_date, t.dept_id,
            d.dept_name
       FROM TBTeacher t
       LEFT JOIN TBDepartment d ON d.dept_id = t.dept_id
      WHERE t.teacher_id = ?',
    [$user['teacher_id']]
);
if (!$teacher) {
    error_page(404, 'ไม่พบข้อมูลครู', 'ไม่พบข้อมูลครูที่ผูกกับบัญชีของคุณในระบบ', $user);
}

$departments = all('SELECT dept_id, dept_name FROM TBDepartment ORDER BY dept_name');

$prefixOptions = ['นาย', 'นาง', 'นางสาว', 'ว่าที่ร้อยตรี', 'ว่าที่ร้อยตรีหญิง'];
$currentPrefix = trim((string)($teacher['prefix'] ?? ''));
if ($currentPrefix !== '' && !in_array($currentPrefix, $prefixOptions, true)) {
    $prefixOptions[] = $currentPrefix;
}

$thaiMonths = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
];

function be_days_in_month(int $month, int $yearBe): int
{
    $yearAd = $yearBe - 543;
    if ($month < 1 || $month > 12) {
        return 31;
    }
    if (in_array($month, [4, 6, 9, 11], true)) {
        return 30;
    }
    if ($month === 2) {
        $isLeap = ($yearAd % 400 === 0) || ($yearAd % 4 === 0 && $yearAd % 100 !== 0);
        return $isLeap ? 29 : 28;
    }
    return 31;
}

$hireDate = (string)($teacher['hire_date'] ?? '');
$hireDay = 1;
$hireMonth = 1;
$hireYearBe = (int)date('Y') + 543;
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $hireDate, $m)) {
    $hireYearBe = (int)$m[1] + 543;
    $hireMonth = (int)$m[2];
    $hireDay = (int)$m[3];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $prefix      = trim((string)($_POST['prefix'] ?? ''));
    $teacherName = trim((string)($_POST['teacher_name'] ?? ''));
    $gender      = trim((string)($_POST['gender'] ?? ''));
    $eduTF       = trim((string)($_POST['eduTF'] ?? ''));
    $deptId      = trim((string)($_POST['dept_id'] ?? ''));

    $hireDayPost    = (int)($_POST['hire_day'] ?? 0);
    $hireMonthPost  = (int)($_POST['hire_month'] ?? 0);
    $hireYearBePost = (int)($_POST['hire_year_be'] ?? 0);

    $errors = [];
    if ($prefix === '') {
        $errors[] = 'กรุณาเลือกคำนำหน้า';
    }
    if ($teacherName === '') {
        $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
    }
    if (!in_array($gender, ['ชาย', 'หญิง'], true)) {
        $errors[] = 'กรุณาเลือกเพศ';
    }
    if (!in_array($eduTF, ['0', '1'], true)) {
        $errors[] = 'กรุณาเลือกว่าเป็นวิชาเอกตรงหรือไม่ตรง';
    }

    $dept = $deptId !== ''
        ? one('SELECT dept_id FROM TBDepartment WHERE dept_id = ?', [$deptId])
        : null;
    if (!$dept) {
        $errors[] = 'ไม่พบกลุ่มสาระการเรียนรู้ที่เลือก';
    }

    // วันที่บรรจุ (พ.ศ.) -> ค.ศ.
    $minYearBe = 2400;
    $maxYearBe = (int)date('Y') + 543 + 1;
    if ($hireMonthPost < 1 || $hireMonthPost > 12) {
        $errors[] = 'เดือนไม่ถูกต้อง';
    }
    if ($hireYearBePost < $minYearBe || $hireYearBePost > $maxYearBe) {
        $errors[] = 'ปี พ.ศ. ไม่ถูกต้อง';
    }

    $hireDateSql = null;
    if (!$errors) {
        $maxDay = be_days_in_month($hireMonthPost, $hireYearBePost);
        if ($hireDayPost < 1) {
            $hireDayPost = 1;
        }
        if ($hireDayPost > $maxDay) {
            $hireDayPost = $maxDay;
        }
        $yearAd = $hireYearBePost - 543;
        if (!checkdate($hireMonthPost, $hireDayPost, $yearAd)) {
            $errors[] = 'วันที่บรรจุไม่ถูกต้อง';
        } else {
            $hireDateSql = sprintf('%04d-%02d-%02d', $yearAd, $hireMonthPost, $hireDayPost);
        }
    }

    if ($errors) {
        flash(implode(' ', $errors), 'err');
        redirect('profile.php');
    }

    q(
        'UPDATE TBTeacher
            SET prefix = ?, teacher_name = ?, gender = ?, eduTF = ?, dept_id = ?, hire_date = ?
          WHERE teacher_id = ?',
        [
            $prefix,
            $teacherName,
            $gender,
            (int)$eduTF,
            $deptId,
            $hireDateSql,
            $teacher['teacher_id'],
        ]
    );

    flash('บันทึกข้อมูลส่วนตัวแล้ว');
    redirect('profile.php');
}

$yearNowBe = (int)date('Y') + 543;
$yearMinBe = 2500;
$yearMaxBe = $yearNowBe + 1;
$currentGender = (string)($teacher['gender'] ?? '');
$currentEduTF  = (string)($teacher['eduTF'] ?? '1');

page_head('ข้อมูลส่วนตัว', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">บัญชีของฉัน</span>
    <h1>ข้อมูลส่วนตัว</h1>
    <p class="page-sub">แก้ไขข้อมูลพื้นฐานของคุณ ระบบจะใช้ข้อมูลนี้ในรายงานและการพิมพ์</p>
  </div>
</div>

<div class="card" style="max-width:760px;margin-inline:auto">
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

    <div class="grid2">
      <div class="field">
        <label class="f" for="prefix">คำนำหน้า <span class="req">*</span></label>
        <select id="prefix" name="prefix" required>
          <option value="">- เลือกคำนำหน้า -</option>
          <?php foreach ($prefixOptions as $opt): ?>
            <option value="<?= h($opt) ?>" <?= $currentPrefix === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f" for="teacher_name">ชื่อ - นามสกุล <span class="req">*</span></label>
        <input id="teacher_name" type="text" name="teacher_name" value="<?= h($teacher['teacher_name']) ?>" required maxlength="150">
      </div>
    </div>

    <div class="grid2">
      <div class="field">
        <label class="f" for="gender">เพศ <span class="req">*</span></label>
        <select id="gender" name="gender" required>
          <option value="">- เลือกเพศ -</option>
          <option value="ชาย" <?= $currentGender === 'ชาย' ? 'selected' : '' ?>>ชาย</option>
          <option value="หญิง" <?= $currentGender === 'หญิง' ? 'selected' : '' ?>>หญิง</option>
        </select>
      </div>
      <div class="field">
        <label class="f" for="eduTF">วิชาเอกตรงกับวิชาที่สอน <span class="req">*</span></label>
        <select id="eduTF" name="eduTF" required>
          <option value="1" <?= $currentEduTF === '1' ? 'selected' : '' ?>>ตรงวิชาเอก</option>
          <option value="0" <?= $currentEduTF === '0' ? 'selected' : '' ?>>ไม่ตรงวิชาเอก</option>
        </select>
      </div>
    </div>

    <div class="grid2">
      <div class="field">
        <label class="f" for="dept_id">กลุ่มสาระการเรียนรู้ <span class="req">*</span></label>
        <select id="dept_id" name="dept_id" required>
          <option value="">- เลือกกลุ่มสาระ -</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= h((string)$d['dept_id']) ?>" <?= (string)$teacher['dept_id'] === (string)$d['dept_id'] ? 'selected' : '' ?>>
              <?= h($d['dept_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f">วันที่บรรจุ / วันที่เริ่มปฏิบัติงาน <span class="req">*</span></label>
        <div style="display:grid;grid-template-columns:90px 1fr 110px;gap:8px;">
          <select id="hire_day" name="hire_day" required aria-label="วัน">
            <?php for ($d = 1; $d <= 31; $d++): ?>
              <option value="<?= $d ?>" <?= $hireDay === $d ? 'selected' : '' ?>><?= $d ?></option>
            <?php endfor; ?>
          </select>
          <select id="hire_month" name="hire_month" required aria-label="เดือน">
            <?php foreach ($thaiMonths as $m => $name): ?>
              <option value="<?= $m ?>" <?= $hireMonth === $m ? 'selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
          </select>
          <select id="hire_year_be" name="hire_year_be" required aria-label="ปี พ.ศ.">
            <?php for ($y = $yearMaxBe; $y >= $yearMinBe; $y--): ?>
              <option value="<?= $y ?>" <?= $hireYearBe === $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="form-actions" style="margin-top:18px;display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
      <a class="btn btn-line" href="password.php">เปลี่ยนรหัสผ่าน</a>
      <button class="btn" type="submit">บันทึกข้อมูลส่วนตัว</button>
    </div>
  </form>
</div>

<script>
(function () {
  var dayEl = document.getElementById('hire_day');
  var monthEl = document.getElementById('hire_month');
  var yearEl = document.getElementById('hire_year_be');
  if (!dayEl || !monthEl || !yearEl) return;

  function isLeapBE(yearBE) {
    var ad = yearBE - 543;
    return (ad % 400 === 0) || (ad % 4 === 0 && ad % 100 !== 0);
  }
  function daysInMonth(month, yearBE) {
    month = parseInt(month, 10);
    yearBE = parseInt(yearBE, 10);
    if ([4, 6, 9, 11].indexOf(month) !== -1) return 30;
    if (month === 2) return isLeapBE(yearBE) ? 29 : 28;
    return 31;
  }
  function syncDays() {
    var maxDay = daysInMonth(monthEl.value, yearEl.value);
    var current = parseInt(dayEl.value, 10) || 1;
    if (current > maxDay) current = maxDay;
    dayEl.innerHTML = '';
    for (var d = 1; d <= maxDay; d++) {
      var opt = document.createElement('option');
      opt.value = String(d);
      opt.textContent = String(d);
      if (d === current) opt.selected = true;
      dayEl.appendChild(opt);
    }
  }

  monthEl.addEventListener('change', syncDays);
  yearEl.addEventListener('change', syncDays);
  syncDays();
})();
</script>
<?php page_foot(); ?>
