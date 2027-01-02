<?php
/**
 * จัดการรอบการรายงานประจำปีการศึกษา (ADMIN / เจ้าหน้าที่งานหลักสูตร)
 */
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
if (!can_set_year($user)) {
    error_page(403, 'หน้านี้สำหรับผู้ดูแลระบบและเจ้าหน้าที่งานหลักสูตร', 'บัญชีของคุณไม่มีสิทธิ์กำหนดปีการศึกษา', $user);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = trim((string)($_POST['action'] ?? 'save_round'));

    try {
        if ($action === 'set_active') {
            $yearBe = (int)($_POST['year_be'] ?? 0);
            if ($yearBe < 2500 || $yearBe > 2700) {
                throw new InvalidArgumentException('ปีการศึกษาไม่ถูกต้อง');
            }
            set_active_year($yearBe, $user);
            flash('ตั้งปีการศึกษา ' . $yearBe . ' เป็นปีปัจจุบันแล้ว');
        } elseif ($action === 'delete_round') {
            $yearBe = (int)($_POST['year_be'] ?? 0);
            delete_year_round($yearBe, $user);
            flash('ลบรอบปีการศึกษา ' . $yearBe . ' แล้ว');
        } else {
            $yearBe    = (int)($_POST['year_be'] ?? 0);
            $startDate = trim((string)($_POST['start_date'] ?? ''));
            $endDate   = trim((string)($_POST['end_date'] ?? ''));
            $isOpen    = !empty($_POST['is_open']);
            $setActive = !empty($_POST['set_active']);
            $isEdit    = !empty($_POST['is_edit']);

            save_year_round($yearBe, $startDate, $endDate, $isOpen, $setActive, $user);
            flash($isEdit
                ? 'บันทึกการแก้ไขรอบปีการศึกษา ' . $yearBe . ' แล้ว'
                : 'เพิ่มรอบปีการศึกษา ' . $yearBe . ' แล้ว');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('academic_year.php');
}

$yearBe    = active_year();
$settings  = app_settings();
$updatedBy = trim((string)($settings['updated_by'] ?? ''));
$updatedAt = (string)($settings['updated_at'] ?? '');
$activeSt  = year_round_status($yearBe);
$activeRd  = $activeSt['round'];

// รวมรอบที่ตั้งค่าไว้ + ปีที่มีรายงานอยู่จริงใน TBReport
$rounds = year_rounds();
$reportStatsRows = all(
    "SELECT academic_year,
            COUNT(*) AS total,
            COALESCE(SUM(status IN ('PENDING', 'APPROVED')), 0) AS submitted,
            COALESCE(SUM(status = 'PENDING'), 0) AS pending,
            COALESCE(SUM(status = 'APPROVED'), 0) AS approved
       FROM TBReport
      GROUP BY academic_year"
);
$statsByYear = [];
foreach ($reportStatsRows as $st) {
    $y = (int)$st['academic_year'];
    $statsByYear[$y] = [
        'total'     => (int)$st['total'],
        'submitted' => (int)$st['submitted'],
        'pending'   => (int)$st['pending'],
        'approved'  => (int)$st['approved'],
    ];
    if (!isset($rounds[$y])) {
        $rounds[$y] = [
            'year_be'            => $y,
            'start_date'         => '',
            'end_date'           => '',
            'is_open'            => true,
            'required_semesters' => [1, 2],
        ];
    }
}
krsort($rounds, SORT_NUMERIC);

$curStats = $statsByYear[$yearBe] ?? ['total' => 0, 'submitted' => 0, 'pending' => 0, 'approved' => 0];

// โหมดแก้ไขฝั่งซ้ายเมื่อกด ?edit=YYYY
$editYear = (int)($_GET['edit'] ?? 0);
$editing  = ($editYear > 0 && isset($rounds[$editYear])) ? $rounds[$editYear] : null;

$formYear   = $editing ? (int)$editing['year_be'] : ($yearBe + 1);
$formStart  = $editing ? (string)$editing['start_date'] : '';
$formEnd    = $editing ? (string)$editing['end_date'] : '';
$formOpen   = $editing ? (bool)$editing['is_open'] : true;
$formActive = $editing ? ((int)$editing['year_be'] === $yearBe) : false;

page_head('ปีการศึกษา', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow"><?= h(role_label($user['role'])) ?> · ตั้งค่ารอบการรายงาน</span>
    <h1>จัดการรอบการรายงานประจำปีการศึกษา</h1>
    <p class="page-sub">กำหนดปีการศึกษาปัจจุบัน ช่วงวันเปิด-ปิดรับรายงาน และสถานะเปิดให้ครูกรอกและส่งรายงาน</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="dashboard.php"><?= ui_icon('home') ?>กลับหน้าหลัก</a>
  </div>
</div>

<!-- Hero การ์ดปีการศึกษาปัจจุบัน -->
<section class="acy-hero acy-hero--wide" aria-label="ปีการศึกษาปัจจุบัน">
  <div class="acy-hero__top acy-hero__top--full">
    <span class="acy-hero__label"><?= ui_icon('calendar') ?>ปีการศึกษาที่ใช้งานปัจจุบัน</span>
    <span class="acy-hero__chip acy-hero__chip--<?= h($activeSt['code']) ?>">
      <span class="acy-hero__dot"></span><?= h($activeSt['label']) ?>
    </span>
  </div>

  <div class="acy-hero__main-row">
    <div class="acy-hero__year-row">
      <div class="acy-hero__year"><?= $yearBe ?></div>
      <div class="acy-hero__caption-block">
        <div class="acy-hero__caption">ปีการศึกษา (พ.ศ.)</div>
        <div class="acy-hero__window">
          <?php if ($activeRd['start_date'] !== '' || $activeRd['end_date'] !== ''): ?>
            ช่วงรับรายงาน
            <b><?= $activeRd['start_date'] !== '' ? h(date_th_short($activeRd['start_date'])) : 'ไม่กำหนด' ?></b>
            -
            <b><?= $activeRd['end_date'] !== '' ? h(date_th_short($activeRd['end_date'])) : 'ไม่กำหนด' ?></b>
          <?php else: ?>
            ช่วงรับรายงาน <b>ไม่จำกัดวันที่</b>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="acy-hero__stats">
      <div class="acy-hero__stat">
        <b><?= $curStats['total'] ?></b>
        <span>รายงานทั้งหมด</span>
      </div>
      <div class="acy-hero__stat">
        <b><?= $curStats['pending'] ?></b>
        <span>รออนุมัติ</span>
      </div>
      <div class="acy-hero__stat">
        <b><?= $curStats['approved'] ?></b>
        <span>อนุมัติแล้ว</span>
      </div>
    </div>
  </div>

  <div class="acy-hero__meta acy-hero__meta--full">
    <div>
      <span>กำหนดโดย</span>
      <b><?= $updatedBy !== '' ? h($updatedBy) : 'ค่าเริ่มต้นของระบบ' ?></b>
    </div>
    <div>
      <span>อัปเดตล่าสุด</span>
      <b><?= $updatedAt !== '' ? h(date_th($updatedAt)) : '-' ?></b>
    </div>
  </div>
</section>

<!-- 2 คอลัมน์: ซ้าย (ฟอร์มเพิ่ม/แก้ไข) | ขวา (ตารางรายการปีทั้งหมด) -->
<div class="acy-rounds-grid">
  <!-- ซ้าย: ฟอร์มเพิ่ม/แก้ไขรอบปีการศึกษา -->
  <section class="card acy-round-form<?= $editing ? ' is-editing' : '' ?>">
    <div class="acy-round-form__head">
      <h2><?= $editing ? 'แก้ไขรอบปีการศึกษา ' . (int)$editing['year_be'] : 'เพิ่มรอบปีการศึกษาใหม่' ?></h2>
      <?php if ($editing): ?>
        <a class="acy-cancel-link" href="academic_year.php">ยกเลิกการแก้ไข</a>
      <?php endif; ?>
    </div>

    <form method="post" action="academic_year.php" class="acy-round-form__body">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_round">
      <input type="hidden" name="is_edit" value="<?= $editing ? '1' : '0' ?>">

      <div class="field">
        <label for="rf-year">ปีการศึกษา (พ.ศ.) <span class="req">*</span></label>
        <input id="rf-year" type="number" name="year_be" min="2500" max="2700" step="1"
               value="<?= $formYear ?>" <?= $editing ? 'readonly' : 'required' ?>>
      </div>

      <div class="field">
        <label for="rf-start">วันเริ่มเปิดรับรายงาน</label>
        <input id="rf-start" type="date" name="start_date" value="<?= h($formStart) ?>">
      </div>

      <div class="field">
        <label for="rf-end">วันสิ้นสุดการส่งรายงาน</label>
        <input id="rf-end" type="date" name="end_date" value="<?= h($formEnd) ?>">
        <span class="hint">เว้นว่างได้หากไม่ต้องการจำกัดช่วงวันที่</span>
      </div>

      <div class="acy-checks">
        <label class="acy-check">
          <input type="checkbox" name="is_open" value="1" <?= $formOpen ? 'checked' : '' ?>>
          <span>เปิดรับให้ครูกรอกและส่งรายงาน</span>
        </label>
        <label class="acy-check">
          <input type="checkbox" name="set_active" value="1" <?= $formActive ? 'checked' : '' ?>>
          <span>ตั้งเป็นปีการศึกษาปัจจุบัน</span>
        </label>
      </div>

      <div class="acy-form-btns">
        <button class="btn btn-block" type="submit">
          <?= $editing ? ui_icon('check') . 'บันทึกการแก้ไข' : ui_icon('plus') . 'เพิ่มรอบปีการศึกษา' ?>
        </button>
        <?php if ($editing): ?>
          <a class="btn btn-line btn-block" href="academic_year.php">ยกเลิก</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <!-- ขวา: ตารางรายการปีการศึกษาทั้งหมด -->
  <section class="card acy-round-list">
    <div class="card-head">
      <h2>รายการปีการศึกษาทั้งหมด <span class="count-pill"><?= count($rounds) ?></span></h2>
      <a class="link-arrow" href="review_list.php?year_be=<?= $yearBe ?>">ดูรายงานปีปัจจุบัน<?= ui_icon('arrow') ?></a>
    </div>

    <div class="table-scroll">
      <table class="data-table acy-table">
        <thead>
          <tr>
            <th>ปีการศึกษา</th>
            <th>ช่วงเวลารับรายงาน</th>
            <th>สถานะเปิดรับ</th>
            <th class="num">ส่งแล้ว / อนุมัติ</th>
            <th class="rl-actions">จัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rounds as $y => $rd):
          $y = (int)$y;
          $isCur = ($y === $yearBe);
          $st = year_round_status($y);
          $stat = $statsByYear[$y] ?? ['total' => 0, 'submitted' => 0, 'pending' => 0, 'approved' => 0];
          $canDel = (!$isCur && $stat['total'] === 0);
        ?>
          <tr<?= ($editing && (int)$editing['year_be'] === $y) ? ' class="is-editing-row"' : '' ?>>
            <td>
              <div class="acy-yr-cell">
                <strong>ปีการศึกษา <?= $y ?></strong>
                <?php if ($isCur): ?>
                  <span class="acy-badge-cur">รอบปัจจุบัน</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="acy-dates-cell">
              <?php if ($rd['start_date'] !== '' || $rd['end_date'] !== ''): ?>
                <div class="acy-date-line"><span class="acy-date-lbl">เริ่ม</span><b><?= $rd['start_date'] !== '' ? h(date_th_short($rd['start_date'])) : 'ไม่กำหนด' ?></b></div>
                <div class="acy-date-line"><span class="acy-date-lbl">สิ้นสุด</span><b><?= $rd['end_date'] !== '' ? h(date_th_short($rd['end_date'])) : 'ไม่กำหนด' ?></b></div>
              <?php else: ?>
                <span class="muted">ไม่จำกัดวันที่</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="acy-status-pill acy-status-pill--<?= h($st['code']) ?>"><?= h($st['label']) ?></span>
            </td>
            <td class="num acy-ratio">
              <strong><?= $stat['submitted'] ?></strong> / <?= $stat['approved'] ?>
            </td>
            <td class="rl-actions">
              <div class="acy-row-actions">
                <?php if (!$isCur): ?>
                  <form method="post" action="academic_year.php" style="display:inline">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="set_active">
                    <input type="hidden" name="year_be" value="<?= $y ?>">
                    <button class="btn btn-sm btn-line acy-btn-cur" type="submit">ตั้งเป็นปัจจุบัน</button>
                  </form>
                <?php endif; ?>
                <a class="btn btn-sm btn-line" href="academic_year.php?edit=<?= $y ?>">แก้ไข</a>
                <?php if ($canDel): ?>
                  <form method="post" action="academic_year.php" style="display:inline"
                        onsubmit="return confirm('ยืนยันลบรอบปีการศึกษา <?= $y ?> ?')">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_round">
                    <input type="hidden" name="year_be" value="<?= $y ?>">
                    <button class="btn btn-sm btn-line acy-btn-del" type="submit">ลบ</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php page_foot(); ?>
